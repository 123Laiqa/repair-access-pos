<?php

namespace App\Http\Middleware;

use App\Services\RaPrivacyLock;
use App\Services\RaShutdown;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Q-LCK-2: when the owner also chose to take the website offline, the shop's website API keys stop answering.
 * Storefront pages are covered where the shop is chosen (StorefrontTenant::use). Without that choice the
 * website keeps working during a lock.
 * Q-WEB-3: the same applies once a failed website renewal's grace period has ended.
 */
class RaPrivacyLockWebsiteGuard
{
    public function handle(Request $request, Closure $next)
    {
        RaPrivacyLock::flush(); // the lock cache lives for one request only
        \App\Services\RaWebsiteRenewal::flush();
        $token = $request->bearerToken();
        if (is_string($token) && $token !== '' && strlen($token) <= 200 && Schema::hasTable('ra_api_clients')) {
            $shop = DB::table('ra_api_clients')->where('token_hash', hash('sha256', $token))->value('ra_shop_id');
            if ($shop && ((Schema::hasTable('ra_shop_locks') && RaPrivacyLock::websiteOffline((int) $shop)) || \App\Services\RaWebsiteRenewal::websiteOffline((int) $shop))) {
                return response()->json(['message' => 'Service unavailable.'], 503)->header('Cache-Control', 'no-store');
            }
            if ($shop && !$request->isMethodSafe() && Schema::hasTable('ra_shop_locks') && RaPrivacyLock::websitePaused((int) $shop) && !self::accountRequest($request)) return self::paused();
        }

        return $next($request);
    }

    /** What a customer may still do on a paused website: sign in and out, look after their account, write to support. */
    public static function accountRequest(Request $request): bool
    {
        return preg_match('~(^|/)account/(code|verify|logout|claim|settings|promo|support|support/[0-9]+/reply)$~D', $request->path()) === 1;
    }

    /** The website pages show "error"; the public API shows "message". */
    public static function paused()
    {
        return response()->json(['error' => RaShutdown::PAUSED, 'message' => RaShutdown::PAUSED, 'paused' => true], 503)->header('Cache-Control', 'no-store');
    }
}
