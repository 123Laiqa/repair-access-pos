<?php

namespace App\Http\Controllers;

use App\Services\Prices\{RaPriceAccessories, RaPriceGrades, RaPricePage, RaPriceStock as Stock};
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use App\Support\{RaActiveBranch, RaBrandOrder, RaShopFeatures};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Stock beside the one price page: IMEIs for devices, a number for accessories, per branch (owner's design, 26 Dec 2026). */
class RaPriceStockController extends Controller
{
    public static function on($u): bool
    {
        return $u && RaDevicePriceGridController::allowed($u) && RaPriceGrades::on((int) $u->ra_shop_id) && RaShopFeatures::allows((int) $u->ra_shop_id, 'retail-stock');
    }

    private function shop(Request $r): int
    {
        $u = $r->user();
        abort_unless(self::on($u) && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 404);
        RaPriceGrades::splitShop((int) $u->ra_shop_id);
        return (int) $u->ra_shop_id;
    }

    /** A branch this person works at. */
    private function branch(Request $r): int
    {
        $id = (int) $r->input('branch');
        if (!RaActiveBranch::allowed($r->user())->contains('id', $id)) throw ValidationException::withMessages(['value' => 'Choose one of your branches.']);
        return $id;
    }

    public function page(Request $r, string $tab = 'devices')
    {
        $shop = $this->shop($r);
        $q = RaRepairPriceSheetController::text($r, 'q');
        $branches = RaActiveBranch::allowed($r->user());
        $branch = $branches->contains('id', (int) $r->query('branch')) ? (int) $r->query('branch') : (int) RaActiveBranch::id($r->user());
        $all = Models::models($shop);
        $kinds = array_flip(array_keys(Models::TYPES));
        $types = $all->unique('type_id')->map(fn ($m) => ['id' => (int) $m->type_id, 'n' => $m->type_name, 'k' => $kinds[$m->type]])->sortBy(fn ($t) => [$t['k'], mb_strtolower($t['n'])])->values();
        $brands = $all->unique('brand_id')->map(fn ($m) => ['id' => (int) $m->brand_id, 'type' => (int) $m->type_id, 'n' => $m->maker])->sortBy(fn ($b) => [RaBrandOrder::rank($b['n']), mb_strtolower($b['n'])])->values();
        $brand = (int) $r->query('brand');
        $type = (int) ($brands->firstWhere('id', $brand)['type'] ?? ($types->contains('id', (int) $r->query('type')) ? $r->query('type') : $types[0]['id'] ?? 0));
        $here = $brands->where('type', $type)->values();
        if (!$here->contains('id', $brand)) $brand = (int) ($here[0]['id'] ?? 0);
        $some = $all->where('brand_id', $brand)->values();
        $data = ['tab' => $tab, 'q' => $q, 'branch' => $branch, 'branches' => $branches->map(fn ($b) => ['id' => (int) $b->id, 'n' => $b->name])->values(), 'types' => $types, 'brands' => $brands, 'type' => $type, 'brand' => $brand];
        if ($tab === 'devices') {
            if ($q !== '') $some = RaRepairPriceSheetController::search($all, $q);
            $lines = $branch ? Stock::devices($shop, $branch, $some) : [];
            $data['waiting'] = RaPricePage::waiting($shop)['buy'];
        } else {
            $cats = RaPriceAccessories::on($shop) ? RaPriceAccessories::categories($shop) : [];
            $cat = $cats[(int) $r->query('cat')] ?? ($cats ? $cats[array_key_first($cats)] : null);
            $sub = $cat && isset($cat['subs'][(int) $r->query('sub')]) ? (int) $r->query('sub') : 0;
            $lines = $branch ? Stock::accessories($shop, $branch, $cat, $some, $sub, $q) : [];
            $data += ['cats' => array_map(fn ($c) => ['id' => $c['id'], 'n' => $c['n'], 'goes' => $c['goes'], 'subs' => array_map(fn ($i, $n) => ['id' => $i, 'n' => $n], array_keys($c['subs']), $c['subs'])], array_values($cats)), 'cat' => $cat['id'] ?? 0, 'sub' => $sub, 'goes' => $q !== '' || !$cat ? 'search' : $cat['goes'],
                'waiting' => RaPriceAccessories::on($shop) ? RaPriceAccessories::waiting($shop) : 0];
        }
        $per = 60; $pages = max(1, (int) ceil(count($lines) / $per)); $n = max(1, min((int) $r->query('page', 1), $pages));
        $data += ['rows' => array_slice($lines, ($n - 1) * $per, $per), 'page' => $n, 'pages' => $pages];
        if ($r->expectsJson()) return response()->json($data)->header('Cache-Control', 'no-store');
        return response()->view('ra.prices.stock', ['data' => $data, 'tab' => $tab, 'q' => $q]);
    }

    private function cell(Request $r): array
    {
        $d = $r->validate(['d' => 'required|integer|min:1', 'g' => 'required|integer|between:0,65535', 'key' => 'required|string|max:60']);
        return [(int) $d['d'], (int) $d['g'], $d['key']];
    }

    public function units(Request $r)
    {
        $shop = $this->shop($r);
        return response()->json(['units' => Stock::units($shop, $this->branch($r), ...$this->cell($r))])->header('Cache-Control', 'no-store');
    }

    public function add(Request $r)
    {
        $shop = $this->shop($r);
        $x = $r->validate(['units' => 'required|array|min:1|max:50', 'units.*.imei' => 'required|string|max:120', 'units.*.colour' => 'nullable|string|max:80', 'anyway' => 'nullable|boolean']);
        return response()->json(Stock::add($shop, (int) $r->user()->id, $this->branch($r), ...[...$this->cell($r), array_values($x['units']), (bool) ($x['anyway'] ?? false)]));
    }

    public function count(Request $r, int $id)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['to' => 'required|integer|between:0,100000', 'was' => 'required|integer|between:-100000,100000', 'received' => 'nullable|boolean']);
        return response()->json(['st' => Stock::count($shop, (int) $r->user()->id, $this->branch($r), $id, (int) $d['to'], (int) $d['was'], (bool) ($d['received'] ?? false))]);
    }
}
