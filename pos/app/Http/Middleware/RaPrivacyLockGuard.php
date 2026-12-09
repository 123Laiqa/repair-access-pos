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

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return self::unavailable($request);
    }

    public static function unavailable(Request $request, int $status = 423)
    {
        if ($request->expectsJson()) return response()->json(['message' => 'POS unavailable.'], $status)->header('Cache-Control', 'no-store');

        return response()->view('ra.privacy-lock.unavailable', [], $status)->header('Cache-Control', 'no-store');
    }
}
