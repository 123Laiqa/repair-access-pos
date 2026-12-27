<?php

namespace App\Http\Controllers;

use App\Services\Prices\{RaPriceAccessories, RaPriceGrades, RaPriceSearch as Search};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "My own price search": the pop-up behind the question mark on the Prices page (27 Dec 2026). */
class RaPriceSearchController extends Controller
{
    private function shop(Request $r, string $tab): int
    {
        $u = $r->user(); $shop = (int) $u->ra_shop_id;
        abort_unless(RaDevicePriceGridController::allowed($u) && Search::ready() && ($tab === 'accessories' ? RaPriceAccessories::on($shop) : RaPriceGrades::on($shop)) && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 404);
        return $shop;
    }

    public function ask(Request $r, string $tab)
    {
        $shop = $this->shop($r, $tab);
        return response()->json(Search::ask($shop, $r->validate(['website' => 'required|string|max:300'])['website']));
    }

    public function save(Request $r, string $tab)
    {
        $shop = $this->shop($r, $tab);
        $d = $r->validate(['sites' => 'required|array|max:20', 'sites.*' => 'string|max:190', 'every' => 'required|in:week,month,quarter', 'fill' => 'required|boolean']);
        Search::save($shop, (int) $r->user()->id, $tab, $d['sites'], $d['every'], (bool) $d['fill']);
        return response()->json(Search::state($shop, $tab));
    }

    public function stop(Request $r, string $tab)
    {
        $shop = $this->shop($r, $tab);
        Search::stop($shop, (int) $r->user()->id, $tab);
        return response()->json(Search::state($shop, $tab));
    }
}
