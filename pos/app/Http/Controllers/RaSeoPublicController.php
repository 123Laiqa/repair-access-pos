<?php

namespace App\Http\Controllers;

use App\Services\RaSeo;
use App\Services\RaWebsiteSettings;
use App\Services\StorefrontCatalogue;
use App\Support\RaDedicatedStorefront;
use App\Support\RaStaffPortalOrigin;
use Illuminate\Http\Request;

/** SEO A1: crawlable pages, sitemap and robots for a shop's own website address. */
final class RaSeoPublicController extends Controller
{
    private function context(Request $request): array
    {
        abort_unless($request->attributes->get(RaDedicatedStorefront::CUSTOMER) === true, 404);
        $shop = RaDedicatedStorefront::shopId($request);
        $host = RaStaffPortalOrigin::publicHost();
        $site = app(RaWebsiteSettings::class)->publicSite($shop, $host);
        return [$shop, $site, 'https://'.$host];
    }

    private function pages(int $shop, array $site): array
    {
        try {
            $items = StorefrontCatalogue::items(true);
        } catch (\RuntimeException) {
            abort(404);
        }
        // Accessories theme trade-only mode: no product prices (and so no product pages) for crawlers or visitors.
        [$items] = \App\Services\RaAccessoriesTheme::gate(request(), $shop, $items);
        return RaSeo::pages($shop, $site, $items);
    }

    public function robots(Request $request)
    {
        [$shop, , $base] = $this->context($request);
        return response(RaSeo::robots($base, RaSeo::enabled($shop), RaDedicatedStorefront::testAddress()), 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /** The file that shows search engines this website agrees to be told about (IndexNow). */
    public function newsKey(Request $request, string $newsKey)
    {
        [$shop] = $this->context($request);
        abort_unless($key = \App\Services\RaWebsiteChecks::key($shop, $newsKey), 404);
        return response($key, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(Request $request)
    {
        [$shop, $site, $base] = $this->context($request);
        abort_unless(RaSeo::enabled($shop) && !RaDedicatedStorefront::testAddress(), 404);
        $pages = $this->pages($shop, $site);
        $index = [];
        foreach ($pages as $p) {
            if ($p['type'] === 'repair') { $index['repairs'] = true; $index['repairs/'.$p['brand_slug']] = true; }
            if ($p['type'] === 'branch') $index['branches'] = true;
        }
        return response(RaSeo::sitemap($base, array_fill_keys(array_keys($index), true) + $pages), 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function show(Request $request)
    {
        return $this->page($request, $request->path());
    }

    private function page(Request $request, string $path)
    {
        [$shop, $site, $base] = $this->context($request);
        abort_unless(RaSeo::enabled($shop), 404);
        $settings = RaSeo::settings($shop);
        $pages = $this->pages($shop, $site);
        $path = trim($path, '/');
        $area = RaSeo::area($shop, $site);
        $booking = $settings->booking_path ?: '/';
        if (isset($pages[$path])) {
            $page = $pages[$path];
            $related = $page['type'] === 'repair'
                ? array_values(array_filter($pages, fn ($p) => $p['type'] === 'repair' && $p['brand_slug'] === $page['brand_slug'] && $p['path'] !== $path))
                : ($page['type'] === 'service'
                    ? array_values(array_filter($pages, fn ($p) => $p['type'] === 'service' && $p['model_path'] === $page['model_path'] && $p['path'] !== $path))
                    : []);
            if ($page['type'] === 'repair') {
                $page['service_pages'] = array_column(array_filter($pages, fn ($p) => $p['type'] === 'service' && $p['model_path'] === $path), 'path', 'service');
            }
            return $this->render($site, $base, $page, ['related' => array_slice($related, 0, 12), 'booking' => $booking]);
        }
        // Index pages: all repairs, one brand's repairs, all branches.
        $list = null;
        if ($path === 'repairs') {
            $list = array_filter($pages, fn ($p) => $p['type'] === 'repair');
            $page = ['type' => 'index', 'path' => $path, 'title' => 'Phone, Tablet & Laptop Repairs'.RaSeo::in($area).' | '.$site['name'],
                'description' => 'Repair prices at '.$site['name'].RaSeo::in($area).'. Choose your device to see every repair we offer and its price.', 'h1' => 'Repairs'.RaSeo::in($area)];
        } elseif (preg_match('~^repairs/([a-z0-9-]+)$~D', $path, $m)) {
            $list = array_filter($pages, fn ($p) => $p['type'] === 'repair' && $p['brand_slug'] === $m[1]);
            abort_if(!$list, 404);
            $brand = reset($list)['brand'];
            $page = ['type' => 'index', 'path' => $path, 'title' => $brand.' Repairs'.RaSeo::in($area).' | '.$site['name'],
                'description' => $brand.' repair prices at '.$site['name'].RaSeo::in($area).'. Choose your model to see every repair and price.', 'h1' => $brand.' repairs'.RaSeo::in($area)];
        } elseif ($path === 'branches') {
            $list = array_filter($pages, fn ($p) => $p['type'] === 'branch');
            abort_if(!$list, 404);
            $page = ['type' => 'index', 'path' => $path, 'title' => 'Our Shops | '.$site['name'],
                'description' => 'Addresses, opening hours and contact details for every '.$site['name'].' shop.', 'h1' => 'Our shops'];
        } else {
            abort(404);
        }
        return $this->render($site, $base, $page, ['list' => array_values($list), 'booking' => $booking]);
    }

    private function render(array $site, string $base, array $page, array $extra)
    {
        $jsonLd = $page['type'] === 'index' ? null : RaSeo::jsonLd($page, $site, $base);
        $response = response()->view('ra.seo.page', $extra + ['site' => $site, 'base' => $base, 'page' => $page, 'jsonLd' => $jsonLd]);
        return $response->header('Cache-Control', 'public, max-age=900');
    }
}
