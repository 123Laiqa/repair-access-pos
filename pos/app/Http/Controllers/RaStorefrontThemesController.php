<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
use App\Services\RaThemeStore;
use App\Services\RaThemeGoLive;
use App\Services\RaWebsiteLive;
use App\Services\RaWebsiteSettings;
use App\Services\RaWebsiteSetup;
use App\Services\StorefrontCatalogue;
use App\Services\StorefrontHomeSections;
use App\Support\StorefrontTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS Admin → Website Management → Themes. The owner browses Retail and Trade themes, previews one privately with the
 * shop's own data (orders and requests are refused in preview), chooses it, and publishes it to the shop's own
 * connected site as a separate step that stays off until the gallery is released.
 */
final class RaStorefrontThemesController extends Controller
{
    public const PREVIEW_API = '/pos/website/themes/preview-api';

    private function owner(Request $r): object
    {
        abort_unless(RaStorefrontThemes::enabled(), 404);
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id && !$u->ra_support_grant_id
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function theme(string $slug, string $version, bool $ready = true): array
    {
        $t = RaStorefrontThemes::find($slug, $version);
        abort_unless($t && RaStorefrontThemes::allowed($t, (int) request()->user()?->ra_shop_id) && (!$ready || RaStorefrontThemes::template($t) !== null), 404, 'That theme is not available yet.');
        return $t;
    }

    /** Everything the Theme Shop screen needs. Website Management shows the same screen until a theme is chosen. */
    public static function shopData(Request $r, int $shop): array
    {
        $filter = array_key_exists((string) $r->query('filter'), RaThemeShop::FILTERS) ? (string) $r->query('filter') : null;
        return ['cards' => array_values(RaThemeShop::catalogue(true, $shop)), 'filter' => $filter, 'filters' => RaThemeShop::FILTERS,
            'branding' => RaThemeShop::branding($shop), 'fonts' => \App\Services\RaAppearance::FONTS, 'claim' => RaThemeShop::claimOf($shop), 'shop' => $shop,
            'choice' => RaStorefrontThemes::choice($shop), 'publishEnabled' => RaStorefrontThemes::publishEnabled(),
            'store' => RaThemeStore::enabled(), 'prices' => RaThemeStore::enabled() ? RaThemeStore::prices() : [],
            'licence' => RaThemeStore::enabled() ? RaThemeStore::licence($shop) : null,
            'site' => RaThemeStore::enabled() ? DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->first() : null,
            'golive' => RaThemeGoLive::enabled() || RaWebsiteLive::enabled(), 'self' => RaWebsiteLive::enabled(), 'pick' => RaWebsiteSetup::choosing($shop), 'hasWebsite' => RaWebsiteSetup::hasWebsite($shop)];
    }

    public function index(Request $r)
    {
        $u = $this->owner($r);
        if (RaThemeShop::enabled()) {
            return view('ra.website.theme-shop', self::shopData($r, (int) $u->ra_shop_id));
        }
        $tab = $r->query('tab') === 'trade' ? 'trade' : 'retail';
        $all = array_values(array_filter(RaStorefrontThemes::gallery(), fn ($t) => RaStorefrontThemes::allowed($t, (int) $u->ra_shop_id)));
        return view('ra.website.themes', [
            'tab' => $tab, 'themes' => array_values(array_filter($all, fn ($t) => $t['category'] === $tab)),
            'counts' => array_count_values(array_column($all, 'category')), 'choice' => RaStorefrontThemes::choice((int) $u->ra_shop_id),
            'publishEnabled' => RaStorefrontThemes::publishEnabled(), 'categories' => RaStorefrontThemes::CATEGORIES,
        ]);
    }

    public function preview(Request $r, string $slug, string $version)
    {
        $u = $this->owner($r);
        $t = $this->theme($slug, $version);
        $shop = (int) $u->ra_shop_id;
        $this->bindTenant($r, $shop);
        try {
            $fields = app(RaDedicatedStorefrontController::class)->homeFields($shop, (string) RaStorefrontThemes::template($t));
        } finally {
            StorefrontTenant::reset();
        }
        $nonce = base64_encode(random_bytes(24));
        $api = self::PREVIEW_API;
        $html = RaDedicatedStorefrontController::fill((string) RaStorefrontThemes::template($t), $fields, $nonce, $r->session()->token());
        $html = strtr($html, [
            "'/shop-catalogue.php'" => "'$api/shop-catalogue.php'",
            "'/shop-request.php'" => "'$api/shop-request.php'",
            "'/shop-postcode.php?postcode='" => "'$api/shop-postcode.php?postcode='",
            "'/storefront/account/repair-quotations'" => "'$api/repair-quotations'",
            "'/storefront/account/'+" => "'".RaThemeDemoController::API."/account/'+",
            'src="/retail-account.js' => 'src="'.$api.'/retail-account.js',
        ]);
        $banner = '<div role="note" style="position:fixed;z-index:9999;left:0;right:0;bottom:0;background:#fff4df;color:#7a5508;font:13px/1.4 system-ui,sans-serif;text-align:center;padding:6px 10px;border-top:1px solid #f1dcae">'
            .'Private preview of “'.e($t['name']).'” with your shop’s details. Orders and requests are switched off here.</div>';
        $html = preg_replace('~<body([^>]*)>~', '<body$1>'.$banner, $html, 1);
        $html = preg_replace('~<head([^>]*)>~', '<head$1><meta name="robots" content="noindex,nofollow">', $html, 1);
        // Theme Shop: the shop's one branding draft is applied to every theme it previews.
        if (RaThemeShop::enabled()) $html = self::withBranding($html, RaThemeShop::css($t, RaThemeShop::branding($shop)));
        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff')->header('Referrer-Policy', 'same-origin')
            ->header('Content-Security-Policy', "script-src 'nonce-{$nonce}'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'; object-src 'none'");
    }

    public function previewCatalogue(Request $r)
    {
        $shop = (int) $this->owner($r)->ra_shop_id;
        $this->bindTenant($r, $shop);
        try {
            if ($r->query('times') === '1') return RaDedicatedStorefrontController::visitTimes($r, $shop);
            $items = StorefrontCatalogue::items(true);
            return response()->json(['items' => $items, 'quotes' => StorefrontCatalogue::$quotes, 'pictures' => (object) StorefrontCatalogue::$pictures, 'ordered' => StorefrontCatalogue::$ordered, 'accessories' => StorefrontCatalogue::$accessories, 'homeSections' => StorefrontHomeSections::publicSections($shop, $items),
                'shop' => app(RaDedicatedStorefrontController::class)->profileFor($shop)])->header('Cache-Control', 'private, no-store');
        } finally {
            StorefrontTenant::reset();
        }
    }

    public function previewPostcode(Request $r)
    {
        $shop = (int) $this->owner($r)->ra_shop_id;
        $prefix = \App\Services\RaLocalPostcodeLookup::enabledFor($shop) && $r->has('prefix');
        $pc = (string) $r->query($prefix ? 'prefix' : 'postcode', '');
        if (!preg_match('/^[A-Za-z0-9 ]{2,10}$/', $pc)) return response()->json(['error' => 'Enter a valid UK postcode.'], 422);
        return RaWebsitePublicApiController::postcodeResponse(app(\App\Services\RaPostcodeLookup::class), $pc, $shop, $prefix);
    }

    /** Previews never create orders, bookings, holds or emails. */
    public function previewBlocked(Request $r)
    {
        $this->owner($r);
        return response()->json(['error' => 'This is a private preview. Orders and requests are switched off here.', 'preview' => true], 403);
    }

    public function previewAccountScript(Request $r)
    {
        $this->owner($r);
        return response('/* Customer accounts are not available in theme previews. */', 200, ['Content-Type' => 'application/javascript; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function choose(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['theme' => ['required', 'string', 'max:60'], 'version' => ['required', 'string', 'max:20']]);
        $t = $this->theme($d['theme'], $d['version']);
        $this->notOthers((int) $u->ra_shop_id, $t['slug']);
        $pick = RaWebsiteSetup::choosing((int) $u->ra_shop_id);
        if ($pick && RaThemeStore::designPrice($t) === null) throw \Illuminate\Validation\ValidationException::withMessages(['theme' => 'This theme has no price yet. Please choose another one.']);
        DB::table('ra_shop_themes')->updateOrInsert(['ra_shop_id' => $u->ra_shop_id], ['draft_theme' => $t['slug'], 'draft_version' => $t['version'],
            'updated_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
        $this->audit($u, 'themes.chosen', ['theme' => $t['slug'], 'version' => $t['version']]);
        if ($pick) DB::table('ra_website_setup_steps')->where('ra_shop_id', $u->ra_shop_id)->where('step', 'design')->delete(); // the choice itself finishes the step now
        if ($pick && RaWebsiteLive::enabled()) return redirect()->route('ra.website.themes.golive')->with('message', '“'.$t['name'].'” is your theme. Check your preview, then go live. Your main website has not changed yet.');
        if ($pick) return redirect()->route('ra.website.hub')->with('message', '“'.$t['name'].'” is your theme. Now follow the steps below. Your website has not changed yet.');
        return redirect()->route('ra.website.themes', ['tab' => $t['category']])->with('message', '“'.$t['name'].'” chosen. Your website has not changed.');
    }

    public function publish(Request $r)
    {
        $u = $this->owner($r);
        abort_unless(RaStorefrontThemes::publishEnabled(), 404);
        if (RaWebsiteLive::enabled()) return redirect()->route('ra.website.themes.golive');
        $c = RaStorefrontThemes::choice((int) $u->ra_shop_id);
        abort_unless($c && $c->draft_theme, 409, 'Choose a theme first.');
        abort_if(RaWebsiteSetup::choosing((int) $u->ra_shop_id), 409, 'Go live from the last step in Website Management.');
        $t = $this->theme((string) $c->draft_theme, (string) $c->draft_version);
        $this->notOthers((int) $u->ra_shop_id, $t['slug']);
        DB::table('ra_shop_themes')->where('id', $c->id)->update(['published_theme' => $t['slug'], 'published_version' => $t['version'],
            'published_at' => now(), 'published_by' => $u->id, 'updated_at' => now()]);
        $this->audit($u, 'themes.published', ['theme' => $t['slug'], 'version' => $t['version'], 'previous' => $c->published_theme ? $c->published_theme.'@'.$c->published_version : null]);
        return redirect()->route('ra.website.themes', ['tab' => $t['category']])->with('message', '“'.$t['name'].'” is now live on your connected website.');
    }

    public function unpublish(Request $r)
    {
        $u = $this->owner($r);
        abort_unless(RaStorefrontThemes::publishEnabled(), 404);
        if (RaWebsiteLive::enabled()) return redirect()->route('ra.website.themes.golive');
        DB::table('ra_shop_themes')->where('ra_shop_id', $u->ra_shop_id)->update(['published_theme' => null, 'published_version' => null,
            'published_at' => null, 'published_by' => null, 'updated_at' => now()]);
        $this->audit($u, 'themes.unpublished', []);
        return redirect()->route('ra.website.themes')->with('message', 'Your website is back on the standard design.');
    }

    /** A design another shop owns cannot be chosen or published here. */
    private function notOthers(int $shop, string $slug): void
    {
        if (!RaThemeShop::enabled()) return;
        $owner = RaThemeShop::ownerOf($slug);
        if ($owner && (int) $owner !== $shop) throw \Illuminate\Validation\ValidationException::withMessages(['theme' => 'This design belongs to another shop.']);
    }

    public static function withBranding(string $html, string $style): string
    {
        if ($style === '') return $html;
        return str_contains($html, '</head>') ? preg_replace('~</head>~', $style.'</head>', $html, 1) : $style.$html;
    }

    // ---------- Theme Shop (brief 14 Dec 03:48) ----------

    private function shopTheme(): void
    {
        abort_unless(RaThemeShop::enabled(), 404);
    }

    public function branding(Request $r)
    {
        $u = $this->owner($r);
        $this->shopTheme();
        $d = $r->validate(['logo_source' => 'required|in:website,upload,none', 'colour_mode' => 'required|in:theme,logo,manual',
            'primary' => 'nullable|string|max:7', 'font' => 'required|string|max:20', 'logo' => 'nullable|file|max:1024']);
        $b = app(RaThemeShop::class)->saveBranding((int) $u->ra_shop_id, $u->id, $d, $r->file('logo'));
        if (RaWebsiteLive::enabled()) DB::table('ra_theme_sites')->where('ra_shop_id', $u->ra_shop_id)->update(['branding' => json_encode(RaThemeShop::branding((int) $u->ra_shop_id)), 'updated_at' => now()]);
        $this->audit($u, 'themes.branding_saved', ['logo' => $b['logo_source'], 'colours' => $b['colour_mode'], 'font' => $b['font']]);
        return back()->with('message', 'Branding saved. Every theme preview now uses it. Your website has not changed.'
            .($b['adjusted'] ? ' Your colour was darkened slightly so button text stays readable.' : ''));
    }

    /** Full-page thumbnail: the theme's own image, or a simple generated card while none is packaged. */
    public function thumbnail(Request $r, string $slug, string $version)
    {
        $this->owner($r);
        $this->shopTheme();
        $t = RaStorefrontThemes::find($slug, $version);
        abort_unless($t && RaStorefrontThemes::allowed($t, (int) $r->user()->ra_shop_id), 404);
        $img = $r->query('view') === 'mobile' ? $t['thumbnail_mobile'] : $t['thumbnail'];
        if ($img && is_file($t['dir'].'/'.$img)) {
            return response()->file($t['dir'].'/'.$img, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
        }
        $name = e($t['name']);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="1200" viewBox="0 0 600 1200"><rect width="600" height="1200" fill="#f4f8fd"/>'
            .'<rect width="600" height="90" fill="#122c49"/><rect x="30" y="140" width="540" height="300" rx="18" fill="#dbe8f7"/>'
            .'<text x="300" y="300" font-family="Arial,sans-serif" font-size="34" text-anchor="middle" fill="#122c49">'.$name.'</text>'
            .'<rect x="30" y="480" width="255" height="200" rx="14" fill="#e6eef8"/><rect x="315" y="480" width="255" height="200" rx="14" fill="#e6eef8"/>'
            .'<rect x="30" y="710" width="540" height="160" rx="14" fill="#e6eef8"/><rect x="30" y="900" width="255" height="200" rx="14" fill="#e6eef8"/>'
            .'<rect x="315" y="900" width="255" height="200" rx="14" fill="#e6eef8"/><text x="300" y="1160" font-family="Arial,sans-serif" font-size="20" text-anchor="middle" fill="#6b7d90">Preview image coming soon</text></svg>';
        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'"]);
    }

    public function useForm(Request $r, string $slug, string $version)
    {
        $u = $this->owner($r);
        $this->shopTheme();
        $t = $this->theme($slug, $version);
        $shop = (int) $u->ra_shop_id;
        return view('ra.website.theme-use', ['t' => $t, 'shopName' => DB::table('ra_shops')->where('id', $shop)->value('name'),
            'host' => DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->value('subdomain') ?? RaThemeShop::siteHost($shop),
            'branding' => RaThemeShop::branding($shop), 'fonts' => \App\Services\RaAppearance::FONTS, 'claim' => RaThemeShop::claimOf($shop),
            'owner' => RaThemeShop::ownerOf($slug), 'shop' => $shop, 'store' => RaThemeStore::enabled(),
            'quote' => RaThemeStore::enabled() ? RaThemeStore::quote($shop, $t) : null,
            'live' => ($c = RaStorefrontThemes::choice($shop)) && $c->published_theme ? $c->published_theme.'@'.$c->published_version : null]);
    }

    public function useTheme(Request $r, string $slug, string $version)
    {
        $u = $this->owner($r);
        $this->shopTheme();
        $r->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm.']);
        $t = $this->theme($slug, $version);
        if (RaThemeStore::enabled()) {
            $owner = RaThemeShop::ownerOf($slug);
            if ($owner && $owner !== (int) $u->ra_shop_id) throw \Illuminate\Validation\ValidationException::withMessages(['theme' => 'Sorry, this design has been sold to another shop.']);
            // The total the owner saw must still be the total now (a price change in between asks again).
            $quote = RaThemeStore::quote((int) $u->ra_shop_id, $t);
            if ($r->filled('total') && (int) $r->input('total') !== $quote['total']) {
                return redirect()->route('ra.website.themes.use', [$slug, $version])->withErrors(['theme' => 'The price has changed. Check the new total and confirm again.']);
            }
            $out = RaThemeStore::checkout((int) $u->ra_shop_id, $u->id, $t);
            if ($out['url']) return redirect()->away($out['url']);
            if (RaWebsiteLive::enabled()) return redirect()->route('ra.website.themes.golive')->with('message', '“'.$t['name'].'” is your theme. Check your preview, then go live.');
            if ($quote['kind'] === 'same') return redirect()->route('ra.website.themes')->with('message', '“'.$t['name'].'” is back on your theme site. No charge: it is one of your designs.');
            $site = DB::table('ra_theme_sites')->where('ra_shop_id', $u->ra_shop_id)->first();
            return redirect()->route('ra.website.themes')->with('message', '“'.$t['name'].'” is installed on your theme site '.($site->subdomain ?? '')
                .'. Your main website has not changed.');
        }
        $out = app(RaThemeShop::class)->useTheme((int) $u->ra_shop_id, $u->id, $t);
        return redirect()->route('ra.website.themes')->with('message', '“'.$t['name'].'” is now your design. Your site '.$out['site']->subdomain
            .' is set up on staging only (no live address). Your current website has not changed: publish when you are ready.');
    }

    // ---------- Theme Store: staging test payments ----------

    private function order(Request $r, string $ref): array
    {
        $u = $this->owner($r);
        abort_unless(RaThemeStore::enabled() && config('ra_storefront_themes.gateway') === 'simulated', 404);
        $o = DB::table('ra_theme_orders')->where('provider_ref', $ref)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($o, 404);
        return [$u, $o];
    }

    /** Test payment page (staging only): no card details, no money. Stands in for the provider's checkout. */
    public function testPay(Request $r, string $ref)
    {
        [, $o] = $this->order($r, $ref);
        $t = RaStorefrontThemes::find($o->theme_slug, $o->version);
        return view('ra.website.theme-test-pay', ['o' => $o, 't' => $t]);
    }

    public function testPayResult(Request $r, string $ref)
    {
        [, $o] = $this->order($r, $ref);
        $type = $r->validate(['result' => 'required|in:paid,failed'])['result'];
        // Same event id for the same button: pressing it twice is one event.
        $outcome = RaThemeStore::paymentEvent('sim_evt_'.$ref.'_'.$type, $ref, $type);
        $msg = match ($outcome) {
            'fulfilled', 'already_paid' => 'Test payment received. Your design is installed on your theme site. Your main website has not changed.',
            'released', 'already_failed', 'already_expired' => 'Test payment failed. Nothing was charged and the design is back in the gallery.',
            'needs_refund', 'already_needs_refund' => 'The design was taken by another shop before payment finished. Support will refund you; nothing was installed.',
            'duplicate' => 'That payment result was already received.',
            default => 'Payment result recorded.',
        };
        return redirect()->route('ra.website.themes')->with('message', $msg);
    }

    /** Back from the payment provider (Stripe success or cancel page). Never trusts the URL: it asks the provider. */
    public function checkoutReturn(Request $r)
    {
        $u = $this->owner($r);
        abort_unless(RaThemeStore::enabled(), 404);
        $shop = (int) $u->ra_shop_id;
        $orderId = (int) $r->query('order');
        $o = DB::table('ra_theme_orders')->where('id', $orderId)->where('ra_shop_id', $shop)->first();
        abort_unless($o, 404);
        if ($r->boolean('cancelled')) {
            RaThemeStore::cancel($orderId);
            return redirect()->route('ra.website.themes')->with('message', 'Payment cancelled. Nothing was charged and the design is back in the gallery.');
        }
        $status = RaThemeStore::confirmReturn($shop, $orderId, $r->query('ref') ? (string) $r->query('ref') : null);
        $msg = match ($status) {
            'paid' => 'Payment received. Your design is installed on your theme site. Your main website has not changed.',
            'failed', 'expired' => 'The payment did not go through. Nothing was charged and the design is back in the gallery.',
            'needs_refund', 'refunded' => 'The design was taken by another shop before your payment finished. You will be refunded in full.',
            default => 'We are waiting for the payment confirmation. This page updates once it arrives; you will not be charged twice.',
        };
        return redirect()->route('ra.website.themes')->with('message', $msg);
    }

    public function cancelCheckout(Request $r, string $ref)
    {
        [, $o] = $this->order($r, $ref);
        RaThemeStore::cancel((int) $o->id);
        return redirect()->route('ra.website.themes')->with('message', 'Checkout cancelled. Nothing was charged.');
    }

    // ---------- Go live on my main domain ----------

    private function goLiveOwner(Request $r): object
    {
        $u = $this->owner($r);
        abort_unless(RaThemeGoLive::enabled() || RaWebsiteLive::enabled(), 404);
        return $u;
    }

    public function goLiveForm(Request $r)
    {
        $u = $this->goLiveOwner($r);
        $shop = (int) $u->ra_shop_id;
        if (RaWebsiteLive::enabled()) {
            $s = RaWebsiteLive::state($shop);
            return view('ra.website.go-live', ['oldSite' => !\App\Services\SiteCopy\SiteCopy::on($shop) || !\App\Services\SiteCopy\SiteCopy::host($shop) ? null : (\App\Services\SiteCopy\SiteCopy::asks($shop) ? 'ask' : 'answered'), 's' => $s, 'shows' => $s['theme'] && $s['preview'] ? RaWebsiteLive::previewShows($shop) : null, 'check' => $r->boolean('check') && !$s['connected'] ? RaWebsiteLive::check($shop) : null]);
        }
        $site = RaThemeGoLive::site($shop);
        $domains = RaThemeGoLive::domains($shop);
        $domain = in_array((string) $r->query('domain'), $domains, true) ? (string) $r->query('domain') : ($domains[0] ?? null);
        return view('ra.website.theme-golive', ['site' => $site, 'domains' => $domains, 'domain' => $domain,
            'token' => $site ? RaThemeGoLive::token($shop) : null, 'rollback' => RaThemeGoLive::rollbackTarget($shop),
            'checks' => $r->boolean('check') && $domain ? RaThemeGoLive::checks($shop, $domain) : null,
            'theme' => $site ? RaStorefrontThemes::find((string) $site->theme_slug, (string) $site->version) : null]);
    }

    public function goLive(Request $r)
    {
        $u = $this->goLiveOwner($r);
        if (RaWebsiteLive::enabled()) {
            $r->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm you have checked your preview.']);
            if (\App\Services\SiteCopy\SiteCopy::asks((int) $u->ra_shop_id)) return redirect()->route('ra.site-copy')->with('message', 'One question first: which prices do you want on your new website?');
            return redirect()->route('ra.website.themes.golive')->with('message', RaWebsiteLive::go((int) $u->ra_shop_id, (int) $u->id));
        }
        $d = $r->validate(['domain' => 'required|string|max:253', 'confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm the exact domain.']);
        RaThemeGoLive::goLive((int) $u->ra_shop_id, $u->id, $d['domain']);
        return redirect()->route('ra.website.themes.golive', ['domain' => $d['domain']])->with('message', $d['domain'].' now shows your new design. You can roll back here at any time.');
    }

    /** An older website still sits on the preview address: connect it, so the chosen theme shows there. */
    public function connectPreview(Request $r)
    {
        $u = $this->owner($r);
        abort_unless(RaWebsiteLive::enabled(), 404);
        return redirect()->route('ra.website.themes.golive')->with('message', RaWebsiteLive::connectPreview((int) $u->ra_shop_id, (int) $u->id));
    }

    public function goLiveRollback(Request $r)
    {
        $u = $this->goLiveOwner($r);
        if (RaWebsiteLive::enabled()) {
            $msg = $r->input('what') === 'old_website' ? RaWebsiteLive::restore((int) $u->ra_shop_id, (int) $u->id) : RaWebsiteLive::previousTheme((int) $u->ra_shop_id, (int) $u->id);
            return redirect()->route('ra.website.themes.golive')->with('message', $msg);
        }
        $back = RaThemeGoLive::rollback((int) $u->ra_shop_id, $u->id);
        return redirect()->route('ra.website.themes.golive')->with('message', 'Rolled back: your main domain shows '.$back.' again.');
    }

    /** Same tenant binding as the shop's own address: its main (or first public) branch. */
    private function bindTenant(Request $r, int $shop): void
    {
        $branch = app(RaWebsiteSettings::class)->mainBranchId($shop)
            ?? \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at'))->orderBy('id')->value('id');
        abort_unless($branch, 409, 'Add a branch in Website Management → Branches before previewing a theme.');
        StorefrontTenant::reset();
        StorefrontTenant::use($shop, (int) $branch, $r->getHost());
    }

    private function audit(object $u, string $action, array $details): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
