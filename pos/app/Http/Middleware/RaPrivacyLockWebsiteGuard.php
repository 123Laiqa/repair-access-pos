<?php

namespace App\Http\Middleware;

use App\Services\RaPrivacyLock;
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
        }

        return $next($request);
    }
}
