<?php

namespace App\Http\Controllers;

use App\Services\AccessoryPrices\RaAccessoryPriceSheet as Sheet;
use App\Services\RepairPrices\RaPartSellers;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Accessory prices, owner's design 24 Dec 2026. Built and switched off (RA_ACCESSORY_PRICE_SHEET_SHOPS=0). */
class RaAccessoryPriceSheetController extends Controller
{
    private function shop(Request $r): int
    {
        $u = $r->user();
        abort_unless(RaDevicePriceGridController::allowed($u) && Sheet::on((int) $u->ra_shop_id) && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 404);
        return (int) $u->ra_shop_id;
    }

    public function sheet(Request $r)
    {
        $shop = $this->shop($r);
        $all = collect(Sheet::rows($shop));
        $tabs = collect(array_keys(config('ra_accessory_prices.rows')))->filter(fn ($t) => $all->contains('tab', $t))->values();
        $tab = RaRepairPriceSheetController::brand($tabs, RaRepairPriceSheetController::text($r, 'tab'));
        $q = RaRepairPriceSheetController::text($r, 'q');
        $empty = $r->boolean('empty');
        $words = preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
        $rows = $q === '' ? $all->where('tab', $tab) : $all->filter(function ($x) use ($words) {
            $t = mb_strtolower("{$x['tab']} {$x['accessory']} {$x['show']} {$x['name']}");
            foreach ($words as $w) if (!str_contains($t, $w)) return false;
            return true;
        });
        if ($empty) $rows = $rows->whereNull('price');
        $per = max(1, (int) config('ra_accessory_prices.per_page'));
        $page = max(1, (int) $r->query('page', 1));
        $shown = $rows->values()->forPage($page, $per)->values();
        $sellers = array_slice(RaPartSellers::sellers($shop), 0, 4);
        return view('ra.accessory-prices.sheet', ['tabs' => $tabs, 'tab' => $tab, 'q' => $q, 'empty' => $empty, 'sellers' => $sellers, 'trade' => $sellers ? Sheet::trade($shop, $shown->all()) : [],
            'drive' => RaRepairPriceSheetController::drive($r->user()),
            'rows' => new LengthAwarePaginator($shown, $rows->count(), $per, $page, ['path' => route('ra.grid.accessories'), 'query' => array_filter(['tab' => $tab, 'q' => $q, 'empty' => $empty ? 1 : null])])]);
    }

    public function price(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['ref' => ['required', 'string', 'regex:/^(?:p\d{1,18}|n[0-9a-f]{12})$/D'], 'value' => 'nullable|string|max:12']);
        $pence = RaDevicePriceGridController::money(str_replace(',', '', trim((string) ($d['value'] ?? ''))));
        if ($pence === null) throw ValidationException::withMessages(['value' => 'Enter a price like 15 or 14.99.']);
        if ($pence > 1000000) throw ValidationException::withMessages(['value' => 'That is above £10,000. Check the price.']);
        return response()->json(['ref' => Sheet::save($shop, (int) $r->user()->id, $d['ref'], $pence), 'price' => $pence]);
    }
}
