<?php

namespace App\Http\Middleware;

use App\Services\StorefrontRequests;
use App\Support\RaShopFeatures;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class EnsureRetailMobileEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        // The customer app uses the configured fallback shop and branch.
        \App\Support\StorefrontTenant::use(\App\Support\StorefrontTenant::fallbackShop(), \App\Support\StorefrontTenant::fallbackBranch());
        $shop = StorefrontRequests::shop();
        $available = DB::table('ra_shops as shop')
            ->join('ra_branches as branch', 'branch.ra_shop_id', '=', 'shop.id')
            ->where('shop.id', $shop)->where('shop.status', 'approved')
            ->where('branch.id', StorefrontRequests::branch())->where('branch.is_active', true)
            ->whereNull('branch.deleted_at')->exists();

        if (!$available || !RaShopFeatures::allows($shop, 'retail-customer-app')) {
            return response()->json(['message' => 'This shop’s customer app is unavailable.'], 403)
                ->header('Cache-Control', 'private, no-store');
        }
        return $next($request)->header('Cache-Control', 'private, no-store');
    }
}
