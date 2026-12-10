<?php

namespace App\Services;

use App\Models\RaShop;
use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Super Admin mobile app (pilot): read-only shop list, shop status and enabled modules.
 * Only active Super Admins with two-step sign-in. No writes, impersonation, payment controls or permission editing.
 * A password, role, status or two-step change ends every phone session on the next request.
 */
class RaMobileAdmin
{
    public function enabled(): bool { return (bool) config('ra_mobile_admin.enabled'); }

    public static function stamp(User $u): string
    {
        return hash('sha256', implode('|', [$u->id, $u->ra_role, $u->ra_status, $u->password, (string) $u->mfa_secret, (string) $u->mfa_enabled_at]));
    }

    public function eligible(?User $u): bool
    {
        return $u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed() && !$u->ra_support_grant_id;
    }

    public function start(string $email, string $password, string $device, string $platform): array
    {
        $u = User::where('email', mb_strtolower(trim($email)))->first();
        if (!$u || !Hash::check($password, (string) $u->password) || !$this->eligible($u)) {
            if ($u) $this->audit($u, 'admin_mobile.sign_in_refused', []);
            return [401, ['error' => 'invalid_credentials', 'message' => 'Email or password is not right, or this account cannot use the app.']];
        }
        if (!$u->hasMfa()) return [403, ['error' => 'mfa_setup_required', 'message' => 'Set up two-step sign-in on the web first, then sign in here.']];
        $token = 'raadc_'.Str::random(48);
        DB::table('ra_admin_mobile_tokens')->where('user_id', $u->id)->where('kind', 'challenge')->delete();
        DB::table('ra_admin_mobile_tokens')->insert(['user_id' => $u->id, 'kind' => 'challenge', 'token_hash' => hash('sha256', $token), 'device_name' => mb_substr(trim($device), 0, 80),
            'platform' => $platform, 'expires_at' => now()->addMinutes((int) config('ra_mobile_admin.challenge_minutes', 5)), 'created_at' => now(), 'updated_at' => now()]);
        return [200, ['challenge_token' => $token, 'expires_in' => 60 * (int) config('ra_mobile_admin.challenge_minutes', 5)]];
    }

    public function verify(string $challenge, string $code): array
    {
        return DB::transaction(function () use ($challenge, $code) {
            $c = DB::table('ra_admin_mobile_tokens')->where('kind', 'challenge')->where('token_hash', hash('sha256', $challenge))->lockForUpdate()->first();
            if (!$c || now()->greaterThan($c->expires_at) || $c->attempts >= (int) config('ra_mobile_admin.challenge_attempts', 5)) {
                return [401, ['error' => 'challenge_expired', 'message' => 'Start signing in again.']];
            }
            $u = User::lockForUpdate()->find($c->user_id);
            if (!$this->eligible($u) || !$u->hasMfa()) return [401, ['error' => 'challenge_expired', 'message' => 'Start signing in again.']];
            $code = strtoupper(trim($code));
            $ok = false;
            if (preg_match('/^\d{6}$/', $code)) {
                $step = RaTotp::verify((string) $u->mfa_secret, $code);
                if ($step !== null && $step > (int) $u->mfa_last_step) { $u->forceFill(['mfa_last_step' => $step])->save(); $ok = true; }
            } elseif (preg_match('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/', $code)) {
                $hashes = (array) $u->mfa_recovery_codes; $h = hash('sha256', $code);
                if (in_array($h, $hashes, true)) { $u->forceFill(['mfa_recovery_codes' => array_values(array_diff($hashes, [$h]))])->save(); $ok = true; }
            }
            if (!$ok) {
                DB::table('ra_admin_mobile_tokens')->where('id', $c->id)->increment('attempts');
                $this->audit($u, 'admin_mobile.mfa_failed', []);
                return [422, ['error' => 'invalid_code', 'message' => 'That code is not right.']];
            }
            DB::table('ra_admin_mobile_tokens')->where('id', $c->id)->delete();
            $token = 'raadm_'.rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
            $id = DB::table('ra_admin_mobile_tokens')->insertGetId(['user_id' => $u->id, 'kind' => 'session', 'token_hash' => hash('sha256', $token), 'credential_stamp' => self::stamp($u),
                'device_name' => $c->device_name, 'platform' => $c->platform, 'last_used_at' => now(),
                'expires_at' => now()->addDays((int) config('ra_mobile_admin.absolute_days', 7)), 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($u, 'admin_mobile.signed_in', ['session_id' => $id, 'device' => $c->device_name, 'platform' => $c->platform]);
            return [200, ['token' => $token]];
        });
    }

    /** [user, session] or [null, [status, body]]. */
    public function authenticate(?string $bearer): array
    {
        $deny = [null, [401, ['error' => 'signed_out', 'message' => 'Sign in again.']]];
        if (!is_string($bearer) || !preg_match('/^raadm_[A-Za-z0-9_-]{48}$/D', $bearer)) return $deny;
        $s = DB::table('ra_admin_mobile_tokens')->where('kind', 'session')->where('token_hash', hash('sha256', $bearer))->first();
        if (!$s || $s->revoked_at) return $deny;
        $u = User::withTrashed()->find($s->user_id);
        $reason = null;
        if (now()->greaterThan($s->expires_at) || ($s->last_used_at && now()->subHours((int) config('ra_mobile_admin.idle_hours', 12))->greaterThan($s->last_used_at))) $reason = 'expired';
        elseif (!$this->eligible($u) || !$u->hasMfa() || !hash_equals((string) $s->credential_stamp, self::stamp($u))) $reason = 'account_changed';
        if ($reason) {
            DB::table('ra_admin_mobile_tokens')->where('id', $s->id)->update(['revoked_at' => now(), 'revoke_reason' => $reason, 'updated_at' => now()]);
            return $deny;
        }
        if (!$s->last_used_at || now()->diffInMinutes($s->last_used_at, true) >= 5) DB::table('ra_admin_mobile_tokens')->where('id', $s->id)->update(['last_used_at' => now()]);
        return [$u, $s];
    }

    public function revoke(object $s): void
    {
        DB::table('ra_admin_mobile_tokens')->where('id', $s->id)->update(['revoked_at' => now(), 'revoke_reason' => 'signed_out', 'updated_at' => now()]);
    }

    public function overview(): array
    {
        $counts = RaShop::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        return ['shops' => (int) RaShop::count(), 'by_status' => ['approved' => (int) ($counts['approved'] ?? 0), 'pending' => (int) ($counts['pending'] ?? 0),
            'suspended' => (int) ($counts['suspended'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0)]];
    }

    public function shops(string $q, string $status): array
    {
        $query = RaShop::query()->withCount(['branches', 'staff']);
        if (in_array($status, ['pending', 'approved', 'rejected', 'suspended'], true)) $query->where('status', $status);
        if ($q !== '') $query->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('slug', 'like', '%'.$q.'%'));
        return $query->orderBy('name')->limit(200)->get()->map(fn ($s) => [
            'id' => (int) $s->id, 'name' => $s->name, 'status' => $s->status, 'mode' => $s->business_mode ?: 'retail',
            'branches' => (int) $s->branches_count, 'staff' => (int) $s->staff_count, 'created_at' => optional($s->created_at)->toIso8601String(),
        ])->all();
    }

    public function shop(int $id): ?array
    {
        $s = RaShop::query()->withCount(['branches', 'staff'])->find($id);
        if (!$s) return null;
        $planId = DB::table('ra_feature_shop_plans')->where('ra_shop_id', $s->id)->value('plan_id') ?? RaShopFeatures::DEFAULT_PLAN;
        $plan = DB::table('ra_feature_plans')->where('id', $planId)->value('name') ?? 'Default';
        $modules = collect(RaShopFeatures::states((int) $s->id))->map(fn ($f, $k) => ['key' => $k, 'name' => $f['name'], 'entitled' => (bool) $f['entitled'], 'enabled' => (bool) $f['enabled']])->values()->all();
        return ['id' => (int) $s->id, 'name' => $s->name, 'slug' => $s->slug, 'status' => $s->status, 'mode' => $s->business_mode ?: 'retail', 'plan' => $plan,
            'branches' => (int) $s->branches_count, 'staff' => (int) $s->staff_count, 'reviewed_at' => optional($s->reviewed_at)->toIso8601String(),
            'created_at' => optional($s->created_at)->toIso8601String(), 'modules' => $modules,
            'modules_enabled' => count(array_filter($modules, fn ($m) => $m['enabled'])), 'modules_total' => count($modules)];
    }

    public function audit(User $u, string $action, array $meta): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => null, 'actor_id' => $u->id, 'action' => $action, 'details' => json_encode($meta), 'created_at' => now(), 'updated_at' => now()]);
    }
}
