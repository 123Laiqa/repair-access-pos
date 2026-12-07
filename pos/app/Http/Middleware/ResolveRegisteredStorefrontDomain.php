<?php

namespace App\Http\Middleware;

use App\Support\StorefrontTenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Website account endpoints ONLY.
 * Do not use the mobile fallback tenant for public website customers.
 */
final class ResolveRegisteredStorefrontDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        StorefrontTenant::reset();
        try {
            $host = StorefrontTenant::normalise($request->getHost());
            abort_unless($host !== '' && Schema::hasTable('ra_storefront_domains'), 404);

            $domain = DB::table('ra_storefront_domains')->where('domain', $host)->first();
            abort_unless($domain && (int) $domain->ra_shop_id > 0, 404);
            $shop = DB::table('ra_shops')->where('id', $domain->ra_shop_id)
                ->where('status', 'approved')->first();
            abort_unless($shop, 404);

            $branches = DB::table('ra_branches')->where('ra_shop_id', $shop->id)
                ->where('is_active', 1)->whereNull('deleted_at');

            if ($domain->default_branch_id !== null) {
                $branch = (clone $branches)->where('id', $domain->default_branch_id)->first();
            } else {
                $branch = $branches->orderBy('id')->first();
            }
            abort_unless($branch, 404);
            StorefrontTenant::use((int) $shop->id, (int) $branch->id, $host);

            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store');
            return $response;
        } finally {
            StorefrontTenant::reset();
        }
    }
}
