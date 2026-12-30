<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\Phones\{GridPhones, PhoneTill};
use Illuminate\Http\Request;

/** The price grid and the phones in stock: which ones have a price of their own, and the person's choice to update them or keep them. */
class RaPhoneGridController extends RaPhoneTradeController
{
    protected function who(Request $r): array
    {
        $w = parent::who($r);
        abort_unless(GridPhones::on($w[0]), 404);
        abort_unless(GridPhones::for($r->user()), 403, 'The shop owner has not given you this. It is under Phone settings.');
        return $w;
    }

    /** Every phone in stock whose own price is not the grid's, and the phones the grid has no price for. */
    public function gridPage(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        return view('ra.phones.grid', ['x' => GridPhones::find($shop, $branches->pluck('id')->all()), 'grid' => self::gridUrl($r->user())]);
    }

    /** After a grid price has changed: the phones it did not reach. It changes nothing. */
    public function gridAsk(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['cells' => 'nullable|array|max:5000', 'cells.*.d' => 'required|integer|min:1', 'cells.*.g' => 'required|integer|min:0|max:65535', 'cells.*.key' => 'required|string|max:12', 'cells.*.c' => 'nullable|string|max:80',
            'products' => 'nullable|array|max:500', 'products.*' => 'integer|min:1']);
        $x = GridPhones::find($shop, $branches->pluck('id')->all(), array_filter(['cells' => $d['cells'] ?? null, 'products' => $d['products'] ?? null], fn ($v) => $v !== null));
        foreach ($x['rows'] as &$row) unset($row['ids']);
        return response()->json(array_diff_key($x, ['off' => 1]));
    }

    public function gridSave(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['keys' => 'required|array|min:1|max:1000', 'keys.*' => ['required', 'string', 'regex:/^\d{1,12}-[0-9a-f]{24}$/']]);
        $done = GridPhones::update($shop, $branches->pluck('id')->all(), (int) $r->user()->id, $d['keys']);
        return response()->json($done + ['message' => trim(($done['phones'] ? $done['phones'].($done['phones'] === 1 ? ' phone now has' : ' phones now have').' the grid price.' : '').($done['web'] ? ' Your trade website follows it too.' : ''))]);
    }

    /** For the till, so the cashier sees the price that will be charged. */
    public function tillPrices(Request $r)
    {
        $shop = $this->member($r, ['owner', 'manager', 'cashier']);
        abort_unless(GridPhones::on($shop), 404);
        $d = $r->validate(['branch_id' => 'required|integer|min:1', 'serials' => 'required|array|max:200', 'serials.*' => 'required|string|max:120']);
        abort_unless($this->branches($r, ['owner', 'manager', 'cashier'])->contains('id', (int) $d['branch_id']), 403, 'Branch is unavailable or not assigned to you.');
        return response()->json(['prices' => (object) PhoneTill::prices($shop, array_map('trim', $d['serials']), (int) $d['branch_id'])]);
    }

    /** Where this person's price grid is: the Prices page, the buy and sell sheet, or the grid of products. */
    public static function gridUrl(object $u): ?string
    {
        $shop = (int) $u->ra_shop_id;
        if (\App\Services\Prices\RaPriceGrades::on($shop) && RaDevicePriceGridController::allowed($u)) return route('ra.prices', ['tab' => 'buy']);
        if (\App\Services\DevicePrices\RaDevicePriceSheet::on($shop) && RaDevicePriceGridController::allowed($u)) return route('ra.grid.devices', ['side' => 'buy']);
        return RaPriceGridController::allowed($u) ? route('ra.price-grid') : null;
    }
}
