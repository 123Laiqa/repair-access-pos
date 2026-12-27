<?php

namespace App\Http\Controllers;

use App\Services\Prices\RaTradePrices as T;
use App\Services\RaPriceLists;
use Illuminate\Http\Request;

/** Trade prices, for traders: their own price levels side by side. Owners and managers of a trade shop only. */
final class RaTradePricesController extends Controller
{
    private function shop(Request $r, bool $change = false): int
    {
        abort_unless(T::on($r->user()), 404);
        $shop = (int) $r->user()->ra_shop_id;
        abort_if($change && T::lookOnly($shop), 403, 'You can look at these prices here. They are changed in your own app.');
        return $shop;
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r); $tab = isset(T::TABS[$r->query('tab')]) ? (string) $r->query('tab') : 'parts';
        $in = array_map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 100) : '', $r->only(['type', 'brand', 'model', 'q', 'page', 'prices']));
        return response()->view('ra.prices.trade', ['data' => T::page($shop, $tab, $in), 'tab' => $tab, 'look' => T::lookOnly($shop), 'shops' => T::shops($shop), 'lists' => RaPriceLists::lists($shop),
            'models' => T::lookOnly($shop) ? collect() : \App\Services\RepairPrices\RaRepairPriceSheet::models($shop), 'drive' => RaRepairPriceSheetController::drive($r->user())])->header('Cache-Control', 'no-store, private');
    }

    public function cell(Request $r)
    {
        $shop = $this->shop($r, true);
        $d = $r->validate(['product' => 'required|integer|min:1', 'column' => ['required', 'string', 'regex:/^(web|app|l\d{1,10})$/'], 'value' => 'nullable|string|max:14']);
        [$own, $now] = T::save($shop, (int) $r->user()->id, (int) $d['product'], $d['column'], (string) ($d['value'] ?? ''));
        return response()->json(['own' => $own, 'now' => $now]);
    }

    public function rename(Request $r)
    {
        $shop = $this->shop($r, true); $d = $r->validate(['product' => 'required|integer|min:1', 'part' => 'required|string|max:80']);
        return response()->json(['name' => T::rename($shop, (int) $r->user()->id, (int) $d['product'], $d['part'])]);
    }

    public function add(Request $r)
    {
        $shop = $this->shop($r, true); $d = $r->validate(['tab' => 'required|in:parts,accessories', 'model' => 'nullable|integer|min:0', 'part' => 'required|string|max:80', 'price' => 'required|string|max:14']);
        return response()->json(['id' => T::add($shop, (int) $r->user()->id, $d['tab'], (int) ($d['model'] ?? 0), $d['part'], $d['price'])]);
    }

    public function level(Request $r)
    {
        $shop = $this->shop($r, true); $d = $r->validate(['name' => 'required|string|max:80', 'app' => 'nullable|boolean']);
        return response()->json(['id' => T::addLevel($shop, (int) $r->user()->id, $d['name'], (bool) ($d['app'] ?? false))]);
    }

    public function pick(Request $r)
    {
        $shop = $this->shop($r, true); $d = $r->validate(['shop' => 'required|integer|min:1', 'level' => 'required|integer|min:1']);
        T::pickLevel($shop, (int) $r->user()->id, (int) $d['shop'], (int) $d['level']);
        return response()->json(['left' => T::shops($shop)->whereNull('level')->count()]);
    }
}
