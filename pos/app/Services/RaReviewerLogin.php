<?php

namespace App\Services;

use App\Console\Commands\RaPlayReviewer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, RateLimiter};
use Illuminate\Support\Str;

/**
 * The app store reviewer's own login (owner, 27 Dec 2026): one manager in one made-up shop whose code keeps working,
 * because the store asks for details it can use again. For everyone else a code still works once.
 */
final class RaReviewerLogin
{
    public const WRONG = 10; // wrong codes in an hour, then it waits
    /** What it may not do: change its own sign-in, or write to people outside the sample shop. */
    private const NOT = ['ra.account.emails.*', 'ra.account.signout_everywhere', 'ra.mfa.setup', 'ra.mfa.setup.save', 'ra.mfa.codes', 'ra.password.*'];
    private const NOT_SEND = ['ra.invite', 'ra.invite.*', 'ra.email.*', 'ra.newsletter.*', 'ra.my_email.*', 'ra.whatsapp*', 'ra.support_access*', 'ra.live_support*'];

    /** The address, the role, the shop and our own record of making it must all agree. */
    public static function is(?User $u): bool
    {
        return $u && $u->email === RaPlayReviewer::EMAIL && $u->ra_role === 'manager' && $u->ra_status === 'active'
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('slug', RaPlayReviewer::SLUG)->exists()
            && DB::table('ra_audit_logs')->where('ra_shop_id', $u->ra_shop_id)->whereNull('actor_id')->where('action', 'app_review.login_made')->where('details->user_id', $u->id)->exists();
    }

    public static function waits(User $u): bool
    {
        return self::is($u) && RateLimiter::tooManyAttempts('ra-reviewer:'.$u->id, self::WRONG);
    }

    public static function wrong(User $u): void
    {
        if (self::is($u)) RateLimiter::hit('ra-reviewer:'.$u->id, 3600);
    }

    /** Its code is ten digits, so it can be typed on the app's number pad. */
    public static function used(User $u, string $code): bool
    {
        return preg_match('/^\d{10}$/D', $code) && in_array(hash('sha256', $code), (array) $u->mfa_recovery_codes, true) && self::is($u);
    }

    public static function mayNot(User $u, Request $r): bool
    {
        $n = (string) $r->route()?->getName();
        return (Str::is(self::NOT, $n) || (!$r->isMethodSafe() && Str::is(self::NOT_SEND, $n))) && self::is($u);
    }
}
