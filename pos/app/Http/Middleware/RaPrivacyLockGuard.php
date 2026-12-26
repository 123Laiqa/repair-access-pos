<?php

namespace App\Http\Middleware;

use App\Services\RaPrivacyLock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * While a shop is under Privacy Lock, any signed-in member of that shop (owner, staff or support identity)
 * is signed out and shown a neutral page with no shop data. Platform staff and other shops are unaffected.
 */
class RaPrivacyLockGuard
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if (!$u || !$u->ra_shop_id || !RaPrivacyLock::active((int) $u->ra_shop_id)) return $next($request);

        // Shut down with the header button: the page also says how to reopen.
        $reopen = RaPrivacyLock::active((int) $u->ra_shop_id)->website_mode ?? null;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return self::unavailable($request, 423, $reopen !== null);
    }

    public static function unavailable(Request $request, int $status = 423, bool $reopen = false)
    {
        if ($request->expectsJson()) return response()->json(['message' => 'POS unavailable.'], $status)->header('Cache-Control', 'no-store');

        return response()->view('ra.privacy-lock.unavailable', ['reopen' => $reopen], $status)->header('Cache-Control', 'no-store');
    }
}
