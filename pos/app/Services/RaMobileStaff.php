<?php

namespace App\Services;

use App\Models\RaShop;
use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * 0110 staff mobile apps: server foundation.
 *
 * Sign-in is two steps: email + password gives a short-lived challenge; the authenticator
 * code (or a recovery code) turns it into a personal phone session. The session token is
 * stored only as a hash. Every request re-checks the person, the shop, Privacy Lock and a
 * credential stamp, so a password change, two-step reset, role change, archive or move to
 * another shop ends every phone session at once, without any extra hook.
 *
 * The context endpoint tells the app which shop, branches, role home screen and enabled
 * features apply. It is a convenience for the app; every action endpoint must still apply
 * the same tenant, branch, role and feature checks as the web POS.
 */
class RaMobileStaff
{
    public const ROLES = ['owner', 'manager', 'cashier', 'technician'];

    public function enabled(): bool
    {
        return (bool) config('ra_mobile_staff.enabled');
    }

    public static function stamp(User $u): string
    {
        return hash('sha256', implode('|', [$u->id, $u->ra_shop_id, $u->ra_role, $u->ra_status, $u->password, (string) $u->mfa_secret, (string) $u->mfa_enabled_at]));
    }

    /** Step 1. Returns [status, body]. Never says which part was wrong. */
    public function start(string $email, string $password, string $device, string $platform): array
    {
        $u = User::where('email', mb_strtolower(trim($email)))->first();
        if (!$u || !Hash::check($password, (string) $u->password) || !$this->eligible($u)) {
            if ($u) $this->audit($u, 'mobile.sign_in_failed', []);
            return [401, ['error' => 'invalid_credentials', 'message' => 'Email or password is not right, or this account cannot use the app.']];
        }
        if (self::stagingPasswordOnly($u)) {
            // Isolated staging fixture only (Dot's 16 Dec brief): never in production, never for any other account.
            return DB::transaction(fn () => $this->issue($u, mb_substr(trim($device), 0, 80), $platform, ['staging_password_only' => true]));
        }
        if (!$u->hasMfa()) {
            return [403, ['error' => 'mfa_setup_required', 'message' => 'Set up two-step sign-in in the POS on the web first, then sign in here.']];
        }
        $token = 'ramfa_'.Str::random(48);
        DB::table('ra_mobile_challenges')->insert(['user_id' => $u->id, 'token_hash' => hash('sha256', $token),
            'device_name' => mb_substr(trim($device), 0, 80), 'platform' => $platform,
            'expires_at' => now()->addMinutes((int) config('ra_mobile_staff.challenge_minutes', 5)), 'created_at' => now(), 'updated_at' => now()]);
        return [200, ['mfa_required' => true, 'challenge_token' => $token, 'expires_in' => 60 * (int) config('ra_mobile_staff.challenge_minutes', 5)]];
    }

    /** Step 2. */
    public function verify(string $challenge, string $code): array
    {
        return DB::transaction(function () use ($challenge, $code) {
            $c = DB::table('ra_mobile_challenges')->where('token_hash', hash('sha256', $challenge))->lockForUpdate()->first();
            if (!$c || $c->used_at || now()->greaterThan($c->expires_at) || $c->attempts >= (int) config('ra_mobile_staff.challenge_attempts', 5)) {
                return [401, ['error' => 'challenge_expired', 'message' => 'Start signing in again.']];
            }
            $u = User::lockForUpdate()->find($c->user_id);
            if (!$u || !$this->eligible($u) || !$u->hasMfa()) return [401, ['error' => 'challenge_expired', 'message' => 'Start signing in again.']];
            $code = strtoupper(trim($code));
            $ok = false; $recovery = false;
            if (preg_match('/^\d{6}$/', $code)) {
                $step = RaTotp::verify((string) $u->mfa_secret, $code);
                if ($step !== null && $step > (int) $u->mfa_last_step) { // a code works once, on the web or here
                    $u->forceFill(['mfa_last_step' => $step])->save();
                    $ok = true;
                }
            } elseif (preg_match('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/', $code)) {
                $hashes = (array) $u->mfa_recovery_codes; $h = hash('sha256', $code);
                if (in_array($h, $hashes, true)) {
                    $u->forceFill(['mfa_recovery_codes' => array_values(array_diff($hashes, [$h]))])->save();
                    $ok = true; $recovery = true;
                }
            }
            if (!$ok) {
                DB::table('ra_mobile_challenges')->where('id', $c->id)->increment('attempts');
                $this->audit($u, 'mobile.mfa_failed', []);
                return [422, ['error' => 'invalid_code', 'message' => 'That code is not right.']];
            }
            DB::table('ra_mobile_challenges')->where('id', $c->id)->update(['used_at' => now(), 'updated_at' => now()]);
            return $this->issue($u, $c->device_name, $c->platform, $recovery ? ['recovery_code' => true] : []);
        });
    }

    private function issue(User $u, string $device, string $platform, array $extra): array
    {
        $token = 'ramob_'.rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
        $branches = $this->branches($u);
        $id = DB::table('ra_mobile_sessions')->insertGetId(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id,
            'active_branch_id' => count($branches) === 1 ? $branches[0]['id'] : null,
            'device_name' => $device, 'platform' => $platform, 'token_hash' => hash('sha256', $token),
            'credential_stamp' => self::stamp($u), 'last_used_at' => now(),
            'expires_at' => now()->addDays((int) config('ra_mobile_staff.absolute_days', 60)), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($u, 'mobile.signed_in', ['session_id' => $id, 'device' => $device, 'platform' => $platform] + $extra);
        return [200, ['token' => $token, 'session_id' => $id]];
    }

    /**
     * Password-only phone sign-in for the one disposable staging fixture account (authenticator off during development).
     * Needs APP_ENV=staging exactly and the account's email in RA_MOBILE_STAFF_STAGING_PASSWORD_ONLY. Every other
     * environment and every other account still needs the authenticator code, and the account can turn it back on.
     */
    public static function stagingPasswordOnly(User $u): bool
    {
        if (!app()->environment('staging') || app()->environment('production')) return false;
        $allowed = array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), explode(',', (string) config('ra_mobile_staff.staging_password_only', ''))));
        return $allowed && in_array(mb_strtolower((string) $u->email), $allowed, true) && !$u->hasMfa();
    }

    /** Resolves a bearer token to [user, session], or [null, [status, body]]. */
    public function authenticate(?string $bearer): array
    {
        $deny = [null, [401, ['error' => 'signed_out', 'message' => 'Sign in again.']]];
        if (!is_string($bearer) || !preg_match('/^ramob_[A-Za-z0-9_-]{48}$/D', $bearer)) return $deny;
        $s = DB::table('ra_mobile_sessions')->where('token_hash', hash('sha256', $bearer))->first();
        if (!$s || $s->revoked_at) return $deny;
        $idle = now()->subDays((int) config('ra_mobile_staff.idle_days', 14));
        $u = User::find($s->user_id);
        $reason = null;
        if (now()->greaterThan($s->expires_at) || ($s->last_used_at && $idle->greaterThan($s->last_used_at))) $reason = 'expired';
        elseif (!$u || !$this->eligible($u) || (int) $u->ra_shop_id !== (int) $s->ra_shop_id || !hash_equals($s->credential_stamp, self::stamp($u))) $reason = 'account_changed';
        if ($reason) {
            DB::table('ra_mobile_sessions')->where('id', $s->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => $reason, 'updated_at' => now()]);
            return $deny;
        }
        if (RaPrivacyLock::active((int) $s->ra_shop_id)) return [null, [423, ['error' => 'locked', 'message' => 'POS unavailable.']]];
        if (!$s->last_used_at || now()->diffInMinutes($s->last_used_at, true) >= 5) {
            DB::table('ra_mobile_sessions')->where('id', $s->id)->update(['last_used_at' => now()]);
        }
        return [$u, $s];
    }

    public function eligible(User $u): bool
    {
        return $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, self::ROLES, true)
            && !$u->ra_support_grant_id && RaShop::whereKey($u->ra_shop_id)->where('status', 'approved')->exists();
    }

    /** Branches this person may work at: all active branches for the owner, assigned ones for everyone else. */
    public function branches(User $u): array
    {
        $q = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', true)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') $q->whereIn('id', DB::table('ra_branch_user')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->select('ra_branch_id'));
        return $q->orderBy('name')->get(['id', 'name', 'is_warehouse'])->map(fn ($b) => ['id' => (int) $b->id, 'name' => $b->name, 'warehouse' => (bool) $b->is_warehouse])->all();
    }

    public function switchBranch(User $u, object $s, int $branchId): bool
    {
        if (!in_array($branchId, array_column($this->branches($u), 'id'), true)) return false;
        DB::table('ra_mobile_sessions')->where('id', $s->id)->update(['active_branch_id' => $branchId, 'updated_at' => now()]);
        $this->audit($u, 'mobile.branch_switched', ['session_id' => $s->id, 'branch_id' => $branchId]);
        return true;
    }

    /** What the app should show. Home screens follow the role; the server still enforces every action. */
    public function context(User $u, object $s): array
    {
        $branches = $this->branches($u);
        $active = collect($branches)->firstWhere('id', (int) $s->active_branch_id);
        $features = collect(RaShopFeatures::states((int) $u->ra_shop_id))->filter(fn ($f) => $f['enabled'])->keys()->values()->all();
        $shop = DB::table('ra_shops')->where('id', $u->ra_shop_id)->first(['id', 'name', 'business_mode']);
        $home = match (true) {
            $active && $active['warehouse'] && in_array($u->ra_role, ['owner', 'manager'], true) => 'warehouse',
            in_array($u->ra_role, ['owner', 'manager'], true) => 'overview',
            $u->ra_role === 'cashier' => 'counter',
            default => 'jobs',
        };
        $tiles = [
            'overview' => ['sales_today', 'recent_activity', 'repairs_due', 'stock_alerts'],
            'warehouse' => ['scan_stock', 'receive_goods', 'transfers', 'stock_requests'],
            'counter' => ['new_sale', 'book_repair', 'find_customer'],
            'jobs' => ['my_jobs', 'update_status', 'add_photos'],
        ][$home];
        $tiles = array_values(array_filter($tiles, fn ($t) => $this->tileAllowed($t, $features)));
        if (!$active) $tiles = []; // choose a branch first
        return [
            'user' => ['id' => (int) $u->id, 'name' => $u->name, 'role' => $u->ra_role, 'mfa' => $u->hasMfa()],
            'shop' => ['id' => (int) $shop->id, 'name' => $shop->name, 'mode' => $shop->business_mode ?: 'retail'],
            'branches' => $branches,
            'active_branch_id' => $active ? $active['id'] : null,
            'needs_branch_choice' => !$active,
            'home' => $home,
            'tiles' => $tiles,
            'features' => $features,
            'session' => ['id' => (int) $s->id, 'device' => $s->device_name, 'expires_at' => \Illuminate\Support\Carbon::parse($s->expires_at)->toIso8601String()],
        ];
    }

    private function tileAllowed(string $tile, array $features): bool
    {
        $needs = ['new_sale' => 'retail-checkout', 'book_repair' => 'retail-repairs', 'repairs_due' => 'retail-repairs',
            'my_jobs' => 'retail-repairs', 'update_status' => 'retail-repairs', 'add_photos' => 'retail-repairs',
            'stock_requests' => 'stock-requests', 'transfers' => 'stock-warehouses'][$tile] ?? null;
        return $needs === null || in_array($needs, $features, true);
    }

    public function list(User $u, bool $wholeShop)
    {
        $q = DB::table('ra_mobile_sessions as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.ra_shop_id', $u->ra_shop_id)->whereNull('s.revoked_at')->where('s.expires_at', '>', now())
            ->select('s.id', 's.user_id', 's.device_name', 's.platform', 's.last_used_at', 's.created_at', 's.expires_at', 'u.name as staff_name', 'u.ra_role');
        if (!$wholeShop) $q->where('s.user_id', $u->id);
        return $q->orderByDesc('s.last_used_at')->limit(200)->get();
    }

    /** The person themselves, or the shop owner for anyone in the shop. */
    public function revoke(User $actor, int $sessionId, string $reason): bool
    {
        $q = DB::table('ra_mobile_sessions')->where('id', $sessionId)->where('ra_shop_id', $actor->ra_shop_id)->whereNull('revoked_at');
        if ($actor->ra_role !== 'owner') $q->where('user_id', $actor->id);
        $s = $q->first();
        if (!$s) return false;
        DB::table('ra_mobile_sessions')->where('id', $s->id)->update(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revoke_reason' => mb_substr($reason, 0, 120), 'updated_at' => now()]);
        $this->audit($actor, 'mobile.session_revoked', ['session_id' => $s->id, 'user_id' => $s->user_id, 'reason' => $reason]);
        return true;
    }

    private function audit(User $u, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
