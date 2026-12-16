<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
use App\Services\RaThemeStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

/** Super Admin → Theme catalogue: list or hide themes, set their filters and pin a version. Designs come from theme folders. */
final class RaThemeCatalogueController extends Controller
{
    private function admin(Request $r): object
    {
        abort_unless(RaThemeShop::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        return $u;
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $store = RaThemeStore::enabled();
        return view('ra.website.theme-catalogue', ['themes' => array_values(RaThemeShop::catalogue(false)), 'filters' => RaThemeShop::FILTERS,
            'store' => $store, 'prices' => $store ? RaThemeStore::prices() : [],
            'licences' => $store ? DB::table('ra_website_licences as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->orderByDesc('l.id')->limit(200)
                ->get(['l.*', 's.name as shop_name']) : collect(),
            'orders' => $store ? DB::table('ra_theme_orders as o')->join('ra_shops as s', 's.id', '=', 'o.ra_shop_id')->orderByDesc('o.id')->limit(50)
                ->get(['o.*', 's.name as shop_name']) : collect(),
            'shops' => $store ? DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name']) : collect()]);
    }

    public function save(Request $r, string $slug)
    {
        $u = $this->admin($r);
        $d = $r->validate(['listed' => 'nullable|boolean', 'filters' => 'array', 'filters.*' => 'string', 'pinned_version' => 'nullable|string|max:20']);
        app(RaThemeShop::class)->saveCatalogue($slug, $u->id, (bool) ($d['listed'] ?? false), $d['filters'] ?? [], $d['pinned_version'] ?? null);
        return back()->with('message', 'Theme catalogue saved.');
    }

    /** Price in pounds; 0 makes it a standard design (included with the website licence). */
    public function price(Request $r, string $slug)
    {
        $u = $this->admin($r);
        abort_unless(RaThemeStore::enabled(), 404);
        $d = $r->validate(['price' => 'required|numeric|min:0|max:10000']);
        RaThemeStore::setPrice($slug, (int) round(((float) $d['price']) * 100), $u->id);
        return back()->with('message', 'Price saved. Shops see it before they confirm.');
    }

    /** Manual website licence for an existing website customer: no charge. */
    public function grant(Request $r)
    {
        $u = $this->admin($r);
        abort_unless(RaThemeStore::enabled(), 404);
        $d = $r->validate(['shop' => 'required|integer', 'note' => 'required|string|max:300']);
        $added = RaThemeStore::grant((int) $d['shop'], $u->id, $d['note']);
        return back()->with('message', $added ? 'Website licence granted. The shop will not be charged £850.' : 'That shop already has a website licence.');
    }
}
