<?php

namespace App\Http\Controllers;

use App\Services\RaThemeGallery;
use App\Services\RaThemeShop;
use App\Services\RaThemeStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → Theme catalogue. Publishing in the gallery: Super Admin and publishers; drafts and checks: drafters too.
 * Prices, licences, refunds and gallery roles: Super Admin only. Designs come from theme folders.
 */
final class RaThemeCatalogueController extends Controller
{
    /** @return array{0:object,1:string} user and gallery role */
    private function gallery(Request $r): array
    {
        abort_unless(RaThemeShop::enabled(), 404);
        $u = $r->user();
        $role = RaThemeGallery::roleOf($u);
        abort_unless($role !== null, 403);
        return [$u, $role];
    }

    private function admin(Request $r): object
    {
        [$u, $role] = $this->gallery($r);
        abort_unless($role === 'super_admin', 403);
        return $u;
    }

    public function index(Request $r)
    {
        [, $role] = $this->gallery($r);
        $admin = $role === 'super_admin';
        $store = $admin && RaThemeStore::enabled();
        return view('ra.website.theme-catalogue', ['themes' => array_values(RaThemeShop::catalogue(false)), 'filters' => RaThemeShop::FILTERS,
            'role' => $role, 'canPublish' => RaThemeGallery::canPublish($role), 'admin' => $admin,
            'store' => $store, 'prices' => RaThemeStore::enabled() ? RaThemeStore::prices() : [],
            'licences' => $store ? DB::table('ra_website_licences as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->orderByDesc('l.id')->limit(200)
                ->get(['l.*', 's.name as shop_name']) : collect(),
            'orders' => $store ? DB::table('ra_theme_orders as o')->join('ra_shops as s', 's.id', '=', 'o.ra_shop_id')->orderByDesc('o.id')->limit(50)
                ->get(['o.*', 's.name as shop_name']) : collect(),
            'shops' => $store ? DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name']) : collect(),
            'freeMode' => $store && \App\Services\RaFreeLicences::modeReady() ? \App\Services\RaFreeLicences::freeMode() : null,
            'galleryRoles' => $admin && Schema::hasTable('ra_theme_gallery_roles') ? DB::table('ra_theme_gallery_roles as g')->join('users as u', 'u.id', '=', 'g.user_id')
                ->get(['g.*', 'u.name', 'u.email']) : collect(),
            'history' => RaThemeGallery::history(), 'check' => session('theme_check')]);
    }

    public function save(Request $r, string $slug)
    {
        [$u, $role] = $this->gallery($r);
        $d = $r->validate(['listed' => 'nullable|boolean', 'filters' => 'array', 'filters.*' => 'string', 'pinned_version' => 'nullable|string|max:20']);
        $action = RaThemeGallery::save($u, $role, $slug, (bool) ($d['listed'] ?? false), $d['filters'] ?? [], $d['pinned_version'] ?? null);
        return back()->with('message', ['published' => 'Theme published to the gallery.', 'unpublished' => 'Theme removed from the gallery.',
            'updated' => 'Theme catalogue saved.', 'draft_saved' => 'Draft saved. A publisher or Super Admin publishes it.'][$action]);
    }

    public function check(Request $r, string $slug)
    {
        [$u, $role] = $this->gallery($r);
        $res = RaThemeGallery::check($u, $role, $slug);
        return back()->with('theme_check', ['slug' => $slug] + $res)->with('message', $res['ok'] ? 'Preview check passed.' : 'Preview check found problems.');
    }

    /** Standard or premium, and the premium price in pounds. */
    public function price(Request $r, string $slug)
    {
        $u = $this->admin($r);
        abort_unless(RaThemeStore::enabled(), 404);
        $d = $r->validate(['price' => 'required|numeric|min:0|max:10000', 'tier' => 'nullable|in:standard,premium']);
        RaThemeStore::setPrice($slug, (int) round(((float) $d['price']) * 100), $u->id, $d['tier'] ?? null);
        return back()->with('message', 'Saved. Shops see the section and price before they confirm.');
    }

    /** Manual website licence for an existing website customer: no charge. */
    public function grant(Request $r)
    {
        $u = $this->admin($r);
        abort_unless(RaThemeStore::enabled(), 404);
        $d = $r->validate(['shop' => 'required|integer', 'note' => 'required|string|max:300']);
        $added = RaThemeStore::grant((int) $d['shop'], $u->id, $d['note']);
        return back()->with('message', $added ? 'Website licence granted. The shop will not be charged £'.number_format(\App\Services\RaCommercialSettings::get('website_price_pence') / 100, 2).'.' : 'That shop already has a website licence.');
    }

    /** New shops get the website licence free while this is on. */
    public function freeMode(Request $r)
    {
        $u = $this->admin($r);
        abort_unless(RaThemeStore::enabled() && \App\Services\RaFreeLicences::modeReady(), 404);
        $d = $r->validate(['on' => 'required|boolean']);
        \App\Services\RaFreeLicences::setFreeMode((bool) $d['on'], (int) $u->id);
        \App\Services\RaSalesSite::sync();
        return back()->with('message', $d['on'] ? 'Free mode is on. Every shop gets the website licence free.' : 'Free mode is off. Shops you already have keep their free licence. New shops pay.');
    }

    public function refund(Request $r, int $order)
    {
        $u = $this->admin($r);
        abort_unless(RaThemeStore::enabled(), 404);
        $r->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm the refund.']);
        RaThemeStore::refund($order, $u->id);
        return back()->with('message', 'Refund sent for order #'.$order.'.');
    }

    public function roleGrant(Request $r)
    {
        $u = $this->admin($r);
        $d = $r->validate(['email' => 'required|email|max:190', 'role' => 'required|in:publisher,drafter']);
        RaThemeGallery::grant($u->id, $d['email'], $d['role']);
        return back()->with('message', 'Gallery role saved.');
    }

    public function roleRevoke(Request $r, int $user)
    {
        $u = $this->admin($r);
        RaThemeGallery::revoke($u->id, $user);
        return back()->with('message', 'Gallery role removed.');
    }
}
