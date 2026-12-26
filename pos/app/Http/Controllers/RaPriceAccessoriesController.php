<?php

namespace App\Http\Controllers;

use App\Services\Prices\RaPriceAccessories as A;
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use App\Support\RaBrandOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Route};

/** The Accessories tab of the one price page (owner's design, 26 Dec 2026). */
class RaPriceAccessoriesController extends Controller
{
    private function shop(Request $r): int
    {
        $u = $r->user();
        abort_unless(RaDevicePriceGridController::allowed($u) && A::on((int) $u->ra_shop_id) && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 404);
        return (int) $u->ra_shop_id;
    }

    public function page(Request $r)
    {
        $shop = $this->shop($r);
        $q = RaRepairPriceSheetController::text($r, 'q');
        $cats = A::categories($shop);
        $items = A::items($shop); $drafts = A::drafts($shop);
        $known = []; foreach ($cats as $c) { $known[$c['id']] = 1; $known += $c['subs']; }
        $loose = array_filter($items, fn ($x) => !isset($known[$x['c'] ?? 0]));
        $all = Models::models($shop);
        $cat = $cats[(int) $r->query('cat')] ?? null;
        $isLoose = $r->query('cat') === 'none' && $loose;
        if (!$cat && !$isLoose) $cat = $cats ? $cats[array_key_first($cats)] : null;
        $sub = $cat && isset($cat['subs'][(int) $r->query('sub')]) ? (int) $r->query('sub') : 0;
        $brands = $all->unique('brand_id')->map(fn ($m) => ['id' => (int) $m->brand_id, 'type' => (int) $m->type_id, 'n' => $m->maker])->sortBy(fn ($b) => [RaBrandOrder::rank($b['n']), mb_strtolower($b['n'])])->values();
        $kinds = array_flip(array_keys(Models::TYPES));
        $types = $all->unique('type_id')->map(fn ($m) => ['id' => (int) $m->type_id, 'n' => $m->type_name, 'k' => $kinds[$m->type]])->sortBy(fn ($t) => [$t['k'], mb_strtolower($t['n'])])->values();
        $brand = (int) $r->query('brand');
        $type = (int) ($brands->firstWhere('id', $brand)['type'] ?? ($types->contains('id', (int) $r->query('type')) ? $r->query('type') : $types[0]['id'] ?? 0));
        $here = $brands->where('type', $type)->values();
        if (!$here->contains('id', $brand)) $brand = (int) ($here[0]['id'] ?? 0);

        $mode = $q !== '' ? 'search' : ($isLoose ? 'loose' : ($cat['goes'] ?? 'start'));
        $columns = $rows = []; $keys = []; $pages = 1; $n = 1;
        if (in_array($mode, ['model', 'plug'], true)) {
            $models = null;
            if ($mode === 'model') {
                $models = $all->where('brand_id', $brand)->values();
                $per = max(1, (int) config('ra_price_page.per_page.accessories', 25));
                $pages = max(1, (int) ceil($models->count() / $per)); $n = max(1, min((int) $r->query('page', 1), $pages));
                $models = $models->forPage($n, $per)->values();
            }
            [$columns, $rows] = A::table($cat, $items, $drafts, $models, $sub);
            foreach ($rows as $i => $x) { foreach ($x['cells'] as $k) array_push($keys, ...$k); $rows[$i]['cells'] = (object) $x['cells']; }
            // A case that fits no model would never be found: shown under the table until it has one.
            if ($mode === 'model') { $lost = array_filter($items, fn ($x) => !$x['models'] && ($x['c'] === $cat['id'] || isset($cat['subs'][$x['c'] ?? 0]))); array_push($keys, ...array_keys($lost)); }
        } else {
            if ($mode === 'any') {
                $order = array_flip([$cat['id'], ...array_keys($cat['subs'])]);
                $in = fn ($c) => isset($order[$c]) && (!$sub || $c === $sub);
                $some = array_filter($items, fn ($x) => $in($x['c'] ?? 0)) + array_filter($drafts, fn ($d) => $in($d['c']));
                uasort($some, fn ($a, $b) => [$order[$a['c']], mb_strtolower($a['n'] ?? $a['r'])] <=> [$order[$b['c']], mb_strtolower($b['n'] ?? $b['r'])]);
            } elseif ($mode === 'search') {
                $words = preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
                $some = array_filter($items, function ($x) use ($words) { foreach ($words as $w) if (!str_contains(mb_strtolower($x['n']), $w)) return false; return true; });
            } else $some = $loose;
            $pages = max(1, (int) ceil(count($some) / 60)); $n = max(1, min((int) $r->query('page', 1), $pages));
            $keys = array_keys(array_slice($some, ($n - 1) * 60, 60, true));
        }
        $keep = array_flip(array_map('strval', $keys));
        $data = ['mode' => $mode, 'q' => $q, 'cat' => $cat['id'] ?? 0, 'sub' => $sub, 'cats' => array_map(fn ($c) => ['subs' => array_map(fn ($i, $s) => ['id' => $i, 'n' => $s], array_keys($c['subs']), $c['subs'])] + $c, array_values($cats)), 'type' => $type, 'brand' => $brand, 'types' => $types, 'brands' => $brands,
            'columns' => $columns, 'rows' => $rows, 'list' => $rows ? [] : $keys, 'lost' => array_keys($lost ?? []), 'items' => (object) array_intersect_key($items + $drafts, $keep), 'loose' => count($loose), 'page' => $n, 'pages' => $pages,
            'waiting' => A::waiting($shop), 'fresh' => A::fresh($shop) && array_filter($items, fn ($x) => $x['new'])];
        if ($r->expectsJson()) return response()->json($data)->header('Cache-Control', 'no-store');
        return response()->view('ra.prices.accessories', ['data' => $data, 'q' => $q, 'drive' => RaRepairPriceSheetController::drive($r->user()), 'models' => $all->map(fn ($m) => ['id' => $m->id, 'n' => $m->model, 'b' => $m->maker])->values(),
            'stock' => RaPriceStockController::on($r->user()) ? route('ra.price-stock', ['tab' => 'accessories']) : (Route::has('ra.stock-wizard') ? route('ra.stock-wizard') : route('ra.inventory'))]);
    }

    public function cell(Request $r)
    {
        $shop = $this->shop($r);
        $at = $r->validate(['ids' => 'nullable|array|max:50', 'ids.*' => 'integer|min:1', 'c' => 'required_without:ids|nullable|integer|min:1', 'r' => 'nullable|string|max:120', 'new' => 'nullable|boolean']);
        $do = $r->validate(['price' => 'sometimes|nullable|string|max:12', 'quote' => 'sometimes|boolean', 'hidden' => 'sometimes|boolean', 'checked' => 'sometimes|boolean']);
        $now = A::change($shop, (int) $r->user()->id, $at, $do);
        return response()->json(['items' => (object) $now, 'waiting' => A::waiting($shop)]);
    }

    public function start(Request $r)
    {
        $shop = $this->shop($r);
        $n = A::start($shop, (int) $r->user()->id);
        return redirect()->route('ra.prices.accessories')->with('message', 'Your categories are ready.'.($n ? " $n of your accessories went into them by name." : ''));
    }

    public function category(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['id' => 'nullable|integer|min:1', 'name' => 'required|string|max:60', 'goes' => 'required|in:model,plug,any', 'subs' => 'present|array|max:20', 'subs.*.id' => 'nullable|integer|min:0', 'subs.*.n' => 'required|string|max:60']);
        return response()->json(['id' => A::saveCategory($shop, (int) $r->user()->id, isset($d['id']) ? (int) $d['id'] : null, $d['name'], $d['goes'], array_values($d['subs']))]);
    }

    public function up(Request $r, int $id)
    {
        A::up($this->shop($r), (int) $r->user()->id, $id);
        return response()->json(['ok' => true]);
    }

    public function item(Request $r, int $id)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['name' => 'required|string|max:180', 'c' => 'required|integer|min:1', 'plug' => 'nullable|string|max:40', 'models' => 'nullable|string|max:20000|regex:/^[\d,]*$/D']);
        if (array_key_exists('models', $d)) $d['models'] = array_filter(explode(',', (string) $d['models']), 'strlen');
        if ($r->has('plug')) $d['plug'] = (string) $r->input('plug');
        A::saveItem($shop, (int) $r->user()->id, $id, $d);
        return response()->json(['ok' => true]);
    }

    public function check(Request $r)
    {
        $shop = $this->shop($r);
        return view('ra.prices.live', ['tab' => 'accessories', 'title' => 'Accessories', 'x' => A::check($shop), 'shopName' => DB::table('ra_shops')->where('id', $shop)->value('name'), 'stock' => RaPriceStockController::on($r->user()) ? route('ra.price-stock', ['tab' => 'accessories']) : (Route::has('ra.stock-wizard') ? route('ra.stock-wizard') : route('ra.inventory'))]);
    }

    public function live(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['after' => 'required|integer|min:0', 'start' => 'nullable|boolean']);
        $u = (int) $r->user()->id;
        $total = !empty($d['start']) ? A::prepare($shop, $u) : null;
        return response()->json(A::step($shop, $u, (int) $d['after']) + ['total' => $total]);
    }

    public function undo(Request $r)
    {
        $n = \App\Services\Prices\RaPricePage::undo($this->shop($r), (int) $r->user()->id, A::TAB);
        return redirect()->route('ra.prices.accessories')->with('message', $n ? 'The changes that were waiting are gone. Your live prices stay as they were.' : 'There was nothing waiting.');
    }
}
