<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontThemes;
use App\Services\RaWebsiteSettings;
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
        abort_unless($t && (!$ready || RaStorefrontThemes::template($t) !== null), 404, 'That theme is not available yet.');
        return $t;
    }

    public function index(Request $r)
    {
        $u = $this->owner($r);
        $tab = $r->query('tab') === 'trade' ? 'trade' : 'retail';
        $all = RaStorefrontThemes::gallery();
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
            $fields = app(RaDedicatedStorefrontController::class)->homeFields($shop);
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
            'src="/retail-account.js' => 'src="'.$api.'/retail-account.js',
        ]);
        $banner = '<div role="note" style="position:fixed;z-index:9999;left:0;right:0;bottom:0;background:#fff4df;color:#7a5508;font:13px/1.4 system-ui,sans-serif;text-align:center;padding:6px 10px;border-top:1px solid #f1dcae">'
            .'Private preview of “'.e($t['name']).'” with your shop’s details. Orders and requests are switched off here.</div>';
        $html = preg_replace('~<body([^>]*)>~', '<body$1>'.$banner, $html, 1);
        $html = preg_replace('~<head([^>]*)>~', '<head$1><meta name="robots" content="noindex,nofollow">', $html, 1);
        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff')->header('Referrer-Policy', 'same-origin')
            ->header('Content-Security-Policy', "script-src 'nonce-{$nonce}'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'; object-src 'none'");
    }

    public function previewCatalogue(Request $r)
    {
        $shop = (int) $this->owner($r)->ra_shop_id;
        $this->bindTenant($r, $shop);
        try {
            $items = StorefrontCatalogue::items(true);
            return response()->json(['items' => $items, 'homeSections' => StorefrontHomeSections::publicSections($shop, $items),
                'shop' => app(RaDedicatedStorefrontController::class)->profileFor($shop)])->header('Cache-Control', 'private, no-store');
        } finally {
            StorefrontTenant::reset();
        }
    }

    public function previewPostcode(Request $r)
    {
        $this->owner($r);
        $pc = (string) $r->query('postcode', '');
        if (!preg_match('/^[A-Za-z0-9 ]{2,10}$/', $pc)) return response()->json(['error' => 'Enter a valid UK postcode.'], 422);
        return RaWebsitePublicApiController::postcodeResponse(app(\App\Services\RaPostcodeLookup::class), $pc);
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
        DB::table('ra_shop_themes')->updateOrInsert(['ra_shop_id' => $u->ra_shop_id], ['draft_theme' => $t['slug'], 'draft_version' => $t['version'],
            'updated_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
        $this->audit($u, 'themes.chosen', ['theme' => $t['slug'], 'version' => $t['version']]);
        return redirect()->route('ra.website.themes', ['tab' => $t['category']])->with('message', '“'.$t['name'].'” chosen. Your website has not changed.');
    }

    public function publish(Request $r)
    {
        $u = $this->owner($r);
        abort_unless(RaStorefrontThemes::publishEnabled(), 404);
        $c = RaStorefrontThemes::choice((int) $u->ra_shop_id);
        abort_unless($c && $c->draft_theme, 409, 'Choose a theme first.');
        $t = $this->theme((string) $c->draft_theme, (string) $c->draft_version);
        DB::table('ra_shop_themes')->where('id', $c->id)->update(['published_theme' => $t['slug'], 'published_version' => $t['version'],
            'published_at' => now(), 'published_by' => $u->id, 'updated_at' => now()]);
        $this->audit($u, 'themes.published', ['theme' => $t['slug'], 'version' => $t['version'], 'previous' => $c->published_theme ? $c->published_theme.'@'.$c->published_version : null]);
        return redirect()->route('ra.website.themes', ['tab' => $t['category']])->with('message', '“'.$t['name'].'” is now live on your connected website.');
    }

    public function unpublish(Request $r)
    {
        $u = $this->owner($r);
        abort_unless(RaStorefrontThemes::publishEnabled(), 404);
        DB::table('ra_shop_themes')->where('ra_shop_id', $u->ra_shop_id)->update(['published_theme' => null, 'published_version' => null,
            'published_at' => null, 'published_by' => null, 'updated_at' => now()]);
        $this->audit($u, 'themes.unpublished', []);
        return redirect()->route('ra.website.themes')->with('message', 'Your website is back on the standard design.');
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
