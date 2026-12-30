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
 * code (or a recovery code) turns it into a personal phone session. A shop admin with no
 * authenticator yet may use one of three skips instead (RaMfaSkips). The session token is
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

    /** What a look-only phone may still send: its own sign-in, its branch, opening a page (look only too, see RaAppWebSession), and signing a phone out. Anything else, new pages included, is refused. */
    private const LOOK_ONLY_MAY = '#^api/v1/staff/(auth/logout|context/branch|web-pass|sessions/[0-9]+/revoke)$#';

    /** The header an Android version with Eva in it sends on every request, and how its sign-in is kept while it does. */
    public const APP_HEADER = 'X-RA-App';
    public const WITH_EVA = 'android-eva';

    /** Android only: does this request come from a version with Eva? Asked every time, so an update needs no new sign-in and an older version never gets her. */
    private static function version(object $s): string
    {
        if (!in_array($s->platform, ['android', self::WITH_EVA], true)) return (string) $s->platform;
        return request()->header(self::APP_HEADER) === 'eva' ? self::WITH_EVA : 'android';
    }

    /** What the app and other parts call this phone: they know only ios and android. */
    public static function kind(object $s): string
    {
        return [self::WITH_EVA => 'android', self::IPHONE_TEST => 'ios'][$s->platform ?? ''] ?? (string) ($s->platform ?? 'android');
    }

    /** How the private iPhone test app's sign-ins are kept, so they can be told apart. Every other phone is 'ios' or 'android'. */
    public const IPHONE_TEST = 'ios-test';

    /** What kind of phone is signing in. Only an iPhone build made as the test app says so; from Android the word is ignored. */
    public static function platform(string $platform, ?string $build): string
    {
        return $platform === 'ios' && $build === 'iphone-test' ? self::IPHONE_TEST : $platform;
    }

    public static function lookOnly(int $shop): bool
    {
        return \App\Services\AgentPro\EvaVoice::named((string) config('ra_mobile_staff.read_only_shops'), $shop);
    }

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
        if (!$u->hasMfa()) {
            $refused = $this->setupRequired($u);
            // A shop admin with skips left may carry on with the token at /auth/skip. An app from before the skips shows its own message.
            if (($refused[1]['skips_left'] ?? 0) > 0) $refused[1]['skip_token'] = $this->challenge($u, $device, $platform);
            return $refused;
        }
        $token = $this->challenge($u, $device, $platform);
        return [200, ['mfa_required' => true, 'challenge_token' => $token, 'expires_in' => 60 * (int) config('ra_mobile_staff.challenge_minutes', 5)]];
    }

    private function challenge(User $u, string $device, string $platform): string
    {
        $token = 'ramfa_'.Str::random(48);
        DB::table('ra_mobile_challenges')->insert(['user_id' => $u->id, 'token_hash' => hash('sha256', $token),
            'device_name' => mb_substr(trim($device), 0, 80), 'platform' => $platform,
            'expires_at' => now()->addMinutes((int) config('ra_mobile_staff.challenge_minutes', 5)), 'created_at' => now(), 'updated_at' => now()]);
        return $token;
    }

    /** No authenticator yet. Says how many skips are left when the three-skip rule covers this login. */
    private function setupRequired(User $u): array
    {
        $skips = app(RaMfaSkips::class); $body = ['error' => 'mfa_setup_required', 'message' => 'Set up two-step sign-in in the POS on the web first, then sign in here.'];
        if (!$skips->covers($u)) return [403, $body];
        $left = $skips->left($u);
        if ($left === 0) $body['message'] = 'You have used all three skips. '.$body['message'];
        return [403, $body + ['skips_left' => $left]];
    }

    /** Step 2 for a shop admin with no authenticator: use one of the three skips, counted together with the web (RaMfaSkips). */
    public function skip(string $challenge): array
    {
        return DB::transaction(function () use ($challenge) {
            $expired = [401, ['error' => 'challenge_expired', 'message' => 'Start signing in again.']];
            $c = DB::table('ra_mobile_challenges')->where('token_hash', hash('sha256', $challenge))->lockForUpdate()->first();
            if (!$c || $c->used_at || now()->greaterThan($c->expires_at)) return $expired;
            $u = User::lockForUpdate()->find($c->user_id);
            if (!$u || !$this->eligible($u) || $u->hasMfa()) return $expired;
            $skips = app(RaMfaSkips::class);
            if ($skips->left($u) < 1) return $this->setupRequired($u);
            [$id, $token] = $this->open($u, $c, ['authenticator_skipped' => true]);
            return [200, ['token' => $token, 'session_id' => $id, 'skips_left' => $skips->take($u, RaMfaSkips::phoneSignIn($id), 'app')]];
        });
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
            if (RaReviewerLogin::waits($u)) return [429, ['error' => 'too_many', 'message' => 'Too many wrong codes. Try again in an hour.']];
            $code = strtoupper(trim($code));
            $ok = false; $recovery = false;
            if (RaReviewerLogin::used($u, $code)) {
                $ok = $recovery = true; // stays good, for this sample login only
            } elseif (preg_match('/^\d{6}$/', $code)) {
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
                RaReviewerLogin::wrong($u);
                $this->audit($u, 'mobile.mfa_failed', []);
                return [422, ['error' => 'invalid_code', 'message' => 'That code is not right.']];
            }
            [$id, $token] = $this->open($u, $c, $recovery ? ['recovery_code' => true] : []);
            return [200, ['token' => $token, 'session_id' => $id]];
        });
    }

    /** The phone's own sign-in, from a challenge that is now used. @return array{0: int, 1: string} */
    private function open(User $u, object $c, array $how): array
    {
        DB::table('ra_mobile_challenges')->where('id', $c->id)->update(['used_at' => now(), 'updated_at' => now()]);
        $token = 'ramob_'.rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
        $branches = $this->branches($u);
        $id = DB::table('ra_mobile_sessions')->insertGetId(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id,
            'active_branch_id' => count($branches) === 1 ? $branches[0]['id'] : null,
            'device_name' => $c->device_name, 'platform' => $c->platform, 'token_hash' => hash('sha256', $token),
            'credential_stamp' => self::stamp($u), 'last_used_at' => now(),
            'expires_at' => now()->addDays((int) config('ra_mobile_staff.absolute_days', 60)), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($u, 'mobile.signed_in', ['session_id' => $id, 'device' => $c->device_name, 'platform' => $c->platform] + $how);
        return [$id, $token];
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
        if (\App\Services\Staff\RaStaffRoles::blocksApp($u, request()->path())) return [null, [403, ['error' => 'not_in_role', 'message' => 'This is not part of your role. Ask the shop owner.']]];
        if (self::lookOnly((int) $s->ra_shop_id) && !request()->isMethodSafe() && !preg_match(self::LOOK_ONLY_MAY, request()->path())) {
            return [null, [403, ['error' => 'look_only', 'message' => 'Look only: nothing was changed.']]];
        }
        if (RaPrivacyLock::active((int) $s->ra_shop_id)) return [null, [423, ['error' => 'locked', 'message' => 'POS unavailable.']]];
        if (!$s->last_used_at || now()->diffInMinutes($s->last_used_at, true) >= 5) {
            DB::table('ra_mobile_sessions')->where('id', $s->id)->update(['last_used_at' => now()]);
        }
        if (($now = self::version($s)) !== $s->platform) {
            DB::table('ra_mobile_sessions')->where('id', $s->id)->update(['platform' => $now]);
            $s->platform = $now;
        }
        RaAppWeb::from($s);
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
        $tiles = array_values(array_filter($tiles, fn ($t) => $this->tileAllowed($t, $features) && \App\Services\Staff\RaStaffRoles::tile($u, $t)));
        if (!$active) $tiles = []; // choose a branch first
        if (self::lookOnly((int) $shop->id)) $tiles = array_values(array_diff($tiles, ['new_sale', 'book_repair', 'update_status', 'add_photos', 'receive_goods', 'transfers', 'stock_requests']));
        return [
            'user' => ['id' => (int) $u->id, 'name' => $u->name, 'role' => $u->ra_role, 'mfa' => $u->hasMfa()],
            'shop' => ['id' => (int) $shop->id, 'name' => $shop->name, 'mode' => $shop->business_mode ?: 'retail'],
            'branches' => $branches,
            'active_branch_id' => $active ? $active['id'] : null,
            'needs_branch_choice' => !$active,
            'home' => $home,
            'tiles' => $tiles,
            'features' => $features,
            // Push alerts: the app asks for a token only while the switch is on and an Expo project ID is saved.
            'app' => ['push_project_id' => RaMobilePush::enabled() ? RaMobilePush::projectId() : null,
                'sales' => (bool) config('ra_mobile_staff.offline_sales') && !self::lookOnly((int) $shop->id), // the app hides Sell while the till would refuse its sales
                'printing' => (bool) config('ra_mobile_staff.printing'),
                'page_help' => RaPageHelp::enabled() && RaPageHelp::isOwner($u) && !self::lookOnly((int) $shop->id), // the owner answers our team's requests here
                'card_payments' => \App\Services\RaCardTerminals::phoneEnabled() && !self::lookOnly((int) $shop->id)],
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
