<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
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
        return view('ra.website.theme-catalogue', ['themes' => array_values(RaThemeShop::catalogue(false)), 'filters' => RaThemeShop::FILTERS]);
    }

    public function save(Request $r, string $slug)
    {
        $u = $this->admin($r);
        $d = $r->validate(['listed' => 'nullable|boolean', 'filters' => 'array', 'filters.*' => 'string', 'pinned_version' => 'nullable|string|max:20']);
        app(RaThemeShop::class)->saveCatalogue($slug, $u->id, (bool) ($d['listed'] ?? false), $d['filters'] ?? [], $d['pinned_version'] ?? null);
        return back()->with('message', 'Theme catalogue saved.');
    }
}
