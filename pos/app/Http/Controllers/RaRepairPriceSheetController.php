<?php

namespace App\Http\Controllers;

use App\Support\RaRepairServiceIdentity;
use App\Models\RaBranch;
use App\Services\RaRetailRateSheet;
use App\Services\RepairPrices\{RaPartSellers, RaRepairPriceSheet as Sheet};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Repair prices, owner's approved design 24 Dec 2026: a sheet for many prices at once, and calm steps for one model. */
class RaRepairPriceSheetController extends Controller
{
    private function shop(Request $r): int
    {
        $u = $r->user();
        abort_unless(RaDevicePriceGridController::allowed($u) && Sheet::on((int) $u->ra_shop_id) && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 404);
        return (int) $u->ra_shop_id;
    }

    public static function search(Collection $models, string $q): Collection
    {
        $words = preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
        return $models->filter(function ($m) use ($words) {
            $t = mb_strtolower("$m->brand $m->maker $m->model");
            foreach ($words as $w) if (!str_contains($t, $w)) return false;
            return true;
        })->values();
    }

    /** Where the shop's Google Drive stands, for the owner's button on every price sheet: 'on', 'off' or null for no button. */
    public static function drive(object $u): ?string
    {
        if ($u->ra_role !== 'owner' || !\App\Services\RaGoogleDrive::available() || !\App\Services\RaGoogleDrive::configured()) return null;
        return \App\Services\RaGoogleDrive::connection((int) $u->ra_shop_id) ? 'on' : 'off';
    }

    public static function text(Request $r, string $k): string
    {
        return is_string($r->query($k)) ? mb_substr(trim($r->query($k)), 0, 80) : '';
    }

    /** The brand asked for, or the first one the shop has. */
    public static function brand(Collection $brands, string $asked): string
    {
        return $brands->first(fn ($b) => mb_strtolower($b) === mb_strtolower($asked)) ?? (string) $brands->first();
    }

    public function sheet(Request $r)
    {
        $shop = $this->shop($r);
        $all = Sheet::models($shop);
        $brands = $all->pluck('brand')->unique()->values();
        $q = self::text($r, 'q');
        $brand = self::brand($brands, self::text($r, 'brand'));
        $empty = $r->boolean('empty');
        $models = $q !== '' ? self::search($all, $q) : $all->where('brand', $brand)->values();
        $rows = null;
        if ($empty) {
            $rows = array_map(fn ($some) => array_values(array_filter($some, fn ($x) => $x['price'] === null && !$x['quote'])), Sheet::rows($shop, $models));
            $models = $models->filter(fn ($m) => !empty($rows[$m->id]))->values();
        }
        $per = max(1, (int) config('ra_repair_prices.models_per_page'));
        $page = max(1, (int) $r->query('page', 1));
        $shown = $models->forPage($page, $per)->values();
        $rows ??= Sheet::rows($shop, $shown);
        // A repair that isn't on the list yet: an empty row for each model shown. Nothing is saved until it has a price.
        $add = collect((array) $r->query('add', []))->filter(fn ($x) => is_string($x))->map(fn ($x) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $x)), 0, 80))->filter(fn ($x) => mb_strlen($x) > 1)->unique()->take(5)->values()->all();
        foreach ($shown as $m) foreach ($add as $name)
            if (!collect($rows[$m->id] ?? [])->contains(fn ($x) => RaRepairServiceIdentity::key($x['repair']) === RaRepairServiceIdentity::key($name))) $rows[$m->id][] = ['repair' => $name, 'kind' => null, 'price' => null, 'quote' => false, 'market' => null];
        $sellers = RaPartSellers::sellers($shop);
        return view('ra.repair-prices.sheet', ['add' => $add, 'brands' => $brands, 'main' => (array) config('ra_repair_prices.brands'), 'brand' => $brand, 'q' => $q, 'empty' => $empty, 'rows' => $rows,
            'drive' => self::drive($r->user()),
            'models' => new LengthAwarePaginator($shown, $models->count(), $per, $page, ['path' => route('ra.grid.repairs'), 'query' => array_filter(['brand' => $brand, 'q' => $q, 'empty' => $empty ? 1 : null, 'add' => $add])]),
            'sellers' => array_slice($sellers, 0, 4), 'parts' => $sellers ? RaPartSellers::parts($shop, $shown, $all) : [],
            'market' => collect($rows)->flatten(1)->contains(fn ($x) => $x['market'] !== null)]);
    }

    /** Fills empty prices of a brand from the market. Asked first with go = 0, which only counts. Saves a few at a time so no request runs long. */
    public function fill(Request $r, RaRetailRateSheet $sheet)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['brand' => 'required|string|max:100', 'level' => 'required|in:low,medium,high', 'go' => 'required|boolean', 'skip' => 'nullable|integer|min:0|max:100000']);
        $models = Sheet::models($shop)->filter(fn ($m) => $m->brand === $d['brand'])->values();
        $at = ['low' => 0, 'medium' => 1, 'high' => 2][$d['level']];
        $todo = [];
        foreach (Sheet::rows($shop, $models) as $id => $rows) foreach ($rows as $x)
            if ($x['price'] === null && !$x['quote'] && ($p = $x['market'][$at] ?? null)) $todo[] = [$id, $x['repair'], $p];
        if (!$d['go']) return response()->json(['empty' => count($todo)]);
        $skip = (int) ($d['skip'] ?? 0);
        $done = 0;
        foreach (array_slice($todo, $skip, 20) as [$id, $repair, $pence]) {
            try {
                RaDevicePriceGridController::saveRepair($sheet, $shop, (int) $r->user()->id, $id, $repair, $pence);
                $done++;
            } catch (ValidationException) {
                $skip++; // left empty, for the shop to look at
            }
        }
        return response()->json(['done' => $done, 'skip' => $skip, 'left' => max(0, count($todo) - $done - $skip)]);
    }

    /** Which device is it? Brand first, then the model. */
    public function find(Request $r)
    {
        $shop = $this->shop($r);
        $all = Sheet::models($shop);
        $q = self::text($r, 'q');
        $types = array_filter(Sheet::TYPES, fn ($k) => $all->contains('type', $k), ARRAY_FILTER_USE_KEY);
        $type = isset($types[self::text($r, 'type')]) ? self::text($r, 'type') : (string) array_key_first($types);
        $some = $all->where('type', $type)->values();
        $brands = $some->pluck('brand')->unique()->values();
        $brand = self::text($r, 'brand') !== '' ? self::brand($brands, self::text($r, 'brand')) : '';
        $list = $q !== '' ? self::search($all, $q) : ($brand !== '' ? $some->where('brand', $brand)->values() : collect());
        $older = $r->boolean('all');
        return view('ra.repair-prices.find', ['types' => $types, 'type' => $type, 'q' => $q, 'brand' => $brand, 'older' => $older,
            'brands' => $older ? $brands : $brands->take(8), 'moreBrands' => !$older && $brands->count() > 8,
            'models' => $older ? $list->take(300) : $list->take(8), 'moreModels' => !$older && $list->count() > 8]);
    }

    public function model(Request $r, int $id)
    {
        $shop = $this->shop($r);
        $all = Sheet::models($shop);
        $m = $all->firstWhere('id', $id);
        abort_unless($m, 404);
        $one = collect([$m]);
        $parts = RaPartSellers::parts($shop, $one, $all)[$id] ?? [];
        $rows = array_map(fn ($x) => $x + ['parts' => array_slice($x['kind'] ? $parts[$x['kind']] ?? [] : [], 0, 8)], Sheet::rows($shop, $one)[$id] ?? []);
        $open = RaPartSellers::onOrder($shop, array_values(array_unique(array_column(array_merge([], ...array_column($rows, 'parts')), 'id'))));
        foreach ($rows as &$x) foreach ($x['parts'] as &$p) if (isset($open[$p['id']])) $p['done'] = $open[$p['id']];
        unset($x, $p);
        return view('ra.repair-prices.model', ['m' => $m, 'rows' => $rows, 'start' => max(0, (int) array_search(self::text($r, 'repair'), array_column($rows, 'repair'), true)),
            'fromSheet' => $r->query('from') !== 'find', 'branches' => RaBranch::availableTo($r->user())->orderBy('name')->get(['id', 'name'])]);
    }

    public function buy(Request $r)
    {
        $this->shop($r);
        $d = $r->validate(['part' => 'required|string|max:40', 'qty' => 'required|integer|min:1|max:100', 'pence' => 'required|integer|min:1', 'key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{20,64}$/D'], 'branch' => 'nullable|integer']);
        if (str_starts_with($d['part'], 's')) abort_unless(RaBranch::availableTo($r->user())->whereKey($d['branch'] ?? 0)->exists(), 403);
        return response()->json(RaPartSellers::buy($r->user(), $d['part'], (int) $d['qty'], (int) $d['pence'], $d['key'], isset($d['branch']) ? (int) $d['branch'] : null));
    }
}
