<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Seven-day authenticator setup window for new shop accounts (owner approval, 9 Dec 2026).
 *
 * A verified Super Admin may let a newly created shop owner or manager set up their authenticator
 * later. The deadline is 7 days from the account's creation and is never moved. Only accounts
 * that have never enrolled and never had their authenticator reset qualify. Super Admin, support
 * identities, enrolled users and reset users keep the normal rule. Sensitive actions stay blocked
 * until setup is done. Enrolling, revocation or the deadline ends the window at once.
 */
class RaMfaDeferral
{
    public const DAYS = 7;

    /** Actions that need a verified identity even during the window. */
    public const PROTECTED_ROUTES = [
        'ra.staff.create', 'ra.staff.update', 'ra.staff.archive', 'ra.staff.permanent', 'ra.staff.restore', 'ra.staff.toggle',
        'ra.mfa.reset', 'ra.account.emails.add', 'ra.account.emails.remove', 'ra.account.emails.verify',
        'ra.support_access.decide', 'ra.w118.access.update', 'ra.privacy_lock', 'ra.privacy_lock.lock', 'ra.logins', 'ra.logins.*', 'ra.shutdown.settings', 'ra.shutdown.passcode',
        'ra.accounting.connect', 'ra.live_support.start', 'ra.w128.*', 'ra.stock-drafts.apply', 'ra.stock-drafts.drive-key', 'ra.stock-drafts.drive-key-remove',
        'ra.connector.authorize', 'ra.connector.allow', // connecting an assistant: always with a code typed now
        'ra.crm-super-admin.enter', 'ra.crm-super-admin.consume', // native authenticator required for owner handover
    ];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_mfa_deferrals');
    }

    public static function protectedRoute(?string $name): bool
    {
        if ($name === null) return false;
        foreach (self::PROTECTED_ROUTES as $p) if (\Illuminate\Support\Str::is($p, $name)) return true;
        return false;
    }

    /** Why an account cannot be given the window, or null when it can. */
    public function ineligible(User $u): ?string
    {
        if ($u->ra_role === 'super_admin' || !$u->ra_shop_id) return 'Super Admin and platform accounts always need an authenticator.';
        if ($u->ra_support_grant_id) return 'Support identities use their own verification.';
        if (!$u->mfaRequired()) return 'This account does not need an authenticator.';
        if ($u->hasMfa()) return 'This account already uses an authenticator.';
        if ($this->everEnrolledOrReset($u)) return 'This account set up or reset an authenticator before, so the normal rule applies.';
        if (!$u->created_at || now()->gte($this->deadlineFor($u))) return 'The account is more than 7 days old.';
        if ($u->ra_status !== 'active') return 'The account is not active.';
        return null;
    }

    public function deadlineFor(User $u): Carbon
    {
        return Carbon::parse($u->created_at)->addDays(self::DAYS);
    }

    private function everEnrolledOrReset(User $u): bool
    {
        if ($u->mfa_enabled_at !== null || !empty($u->mfa_recovery_codes)) return true;
        return DB::table('ra_audit_logs')->where(function ($q) use ($u) {
            $q->where(fn ($w) => $w->where('actor_id', $u->id)->where('action', 'auth.mfa_enrolled'))
              ->orWhere(fn ($w) => $w->where('action', 'auth.mfa_reset')->where('details', json_encode(['user_id' => $u->id])));
        })->exists() || DB::table('ra_mfa_deferrals')->where('user_id', $u->id)->where('end_reason', 'enrolled')->exists();
    }

    /** The account's open window, after closing it if the deadline passed. */
    public function active(?User $u): ?object
    {
        if (!$u || !self::installed() || $u->ra_role === 'super_admin' || $u->ra_support_grant_id) return null;
        $row = DB::table('ra_mfa_deferrals')->where('user_id', $u->id)->whereNull('ended_at')->orderByDesc('id')->first();
        if (!$row) return null;
        if ((int) $row->ra_shop_id !== (int) $u->ra_shop_id) return null;
        if ($u->hasMfa()) {
            $this->close($row, 'enrolled', $u->id);
            return null;
        }
        if (now()->gte(Carbon::parse($row->expires_at))) {
            $this->close($row, 'expired', null);
            return null;
        }
        return $row;
    }

    public function grant(User $admin, User $target, ?string $reason): object
    {
        abort_unless($admin->ra_role === 'super_admin' && $admin->ra_status === 'active', 403);
        if ($why = $this->ineligible($target)) throw ValidationException::withMessages(['user_id' => $why]);
        if ($this->active($target)) throw ValidationException::withMessages(['user_id' => 'This account already has a setup window.']);
        $start = Carbon::parse($target->created_at);
        $id = DB::table('ra_mfa_deferrals')->insertGetId([
            'user_id' => $target->id, 'ra_shop_id' => $target->ra_shop_id, 'granted_by' => $admin->id,
            'starts_at' => $start, 'expires_at' => $start->copy()->addDays(self::DAYS),
            'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 300) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = DB::table('ra_mfa_deferrals')->find($id);
        $this->audit($admin->id, (int) $target->ra_shop_id, 'auth.mfa_deferral_granted',
            ['user_id' => $target->id, 'starts_at' => (string) $row->starts_at, 'expires_at' => (string) $row->expires_at]);
        return $row;
    }

    public function revoke(User $admin, int $id): void
    {
        abort_unless($admin->ra_role === 'super_admin' && $admin->ra_status === 'active', 403);
        $row = DB::table('ra_mfa_deferrals')->where('id', $id)->whereNull('ended_at')->first();
        abort_unless($row, 404);
        $this->close($row, 'revoked', $admin->id);
    }

    public function enrolled(User $u): void
    {
        if (!self::installed()) return;
        $row = DB::table('ra_mfa_deferrals')->where('user_id', $u->id)->whereNull('ended_at')->first();
        if ($row) $this->close($row, 'enrolled', $u->id);
    }

    private function close(object $row, string $reason, ?int $by): void
    {
        $n = DB::table('ra_mfa_deferrals')->where('id', $row->id)->whereNull('ended_at')
            ->update(['ended_at' => now(), 'end_reason' => $reason, 'ended_by' => $by, 'updated_at' => now()]);
        if ($n) $this->audit($by, (int) $row->ra_shop_id, 'auth.mfa_deferral_' . $reason, ['user_id' => (int) $row->user_id]);
    }

    private function audit(?int $actor, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
