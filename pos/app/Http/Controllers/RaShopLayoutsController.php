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
        foreach (array_keys(config('ra_layouts.list')) as $key) {
            $l = L::def($key);
            $cards[$key] = $l + ['type' => 'any', 'names' => array_values(L::namesFor($l, $items)), 'on' => L::toSwitchOn($shop, $key)];
        }
        return view('ra.features.layouts', ['cards' => $cards, 'current' => L::key($shop), 'full' => RaStarterMenus::style($shop) === 'full']);
    }

    public function choose(Request $r)
    {
        abort_unless(L::canChoose($u = $r->user()), 404);
        $d = $r->validate(['layout' => ['required', 'string', Rule::in(array_keys(config('ra_layouts.list')))], 'features' => 'sometimes|array|max:40', 'features.*' => 'string|max:60']);
        L::choose($u, $d['layout'], $d['features'] ?? []);
        return redirect()->route('ra.layouts')->with('message', 'Your shop now uses the '.config('ra_layouts.list.'.$d['layout'].'.name').' layout. You can switch back here at any time.');
    }
}
