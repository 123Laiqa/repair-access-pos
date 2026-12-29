<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * 0815: fewer repeat sign-ins without removing two-step sign-in.
 *  - "Keep me signed in" (bounded remember cookie) and "Trust this device" (skip the code on one private device).
 *  - Both end on sign-out, password reset, authenticator reset and "Sign out everywhere".
 *  - Sessions that skipped the code through a trusted device must enter a fresh code for sensitive actions.
 *  - Staging/local only: named synthetic accounts may skip the code until a deadline at most 7 days away.
 */
final class RaSignInMemory
{
    public const COOKIE = 'ra_mfa_device';
    public const SESSION_TRUSTED = 'ra_mfa_via_trusted_device';

    public static function rememberEnabled(): bool
    {
        return (bool) config('ra_identity.remember_enabled');
    }

    public static function rememberMinutes(): int
    {
        return (int) config('ra_identity.remember_days', 30) * 1440;
    }

    public static function trustEnabled(?User $u = null): bool
    {
        if (!config('ra_identity.mfa_trust_enabled') || !Schema::hasTable('ra_mfa_trusted_devices')) return false;
        return $u === null || in_array($u->ra_role, (array) config('ra_identity.mfa_trust_roles', []), true);
    }

    /** Remember this device for the signed-in user; returns the cookie to queue. */
    public function trust(Request $r, User $u): void
    {
        if (!self::trustEnabled($u)) return;
        $secret = Str::random(64);
        $days = (int) config('ra_identity.mfa_trust_days', 30);
        DB::table('ra_mfa_trusted_devices')->insert(['user_id' => $u->id, 'token_hash' => hash('sha256', $secret),
            'label' => mb_substr((string) $r->userAgent(), 0, 120) ?: null, 'ip' => $r->ip(), 'expires_at' => now()->addDays($days),
            'created_at' => now(), 'updated_at' => now()]);
        // Laravel encrypts cookies; HttpOnly, Secure on HTTPS, SameSite=Lax.
        Cookie::queue(Cookie::make(self::COOKIE, $u->id.'|'.$secret, $days * 1440, null, null, $r->isSecure(), true, false, 'lax'));
        $this->audit($u, 'auth.mfa_device_trusted', ['days' => $days]);
    }

    /** True when this request carries a live trusted-device cookie for this user. */
    public function trusted(Request $r, User $u): bool
    {
        if (!self::trustEnabled($u) || !$u->hasMfa()) return false;
        $raw = (string) $r->cookie(self::COOKIE, '');
        if (!str_contains($raw, '|')) return false;
        [$id, $secret] = explode('|', $raw, 2);
        if ((int) $id !== (int) $u->id || strlen($secret) !== 64) return false;
        $row = DB::table('ra_mfa_trusted_devices')->where('user_id', $u->id)->where('token_hash', hash('sha256', $secret))
            ->whereNull('revoked_at')->where('expires_at', '>', now())->first();
        // A device trusted before the authenticator was (re)enrolled is not trusted.
        if (!$row || ($u->mfa_enabled_at && $u->mfa_enabled_at->gt($row->created_at))) return false;
        DB::table('ra_mfa_trusted_devices')->where('id', $row->id)->update(['last_used_at' => now(), 'updated_at' => now()]);
        return true;
    }

    /** Ends this device's trust (sign-out). */
    public function forgetThisDevice(Request $r, ?User $u): void
    {
        $raw = (string) $r->cookie(self::COOKIE, '');
        if ($u && str_contains($raw, '|') && Schema::hasTable('ra_mfa_trusted_devices')) {
            [, $secret] = explode('|', $raw, 2);
            DB::table('ra_mfa_trusted_devices')->where('user_id', $u->id)->where('token_hash', hash('sha256', $secret))->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
        }
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    /** Sign out everywhere: remember cookies, server sessions and trusted devices. */
    public function forgetEverywhere(User $u, string $reason): void
    {
        $u->forceFill(['remember_token' => Str::random(60)])->save();
        RaCustomerHandover::invalidateVerifiedSessions($u);
        try { DB::table('sessions')->where('user_id', $u->id)->delete(); } catch (\Throwable) {}
        if (Schema::hasTable('ra_mfa_trusted_devices')) {
            DB::table('ra_mfa_trusted_devices')->where('user_id', $u->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        }
        $this->audit($u, 'auth.signed_out_everywhere', ['reason' => $reason]);
    }

    public function revokeDevice(User $u, int $id): bool
    {
        return Schema::hasTable('ra_mfa_trusted_devices') && DB::table('ra_mfa_trusted_devices')->where('user_id', $u->id)->where('id', $id)
            ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]) === 1;
    }

    public function devices(User $u)
    {
        if (!Schema::hasTable('ra_mfa_trusted_devices')) return collect();
        return DB::table('ra_mfa_trusted_devices')->where('user_id', $u->id)->whereNull('revoked_at')->where('expires_at', '>', now())
            ->orderByDesc('created_at')->get(['id', 'label', 'ip', 'created_at', 'last_used_at', 'expires_at']);
    }

    /**
     * Staging/local test accounts only. Needs: non-production environment, a synthetic @example.test address named in
     * RA_STAGING_MFA_EXEMPT_EMAILS, a non-admin shop role, and RA_STAGING_MFA_EXEMPT_UNTIL in the future and at most 7 days away.
     */
    public static function stagingExempt(User $u): bool
    {
        if (!app()->environment(['staging', 'local', 'testing'])) return false;
        if ($u->ra_role === 'super_admin' || !$u->ra_shop_id) return false;
        $email = strtolower((string) $u->email);
        if (!str_ends_with($email, '@example.test')) return false;
        if (!in_array($email, array_map('strtolower', (array) config('ra_identity.staging_mfa_exempt_emails', [])), true)) return false;
        try { $until = \Carbon\Carbon::parse((string) config('ra_identity.staging_mfa_exempt_until')); } catch (\Throwable) { return false; }
        return $until->isFuture() && $until->lte(now()->addDays(7));
    }

    public function audit(User $u, string $action, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
