<?php

namespace App\Http\Middleware;

use App\Services\RaCustomerMarket;
use App\Support\StorefrontTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** 0125: the shared app reaches a shop by its listing name; only published listings resolve. */
final class ResolveMarketSeller
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(RaCustomerMarket::enabled(), 404);
        if (($slug = $request->route('slug')) !== null) {
            $seller = app(RaCustomerMarket::class)->published((string) $slug);
            abort_unless($seller, 404);
            StorefrontTenant::use((int) $seller->ra_shop_id, $seller->default_branch_id ? (int) $seller->default_branch_id : null);
            $request->attributes->set('market_seller', $seller);
            // Reused storefront actions take positional route parameters; the slug is not one of them.
            $request->route()->forgetParameter('slug');
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
