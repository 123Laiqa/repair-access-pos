<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Three skips of the authenticator setup for each shop admin, one for each sign-in (owner, 30 Dec 2026).
 *
 * The count belongs to the login, on the server, and is shared by the web and the staff phone app. It never goes back up.
 * At the fourth sign-in setup is required. Sensitive actions need setup first throughout (RaMfaDeferral::PROTECTED_ROUTES).
 * Super Admins, support identities and other staff get no skips. Neither does a login that had an authenticator before
 * (a reset after a lost phone), or one whose seven-day window a Super Admin ended: both must set up at the next page.
 */
final class RaMfaSkips
{
    public const MAX = 3;
    /** Session key: which sign-in this web session is. */
    public const SESSION = 'ra_mfa_sign_in';

    public static function enabled(): bool
    {
        return (bool) config('ra_identity.mfa_skips_enabled') && Schema::hasTable('ra_mfa_skips');
    }

    /** The three-skip rule covers this login, whether or not any are left. */
    public function covers(User $u): bool
    {
        return !$u->hasMfa() && $u->ra_shop_id && $u->ra_role !== 'super_admin' && !$u->ra_support_grant_id
            && in_array($u->ra_role, (array) config('ra_identity.mfa_roles', []), true) && self::enabled()
            && !$this->mustSetUp($u);
    }

    /** It had an authenticator before, or a Super Admin ended its window. */
    private function mustSetUp(User $u): bool
    {
        return DB::table('ra_audit_logs')->where('actor_id', $u->id)->where('action', 'auth.mfa_enrolled')->exists()
            || (RaMfaDeferral::installed() && DB::table('ra_mfa_deferrals')->where('user_id', $u->id)->whereIn('end_reason', ['enrolled', 'revoked'])->exists());
    }

    public function left(User $u): int
    {
        return $this->covers($u) ? max(0, self::MAX - $this->used($u)) : 0;
    }

    private function used(User $u): int
    {
        return DB::table('ra_mfa_skips')->where('user_id', $u->id)->count();
    }

    /** Names this web session's sign-in the first time it is asked, so pressing Skip twice uses one skip. */
    public static function webSignIn(Request $r): string
    {
        $s = $r->session();
        if (!$s->get(self::SESSION)) $s->put(self::SESSION, 'web-'.Str::random(40));
        return (string) $s->get(self::SESSION);
    }

    public static function phoneSignIn(int $phone): string
    {
        return 'app-'.$phone;
    }

    /** Was a skip used at this sign-in? */
    public function skipped(User $u, ?string $signIn): bool
    {
        return $signIn && $this->covers($u) && DB::table('ra_mfa_skips')->where('user_id', $u->id)->where('sign_in', hash('sha256', $signIn))->exists();
    }

    /** Uses one skip for this sign-in. Returns how many are left, or null when there was none to use. */
    public function take(User $u, string $signIn, string $via): ?int
    {
        return DB::transaction(function () use ($u, $signIn, $via) {
            $u = User::lockForUpdate()->find($u->id); // one at a time for each login
            if (!$u || !$this->covers($u)) return null;
            $used = $this->used($u);
            if ($this->skipped($u, $signIn)) return self::MAX - $used;
            if ($used >= self::MAX) return null;
            DB::table('ra_mfa_skips')->insert(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'skip_no' => $used + 1,
                'sign_in' => hash('sha256', $signIn), 'via' => $via, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => 'auth.mfa_setup_later',
                'details' => json_encode(['skip' => $used + 1, 'left' => self::MAX - $used - 1, 'via' => $via]), 'created_at' => now(), 'updated_at' => now()]);
            return self::MAX - $used - 1;
        });
    }
}
