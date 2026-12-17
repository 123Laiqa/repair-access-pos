<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
use Illuminate\Http\Request;

/**
 * Public live demos of Theme Shop designs (brief 14 Dec 03:48). Sample data only: no shop records are read and
 * nothing can be ordered, booked, paid for or sent. On staging the demo host is "<slug>.<demo_domain>" when set.
 */
final class RaThemeDemoController extends Controller
{
    public const API = '/theme-demo/api';

    private function on(): void
    {
        abort_unless(RaThemeShop::enabled(), 404);
    }

    public function show(Request $r, string $slug, string $version)
    {
        $this->on();
        $t = RaStorefrontThemes::find($slug, $version);
        $listed = RaThemeShop::catalogue()[$slug] ?? null;
        abort_unless($t && $listed && RaStorefrontThemes::template($t) !== null, 404);
        $nonce = base64_encode(random_bytes(24));
        $api = self::API;
        $html = RaDedicatedStorefrontController::fill((string) RaStorefrontThemes::template($t), RaThemeShop::sampleFields(), $nonce, '');
        $html = strtr($html, [
            "'/shop-catalogue.php'" => "'$api/shop-catalogue.php'",
            "'/shop-request.php'" => "'$api/blocked'",
            "'/shop-postcode.php?postcode='" => "'$api/blocked?postcode='",
            "'/storefront/account/repair-quotations'" => "'$api/blocked'",
            'src="/retail-account.js' => 'src="'.$api.'/retail-account.js',
        ]);
        $banner = '<div role="note" style="position:fixed;z-index:9999;left:0;right:0;bottom:0;background:#e8f1ff;color:#123a6b;font:13px/1.4 system-ui,sans-serif;text-align:center;padding:6px 10px;border-top:1px solid #c5d9f5">'
            .'Live demo of “'.e($t['name']).'” with sample products and prices. Nothing here can be ordered, booked or paid for.</div>';
        $html = preg_replace('~<body([^>]*)>~', '<body$1>'.$banner, $html, 1);
        $html = preg_replace('~<head([^><meta charset="utf-8">]*)>~', '<head$1><meta name="robots" content="noindex,nofollow">', $html, 1);
        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store')->header('X-Content-Type-Options', 'nosniff')->header('Referrer-Policy', 'same-origin')
            ->header('Content-Security-Policy', "script-src 'nonce-{$nonce}'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; object-src 'none'");
    }

    public function catalogue()
    {
        $this->on();
        return response()->json(['items' => RaThemeShop::sampleItems(), 'homeSections' => [], 'shop' => RaThemeShop::sampleFields()['profile']])
            ->header('Cache-Control', 'no-store');
    }

    public function blocked()
    {
        $this->on();
        return response()->json(['error' => 'This is a demo with sample data. Orders, bookings and requests are switched off.', 'preview' => true], 403);
    }

    public function accountScript()
    {
        $this->on();
        return response('/* Customer accounts are not available in demos. */', 200, ['Content-Type' => 'application/javascript; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }
}
