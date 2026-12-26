<?php

namespace App\Http\Controllers;

use App\Services\RaShopLayouts as L;
use App\Services\RaStarterMenus;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The owner picks a POS layout. The page lists every change before it is made. */
class RaShopLayoutsController extends Controller
{
    public function index(Request $r)
    {
        abort_unless(L::canChoose($u = $r->user()), 404);
        $shop = (int) $u->ra_shop_id;
        $cards = []; $items = L::everyItem($u);
        foreach (L::offered($shop) as $key) {
            $l = L::def($key);
            $cards[$key] = $l + ['type' => 'any', 'names' => array_values(L::namesFor($l, $items)), 'on' => L::toSwitchOn($shop, $key)];
        }
        return view('ra.features.layouts', ['cards' => $cards, 'current' => L::saved($shop), 'old' => L::saved($shop) !== 'standard' && !L::trying($shop) && L::edition($shop) === 1, 'trying' => L::trying($shop), 'full' => RaStarterMenus::style($shop) === 'full',
            'before' => L::open($shop, 'front-desk') ? L::before($shop) : null, 'arranged' => L::arranged($shop)]);
    }

    /** Try a layout on the owner's own screen, or stop. Nothing is saved to the shop. */
    public function try(Request $r)
    {
        abort_unless(L::canChoose($u = $r->user()), 404);
        $key = $r->validate(['layout' => ['nullable', 'string', Rule::in(L::offered((int) $u->ra_shop_id, 'ra_layouts2.list'))]])['layout'] ?? null;
        if (!$key || RaStarterMenus::style((int) $u->ra_shop_id) === 'full') {
            $r->session()->forget('ra_layout_try');
            return redirect()->route('ra.layouts')->with('message', $key ? 'Pick a layout for the shop first. After that you can try the others here.' : 'You are back on your shop\'s own layout.');
        }
        $r->session()->put('ra_layout_try', ['shop' => (int) $u->ra_shop_id, 'user' => (int) $u->id, 'key' => $key]);
        return redirect()->to(L::startPage($u) ?? route('ra.pos'));
    }

    public function font(string $font)
    {
        abort_unless(in_array($font, array_map(fn ($l) => explode(' ', $l['look'])[4], config('ra_layouts2.list')), true), 404);
        return response()->file(resource_path("pos-fonts/$font.woff2"), ['Content-Type' => 'font/woff2', 'Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    public function back(Request $r)
    {
        abort_unless(L::canChoose($u = $r->user()), 404);
        $key = L::back($u);
        return redirect()->route('ra.layouts')->with('message', $key ? 'Your shop is back on the '.config("ra_layouts.list.$key.name").' layout, as it was.' : 'There is no earlier layout to go back to.');
    }

    public function choose(Request $r)
    {
        abort_unless(L::canChoose($u = $r->user()), 404);
        $d = $r->validate(['layout' => ['required', 'string', Rule::in(L::offered((int) $u->ra_shop_id))], 'features' => 'sometimes|array|max:40', 'features.*' => 'string|max:60']);
        L::choose($u, $d['layout'], $d['features'] ?? []);
        return redirect()->route('ra.layouts')->with('message', 'Your shop now uses the '.config('ra_layouts.list.'.$d['layout'].'.name').' layout. You can switch back here at any time.');
    }
}
