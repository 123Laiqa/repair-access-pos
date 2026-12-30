<?php

namespace App\Http\Middleware;

use App\Services\ShopRepairQuotations;
use App\Support\RaDedicatedStorefront;
use App\Support\RaPublicBranches;
use App\Support\RaStaffPortalOrigin;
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
    // Existing intended quotation links on these exact two audited, separately signed storefronts.
    // Do not use this scope for any other account route, alias, or legacy unsigned origin.
    public const QUOTE_BRANCH = 'ra_signed_testweb_quote_branch';

    private const SIGNED_QUOTES = [
        'testweb.ifixrepairs.co.uk' => [21, 25, null],
        'testweb.mobileboothsheffield.co.uk' => [27, 31, 31],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $host = StorefrontTenant::normalise($request->getHost());
            if ($request->is('storefront/account/repair-quotations') && isset(self::SIGNED_QUOTES[$host])) {
                $this->signedQuote($request, $host);
                $response = $next($request);
                $response->headers->set('Cache-Control', 'private, no-store');
                return $response;
            }

            StorefrontTenant::reset();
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

    private function signedQuote(Request $request, string $host): void
    {
        [$shop, $branch, $default] = self::SIGNED_QUOTES[$host];
        $site = RaStaffPortalOrigin::site();
        $matches = static fn ($value) => ($value === null ? null : (int) $value) === $default;
        // Preserve only the already-verified outer signed binding; never resolve a fallback tenant.
        abort_unless($site && $request->isSecure() && $request->getHost() === $host
            && RaStaffPortalOrigin::publicHost() === $host && $site->host === $host
            && (int) $site->ra_shop_id === $shop && $matches($site->default_branch_id)
            && $request->attributes->get(RaDedicatedStorefront::ORIGIN) === true
            && $request->attributes->get(RaDedicatedStorefront::CUSTOMER) === true
            && StorefrontTenant::bound() && StorefrontTenant::domain() === $host
            && StorefrontTenant::shop() === $shop && StorefrontTenant::branch() === $branch, 404);

        abort_unless(Schema::hasTable('ra_frontend_sites') && Schema::hasTable('ra_storefront_domains'), 404);
        $rows = DB::table('ra_frontend_sites')->where('host', $host)->get([
            'id', 'ra_shop_id', 'default_branch_id', 'status', 'storefront_enabled', 'preview_only',
        ]);
        $row = $rows->first();
        abort_unless($rows->count() === 1 && (int) $row->id === (int) $site->id
            && (int) $row->ra_shop_id === $shop && $matches($row->default_branch_id)
            && $row->status === 'active' && $row->storefront_enabled && (string) $row->preview_only === '0'
            && !DB::table('ra_storefront_domains')->where('domain', $host)->exists()
            && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists()
            && RaPublicBranches::only(DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $shop)
                ->where('is_active', true)->whereNull('deleted_at'))->exists(), 404);
        // The existing quotation feature must be enabled with an actually published offer.
        abort_unless(Schema::hasTable(ShopRepairQuotations::OFFERS)
            && Schema::hasTable(ShopRepairQuotations::HIDDEN)
            && Schema::hasTable(ShopRepairQuotations::REQUESTS)
            && ShopRepairQuotations::repairWebsiteEnabled($shop)
            && ShopRepairQuotations::publicOffers($shop)->exists(), 404);
        $request->attributes->set(self::QUOTE_BRANCH, $branch);
    }
}
