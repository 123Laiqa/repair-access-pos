<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class RaDedicatedStorefront
{
    // Operator-assigned public addresses: the original Phone Fix Zone site (config map, unsigned) and any
    // registered frontend site (ra_frontend_sites, signed). Other merchants keep using the shared POS.
    public const ORIGIN = 'ra_dedicated_pos_origin';
    public const CUSTOMER = 'ra_dedicated_storefront_customer';
    private const BINDING = 'ra_dedicated_binding';

    /** The public customer website (storefront pages) is switched on for this address. */
    public static function published(): bool
    {
        $site = RaStaffPortalOrigin::site();
        if ($site !== null) {
            return (bool) $site->storefront_enabled;
        }
        return array_key_exists(RaStaffPortalOrigin::PUBLIC_HOST, (array) config('ra_dedicated_storefront.merchants', []));
    }

    /**
     * Preview-only address: pages and the catalogue are public, but every customer write
     * (requests, account sign-up/sign-in, quotes, newsletter) is refused here at the server.
     * Only a reference + email status lookup still works. Pages are marked noindex.
     */
    public static function previewOnly(): bool
    {
        $site = RaStaffPortalOrigin::site();
        return $site !== null && (bool) ($site->preview_only ?? false);
    }

    /**
     * A testweb or theme preview address. It takes bookings and orders like the main website (owner, 26 Dec 2026: every shop's
     * testweb must work to the end), but stays out of search engines so it never competes with the shop's own website.
     */
    public static function testAddress(): bool
    {
        $site = RaStaffPortalOrigin::site();
        if ($site === null) return false;
        $sites = trim((string) config('ra_storefront_themes.sites_domain'), '.');
        return (bool) ($site->preview_only ?? false)
            || str_starts_with((string) $site->host, config('ra_hosting_setup.testweb_prefix', 'testweb').'.')
            || ($sites !== '' && str_ends_with((string) $site->host, '.'.$sites));
    }

    private static function previewAllows(Request $request): bool
    {
        if (in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) return true;
        // The trade website is tried out on the test address, sign-ups and orders included; its POS sends nothing to anyone.
        if (\App\Services\TradeSite\TradeSite::serves($request->path())) return true;
        if (ltrim($request->getPathInfo(), '/') !== 'shop-request.php') return false;
        $body = json_decode((string) $request->getContent(), true);
        return is_array($body) && ($body['action'] ?? null) === 'status';
    }

    /** This address belongs to one shop (staff sign-in limited to that shop). */
    public static function bound(): bool
    {
        return RaStaffPortalOrigin::site() !== null || self::published();
    }

    public static function brandedStaff(Request $request): bool
    {
        return $request->attributes->get(self::ORIGIN) === true && self::bound();
    }

    public static function staffMaySignIn(Request $request, object $user): bool
    {
        return !self::brandedStaff($request) || (int) $user->ra_shop_id === self::shopId($request);
    }

    private static function binding(Request $request): object
    {
        abort_unless($request->attributes->get(self::ORIGIN) === true
            && $request->getHost() === RaStaffPortalOrigin::publicHost(), 404);
        $cached = $request->attributes->get(self::BINDING);
        if (is_object($cached) && ($cached->host ?? null) === RaStaffPortalOrigin::publicHost()) {
            return $cached;
        }
        $site = RaStaffPortalOrigin::site();
        if ($site !== null) {
            $d = DB::table('ra_shops as s')
                ->leftJoin('ra_storefront_domains as d', function ($j) use ($site) {
                    $j->on('d.ra_shop_id', '=', 's.id')->where('d.domain', '=', $site->host);
                })
                ->where('s.id', $site->ra_shop_id)->where('s.status', 'approved')
                ->first(['s.id as ra_shop_id', 'd.display_name', 's.name as shop_name']);
            abort_unless($d, 404);
            $d->default_branch_id = $site->default_branch_id;
        } else {
            $merchants = (array) config('ra_dedicated_storefront.merchants', []);
            $expected = (int) ($merchants[RaStaffPortalOrigin::PUBLIC_HOST] ?? 0);
            abort_unless($expected > 0, 404);
            $d = DB::table('ra_storefront_domains as d')
                ->join('ra_shops as s', 's.id', '=', 'd.ra_shop_id')
                ->where('d.domain', RaStaffPortalOrigin::PUBLIC_HOST)->where('d.ra_shop_id', $expected)
                ->where('s.status', 'approved')->first(['d.ra_shop_id', 'd.default_branch_id', 'd.display_name', 's.name as shop_name']);
            abort_unless($d, 404);
        }
        $branches = DB::table('ra_branches')->where('ra_shop_id', $d->ra_shop_id)
            ->where('is_active', true)->whereNull('deleted_at');
        if ($d->default_branch_id !== null) {
            $branches->where('id', $d->default_branch_id);
        }
        $d->branch_id = $branches->orderBy('id')->value('id');
        // A shop POS address whose shop has no active branch yet (for example a shop created by Super Admin) is not ready.
        // Say so plainly instead of "not found"; Super Admin adds the first branch on POS addresses.
        abort_if(!$d->branch_id && $site !== null, 503, 'This POS is being set up. The shop needs its first branch before staff can sign in here.');
        abort_unless($d->branch_id, 404);
        $d->host = RaStaffPortalOrigin::publicHost();
        $request->attributes->set(self::BINDING, $d);
        return $d;
    }

    public static function shopId(Request $request): int
    {
        return (int) self::binding($request)->ra_shop_id;
    }

    public static function isCustomerPath(Request $request): bool
    {
        if ($request->is('/', 'index.html', 'storefront-pos.html', 'shop-catalogue.php', 'shop-postcode.php', 'shop-request.php', 'shop-paid.php', 'retail-account.js', 'storefront/account/*')) {
            return true;
        }
        if ($request->is('robots.txt', 'sitemap.xml', 'repairs', 'repairs/*', 'branches', 'branches/*', 'shop/*')) {
            return true;
        }
        if ($request->is('trade', 'trade/*') && !$request->is('trade/workshop/apply')) return true; // 404 unless this address has a trade website
        return preg_match('~^(?:(repair|buy|sell|accessories)(?:/index\.html)?|[a-f0-9]{32}\.txt)$~D', $request->path()) === 1;
    }

    /** Shut down with "pause new transactions": one line at the top of every page of the shop's website. */
    private static function pausedBanner(Response $response): void
    {
        $html = $response->getContent();
        if (!is_string($html) || !str_contains((string) $response->headers->get('Content-Type'), 'text/html') || !preg_match('~<body\b[^>]*>~i', $html, $m, PREG_OFFSET_CAPTURE)) return;
        $line = '<div role="status" style="background:#fff4e5;color:#3d2a00;padding:12px 16px;text-align:center;font:600 15px/1.4 system-ui,sans-serif;position:relative;z-index:9999">'.e(\App\Services\RaShutdown::PAUSED).'</div>';
        $response->setContent(substr_replace($html, $line, $m[0][1] + strlen($m[0][0]), 0));
    }

    public static function customer(Request $request, Closure $next): Response
    {
        $shop = self::binding($request);
        $request->attributes->set(self::CUSTOMER, true);
        $keys = ['session.cookie','session.domain','session.path','session.secure','session.http_only'];
        $prior = config()->getMany($keys);
        $session = app('session')->driver();
        $priorName = $session->getName();
        $cookie = '__Host-repair_access_storefront';
        config()->set(['session.cookie'=>$cookie, 'session.domain'=>null, 'session.path'=>'/',
            'session.secure'=>true, 'session.http_only'=>true]);
        $session->setName($cookie);
        StorefrontTenant::reset();
        StorefrontTenant::use((int) $shop->ra_shop_id, (int) $shop->branch_id, RaStaffPortalOrigin::publicHost());
        try {
            $preview = self::previewOnly();
            $response = $preview && !self::previewAllows($request)
                ? response()->json(['error' => 'This is a preview of the website. Requests can’t be sent from it yet.', 'preview' => true], 403)
                : $next($request);
            if ($request->isMethod('GET') && \App\Services\RaPrivacyLock::websitePaused((int) $shop->ra_shop_id)) self::pausedBanner($response);
            if (self::testAddress()) $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            // The customer app reads its own session token. Leave the staff browser's XSRF cookie alone.
            $response->headers->removeCookie('XSRF-TOKEN','/',null);
            // Our own scripts, styles and pictures carry a version in their address, so a browser may keep them.
            if (!$request->is('trade/assets/*') || $response->getStatusCode() !== 200) $response->headers->set('Cache-Control', 'private, no-store');
            return $response;
        } finally {
            StorefrontTenant::reset();
            $session->setName($priorName);
            config()->set($prior);
        }
    }
}
