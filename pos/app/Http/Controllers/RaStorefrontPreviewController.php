<?php

namespace App\Http\Controllers;

use App\Services\RaWebsiteSettings;
use App\Services\StorefrontCatalogue;
use App\Services\StorefrontHomeSections;
use App\Support\RaDedicatedStorefront;
use App\Support\RaStorefrontPreview;
use App\Support\StorefrontTenant;
use Illuminate\Http\Request;

/**
 * Staging preview of the PhoneLabs v4 storefront package against one shop's live POS settings.
 * Same catalogue and request handling as a shop's own address; 404 unless the preview flag is on.
 */
final class RaStorefrontPreviewController extends Controller
{
    private function bind(Request $r, string $token): int
    {
        abort_unless(RaStorefrontPreview::enabled(), 404);
        $shop = RaStorefrontPreview::shop($token);
        abort_unless($shop !== null, 404);
        $branch = app(RaWebsiteSettings::class)->mainBranchId($shop)
            ?? \App\Support\RaPublicBranches::only(\Illuminate\Support\Facades\DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at'))->orderBy('id')->value('id');
        abort_unless($branch, 404);
        StorefrontTenant::reset();
        StorefrontTenant::use($shop, $branch, $r->getHost());
        $r->attributes->set(RaDedicatedStorefront::CUSTOMER, true);
        return $shop;
    }

    private function dir(): string
    {
        return rtrim((string) config('ra_website_home.preview_package_path'), '/');
    }

    public function page(Request $r, string $token)
    {
        $this->bind($r, $token);
        $html = is_file($this->dir().'/index.html') ? file_get_contents($this->dir().'/index.html') : false;
        abort_if($html === false, 503, 'The storefront package is not installed on this server.');
        $base = '/storefront-preview/'.$token;
        $html = strtr($html, [
            "'/shop-catalogue.php'" => "'$base/shop-catalogue.php'",
            "'/shop-request.php'" => "'$base/shop-request.php'",
            'src="/retail-account.js' => 'src="'.$base.'/retail-account.js',
            '"assets/logo.png"' => '"'.$base.'/assets/logo.png"',
            "'assets/workshop.webp'" => "'$base/assets/workshop.webp'",
        ]);
        $banner = '<div role="note" style="position:fixed;z-index:9999;left:0;right:0;bottom:0;background:#fff4df;color:#7a5508;font:13px/1.4 system-ui,sans-serif;text-align:center;padding:6px 10px;border-top:1px solid #f1dcae">Staging preview of the storefront. Sample data only: no payments are taken.</div>';
        $html = preg_replace('~<body([^>]*)>~', '<body$1>'.$banner, $html, 1);
        $html = str_replace('<head>', '<head><meta name="robots" content="noindex,nofollow">', $html);
        StorefrontTenant::reset();
        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff')->header('Referrer-Policy', 'same-origin')
            ->header('Content-Security-Policy', "frame-ancestors 'none'; object-src 'none'; base-uri 'none'");
    }

    public function asset(Request $r, string $token, string $file)
    {
        $this->bind($r, $token);
        StorefrontTenant::reset();
        $path = $this->dir().'/assets/'.$file;
        abort_unless(in_array($file, ['logo.png', 'workshop.webp'], true) && is_file($path), 404);
        return response()->file($path, ['Cache-Control' => 'public, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function accountScript(Request $r, string $token)
    {
        $this->bind($r, $token);
        StorefrontTenant::reset();
        abort_unless(is_file($this->dir().'/retail-account.js'), 404);
        return response()->file($this->dir().'/retail-account.js', ['Content-Type' => 'application/javascript; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function catalogue(Request $r, string $token)
    {
        $shop = $this->bind($r, $token);
        try {
            if ($r->query('times') === '1') return RaDedicatedStorefrontController::visitTimes($r, $shop);
            $items = StorefrontCatalogue::items(true);
            $profile = app(RaDedicatedStorefrontController::class)->profileFor($shop);
            // Hosts may drop the trailing slash, so package-relative slide images are made absolute to the preview folder.
            $home = (array) ($profile['websiteHome'] ?? []);
            foreach ($home as $channel => $content) {
                foreach ($content['slides'] ?? [] as $i => $slide) {
                    if (str_starts_with((string) ($slide['image'] ?? ''), 'assets/')) $home[$channel]['slides'][$i]['image'] = '/storefront-preview/'.$token.'/'.$slide['image'];
                }
            }
            if (isset($profile['websiteHome'])) $profile['websiteHome'] = (object) $home;
            return response()->json(['items' => $items, 'quotes' => StorefrontCatalogue::$quotes, 'pictures' => (object) StorefrontCatalogue::$pictures, 'ordered' => StorefrontCatalogue::$ordered, 'accessories' => StorefrontCatalogue::$accessories, 'homeSections' => StorefrontHomeSections::publicSections($shop, $items),
                'shop' => $profile])->header('Cache-Control', 'private, no-store');
        } finally {
            StorefrontTenant::reset();
        }
    }

    public function submit(Request $r, string $token)
    {
        $this->bind($r, $token);
        try {
            abort_unless($r->headers->get('Origin') === $r->getSchemeAndHttpHost() && $r->isJson(), 403);
            return app(RaDedicatedStorefrontController::class)->process($r);
        } finally {
            StorefrontTenant::reset();
        }
    }
}
