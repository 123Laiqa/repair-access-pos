<?php

namespace App\Http\Controllers;

use App\Services\Prices\{RaAccessoryKinds as Kinds, RaAccessorySort as Sort, RaAccessorySuggest as Suggest, RaAccessoryTypes as Types, RaFindAccessories as Find, RaPriceAccessories as A};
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
        $view = in_array($r->query('view'), ['table', 'suggested'], true) ? $r->query('view') : ($r->cookie('ra_prices_view') === 'suggested' ? 'suggested' : 'table');
        $empty = $view === 'suggested' && $r->boolean('empty');
        $picks = Find::picks($shop);
        $cats = A::categories($shop);
        $items = A::items($shop); $drafts = A::drafts($shop);
        $known = []; foreach ($cats as $c) { $known[$c['id']] = 1; $known += $c['subs']; }
        $loose = array_filter($items, fn ($x) => !isset($known[$x['c'] ?? 0]));
        $all = Models::models($shop);
        $cat = $cats[(int) $r->query('cat')] ?? null;
        $isLoose = $r->query('cat') === 'none' && $loose;
        $types_on = Kinds::on($shop); $add = $types_on && in_array($r->query('add'), Types::canAdd($cats), true) ? $r->query('add') : ''; // a category the shop has not used yet
        if (!$cat && !$isLoose && !$add) $cat = collect($cats)->sortBy(fn ($c) => !$c['common'])->first();
        $sub = $cat && isset($cat['subs'][(int) $r->query('sub')]) ? (int) $r->query('sub') : 0;
        if ($types_on && $cat && $cat['goes'] === 'model') $sub = 0; // every type is a column
        $goes = $cat['goes'] ?? 'start'; $one_type = $types_on && $goes === 'plug';
        if ($one_type) {
            // One type at a time. Items in the category itself are under "Other".
            $other = (bool) array_filter($items + $drafts, fn ($x) => $x['c'] === $cat['id']) || !$cat['subs'];
            if (!$sub) $sub = $other && (int) $r->query('sub') === $cat['id'] ? $cat['id'] : (int) (array_key_first($cat['subs']) ?? $cat['id']);
            $goes = A::goes($cat, $sub);
        }
        $brands = $all->unique('brand_id')->map(fn ($m) => ['id' => (int) $m->brand_id, 'type' => (int) $m->type_id, 'n' => $m->maker])->sortBy(fn ($b) => [RaBrandOrder::rank($b['n']), mb_strtolower($b['n'])])->values();
        $kinds = array_flip(array_keys(Models::TYPES));
        $types = $all->unique('type_id')->map(fn ($m) => ['id' => (int) $m->type_id, 'n' => $m->type_name, 'k' => $kinds[$m->type]])->sortBy(fn ($t) => [$t['k'], mb_strtolower($t['n'])])->values();
        $brand = (int) $r->query('brand');
        $type = (int) ($brands->firstWhere('id', $brand)['type'] ?? ($types->contains('id', (int) $r->query('type')) ? $r->query('type') : $types[0]['id'] ?? 0));
        $here = $brands->where('type', $type)->values();
        if (!$here->contains('id', $brand)) $brand = (int) ($here[0]['id'] ?? 0);

        $mode = $q !== '' ? 'search' : ($isLoose ? 'loose' : ($add ? 'any' : (in_array($goes, ['cable', 'power'], true) ? 'box' : $goes)));
        $columns = $rows = []; $keys = []; $pages = 1; $n = 1;
        if ($add) {
            $some = Types::fresh($add); $drafts += $some; $keys = array_keys($some); $lines = A::lines('any', $cats, [], [], $some, true);
        } elseif ($mode === 'box') {
            [$columns, $rows, $lost] = Types::boxes($cat, $sub, $items, $drafts);
            [$columns, $rows] = Find::trim($picks, $columns, $rows, $items + $drafts);
            if ($empty) $rows = array_values(array_filter($rows, fn ($x) => (bool) array_filter($columns, fn ($c) => !in_array($c['id'], $x['off'] ?? [], true) && !array_filter($x['cells'][$c['id']] ?? [], fn ($k) => ($items[$k] ?? $drafts[$k])['p']))));
            $lines = A::lines($goes, $cats, $columns, $rows, [], true);
            foreach ($rows as $i => $x) { foreach ($x['cells'] as $k) array_push($keys, ...$k); $rows[$i]['cells'] = (object) $x['cells']; }
            array_push($keys, ...$lost); $lost = array_flip($lost);
        } elseif (in_array($mode, ['model', 'plug'], true)) {
            $models = null; $tablets = $types_on && ($types->firstWhere('id', $type)['k'] ?? null) === ($kinds['tablet'] ?? -1);
            $mine = fn ($c) => $types_on && $mode === 'model' ? Types::columns($cat, $c, $all, $items, $drafts, $tablets, $sub) : $c;
            if ($mode === 'model') {
                $models = $all->where('brand_id', $brand)->values();
                $one = $models->firstWhere('id', (int) $r->query('model'));
                if ($one) $models = collect([$one]);
                if ($empty) {
                    [$c0, $r0] = A::table($cat, $items, $drafts, $models, $sub); [$c0, $r0] = Find::trim($picks, $mine($c0), $r0, $items + $drafts);
                    $left = array_flip(array_map(fn ($x) => (int) $x['k'], array_filter($r0, fn ($x) => (bool) array_filter($c0, fn ($c) => !in_array($c['id'], $x['off'] ?? [], true) && !array_filter($x['cells'][$c['id']] ?? [], fn ($k) => ($items[$k] ?? $drafts[$k])['p'])))));
                    $models = $models->filter(fn ($m) => isset($left[$m->id]))->values();
                }
                $per = max(1, (int) config('ra_price_page.per_page.accessories', 25));
                $pages = max(1, (int) ceil($models->count() / $per)); $n = max(1, min((int) $r->query('page', 1), $pages));
                $models = $models->forPage($n, $per)->values();
            }
            [$columns, $rows] = A::table($cat, $items, $drafts, $models, $sub);
            [$columns, $rows] = Find::trim($picks, $mine($columns), $rows, $items + $drafts);
            $lines = A::lines($mode, $cats, $columns, $rows, [], $types_on);
            foreach ($rows as $i => $x) { foreach ($x['cells'] as $k) array_push($keys, ...$k); $rows[$i]['cells'] = (object) $x['cells']; }
            // A case that fits no model would never be found: shown under the table until it has one.
            if ($mode === 'model') { $lost = array_filter($items, fn ($x) => !$x['models'] && ($x['c'] === $cat['id'] || isset($cat['subs'][$x['c'] ?? 0]))); array_push($keys, ...array_keys($lost)); }
        } else {
            if ($mode === 'any') {
                $order = array_flip([$cat['id'], ...array_keys($cat['subs'])]);
                $in = fn ($c) => isset($order[$c]) && (!$sub || $c === $sub);
                $some = array_filter($items, fn ($x) => $in($x['c'] ?? 0)) + array_filter($drafts, fn ($d) => $in($d['c']));
                $some = Find::list($shop, $picks, array_keys(array_filter($order, fn ($o, $c) => $in($c), ARRAY_FILTER_USE_BOTH)), $some);
                if ($one_type) $some = Types::withUsual($cat, $sub, $picks, $some);
                if ($empty) $some = array_filter($some, fn ($x) => !$x['p']);
                $drafts += array_filter($some, fn ($x) => isset($x['draft']));
                $common = array_map(fn ($c) => Suggest::common($cat['subs'][$c] ?? $cat['n'], $cat['n']), array_combine(array_keys($order), array_keys($order)));
                uasort($some, fn ($a, $b) => [!$common[$a['c']], $order[$a['c']], mb_strtolower($a['n'] ?? $a['r'])] <=> [!$common[$b['c']], $order[$b['c']], mb_strtolower($b['n'] ?? $b['r'])]);
            } elseif ($mode === 'search') {
                $words = preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
                $some = array_filter($items, function ($x) use ($words) { foreach ($words as $w) if (!str_contains(mb_strtolower($x['n']), $w)) return false; return true; });
            } else $some = $loose;
            $pages = max(1, (int) ceil(count($some) / 60)); $n = max(1, min((int) $r->query('page', 1), $pages));
            $keys = array_keys(array_slice($some, ($n - 1) * 60, 60, true));
            $lines = $mode === 'start' ? [] : A::lines('any', $cats, [], [], array_intersect_key($some, array_flip($keys)), $types_on);
        }
        $trade = $view === 'suggested' ? Suggest::trade($shop, $lines ?? [], $all) : ['sellers' => [], 'prices' => [], 'one' => false];
        $keep = array_flip(array_map('strval', $keys));
        if ($types_on) {
            // A price typed for a plug before cables had lengths, in words.
            $roots = A::roots($cats);
            foreach ($drafts as $k => $x) if (($x['g'] ?? '') === 'plug' && isset($keep[$k]) && ($c0 = $cats[$roots[$x['c']] ?? 0] ?? null) && A::goes($c0, $x['c']) !== 'plug') $drafts[$k]['n'] = ($c0['subs'][$x['c']] ?? $c0['n']).', '.$x['r'];
            foreach ($items as $k => $x) if (isset($keep[$k]) && ($c0 = $cats[$roots[$x['c'] ?? 0] ?? 0] ?? null) && in_array($f = A::goes($c0, $x['c']), ['cable', 'power'], true)) $items[$k]['at'] = Types::place($f, $x);
            $boxes = []; // the lines and columns to choose from when an item in a cable or charger type is edited
            foreach ($cats as $c0) foreach ($c0['forms'] ?? [] as $i => $f) if ($f === 'cable' || $f === 'power') $boxes[$i] = ['f' => $f, 'rows' => array_keys(Kinds::table($f)['rows']), 'cols' => Types::boxColumns($c0, $i)];
            $more = ['more' => true, 'add' => $add, 'adds' => Types::canAdd($cats), 'form' => $mode === 'box' ? $goes : '', 'other' => $one_type && $other, 'sort' => Sort::offer($shop, $cats, $items), 'tablets' => $tablets ?? false,
                'ticks' => $mode === 'model' ? Types::ticks($cat, array_column($columns, 'id'), $tablets) : ($mode === 'box' ? Types::boxColumns($cat, $sub) : []),
                'boxes' => (object) $boxes];
        }
        $data = ['mode' => $mode, 'q' => $q, 'cat' => $cat['id'] ?? 0, 'sub' => $sub, 'cats' => array_map(fn ($c) => ['subs' => array_map(fn ($i, $s) => ['id' => $i, 'n' => $s], array_keys($c['subs']), $c['subs'])] + $c, array_values($cats)), 'type' => $type, 'brand' => $brand, 'types' => $types, 'brands' => $brands,
            'columns' => $columns, 'rows' => $rows, 'list' => $rows ? [] : $keys, 'lost' => array_keys($lost ?? []), 'items' => (object) array_intersect_key($items + $drafts, $keep), 'loose' => count($loose), 'page' => $n, 'pages' => $pages,
            'view' => $view, 'empty' => $empty, 'm' => (object) A::suggested($shop, $lines ?? [], $all), 'trade' => ['prices' => (object) $trade['prices']] + $trade, 'checked' => Suggest::checkedOn(), 'search' => \App\Services\Prices\RaPriceSearch::state($shop, A::TAB),
            'model' => (int) ($one->id ?? 0), 'models' => $mode === 'model' ? $all->where('brand_id', $brand)->map(fn ($m) => ['id' => $m->id, 'n' => $m->model])->values() : [],
            'common' => (object) array_filter($common ?? []), 'waiting' => A::waiting($shop), 'fresh' => A::fresh($shop) && array_filter($items, fn ($x) => $x['new'])] + ($more ?? []);
        $keepView = cookie('ra_prices_view', $view, 60 * 24 * 365);
        if ($r->expectsJson()) return response()->json($data)->header('Cache-Control', 'no-store')->withCookie($keepView);
        return response()->view('ra.prices.accessories', ['data' => $data, 'q' => $q, 'drive' => RaRepairPriceSheetController::drive($r->user()), 'models' => $all->map(fn ($m) => ['id' => $m->id, 'n' => $m->model, 'b' => $m->maker])->values(),
            'stock' => RaPriceStockController::on($r->user()) ? route('ra.price-stock', ['tab' => 'accessories']) : (Route::has('ra.stock-wizard') ? route('ra.stock-wizard') : route('ra.inventory'))])->withCookie($keepView);
    }

    /** Our catalogue, with a tick for what this shop sells. */
    public function find(Request $r)
    {
        $shop = $this->shop($r); abort_unless(Find::ready(), 404);
        $all = Models::models($shop);
        $brands = $all->groupBy('maker')->map(fn ($g, $n) => ['id' => (int) $g[0]->brand_id, 'n' => $n])->sortBy(fn ($b) => [RaBrandOrder::rank($b['n']), mb_strtolower($b['n'])])->values();
        [$brand, $some] = $this->who($r, $all);
        return view('ra.prices.find', ['data' => ['rows' => Find::page($shop, $some), 'brands' => $brands, 'brand' => $brand, 'model' => $some->count() === 1 && (int) $r->query('model') ? $some[0]->id : 0,
            'models' => $all->where('maker', $brands->firstWhere('id', $brand)['n'] ?? null)->map(fn ($m) => ['id' => $m->id, 'n' => $m->model])->values(), 'cats' => Kinds::on($shop) ? array_map(fn ($n, $c) => ['n' => $n, 'subs' => [...$c['start'], ...$c['more'], ...$c['tablet']]], array_keys(Kinds::usual()), Kinds::usual()) : array_map(fn ($c) => ['n' => $c[0], 'subs' => $c[2]], config('ra_price_page.accessories')),
            'cat' => RaRepairPriceSheetController::text($r, 'cat'), 'sub' => RaRepairPriceSheetController::text($r, 'sub'), 'checked' => Suggest::checkedOn(), 'search' => \App\Services\Prices\RaPriceSearch::state($shop, A::TAB)], 'back' => route('ra.prices.accessories', array_filter(['brand' => $brand]))]);
    }

    /** The brand and models asked for: no models means every model. */
    private function who(Request $r, $all): array
    {
        $one = $all->firstWhere('id', (int) $r->input('model'));
        $of = $one ?? $all->firstWhere('brand_id', (int) $r->input('brand'));
        return [$of ? (int) $all->firstWhere('maker', $of->maker)->brand_id : 0, $one ? collect([$one]) : ($of ? $all->where('maker', $of->maker)->values() : collect())];
    }

    public function saveFind(Request $r)
    {
        $shop = $this->shop($r); abort_unless(Find::ready(), 404);
        $d = $r->validate(['on' => 'present|array|max:300', 'on.*' => 'string|max:200', 'off' => 'present|array|max:300', 'off.*' => 'string|max:200', 'brand' => 'nullable|integer', 'model' => 'nullable|integer']);
        [, $some] = $this->who($r, Models::models($shop));
        if ((!empty($d['model']) || !empty($d['brand'])) && $some->isEmpty()) throw \Illuminate\Validation\ValidationException::withMessages(['model' => 'That model is not in your catalogue any more. Refresh the page.']);
        return response()->json(Find::save($shop, (int) $r->user()->id, array_fill_keys($d['off'], false) + array_fill_keys($d['on'], true), $some->pluck('id')->map(fn ($i) => (int) $i)->all()));
    }

    public function fill(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['level' => 'required|in:low,medium,high', 'go' => 'required|boolean', 'add' => 'nullable|string|max:60', 'cat' => 'required_without:add|nullable|integer', 'sub' => 'nullable|integer', 'brand' => 'nullable|integer', 'model' => 'nullable|integer']);
        if (!empty($d['add'])) {
            abort_unless(Kinds::on($shop) && in_array($d['add'], Types::canAdd(A::categories($shop)), true), 422);
            $m = A::suggested($shop, A::lines('any', [], [], [], Types::fresh($d['add']), true), collect()); $n = count(array_filter($m, fn ($p) => $p[['low' => 0, 'medium' => 1, 'high' => 2][$d['level']]]));
            if (!$d['go'] || !$n) return response()->json(['count' => $n]);
            $d['cat'] = Types::make($shop, $d['add']);
        }
        $cat = A::categories($shop)[(int) $d['cat']] ?? throw \Illuminate\Validation\ValidationException::withMessages(['cat' => 'That category is not on the page any more. Refresh the page.']);
        $all = Models::models($shop);
        $some = !empty($d['model']) ? $all->where('id', (int) $d['model'])->values() : $all->where('brand_id', (int) ($d['brand'] ?? 0))->values();
        return response()->json((!empty($d['add']) ? ['cat' => $cat['id']] : []) + ['count' => A::fill($shop, (int) $r->user()->id, [$cat], (int) ($d['sub'] ?? 0), $some, $d['level'], (bool) $d['go'])]);
    }

    public function cell(Request $r)
    {
        $shop = $this->shop($r);
        $at = $r->validate(['ids' => 'nullable|array|max:50', 'ids.*' => 'integer|min:1', 'c' => 'required_without_all:ids,place|nullable|integer|min:1', 'place' => 'nullable|string|max:130', 'r' => 'nullable|string|max:120', 'new' => 'nullable|boolean']);
        $do = $r->validate(['price' => 'sometimes|nullable|string|max:12', 'quote' => 'sometimes|boolean', 'hidden' => 'sometimes|boolean', 'checked' => 'sometimes|boolean']);
        $now = A::change($shop, (int) $r->user()->id, $at, $do);
        // The first price of a category or type the shop did not have: the page opens it.
        $c = !empty($at['place']) && $now ? (int) (reset($now)['c'] ?? 0) : 0;
        return response()->json(['items' => (object) $now, 'waiting' => A::waiting($shop)] + ($c ? ['cat' => A::roots(A::categories($shop))[$c] ?? $c] : []));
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
        $d = $r->validate(['name' => 'required|string|max:180', 'c' => 'required|integer|min:1', 'plug' => 'nullable|string|max:40', 'row' => 'nullable|string|max:60', 'col' => 'nullable|string|max:60', 'models' => 'nullable|string|max:20000|regex:/^[\d,]*$/D']);
        if (array_key_exists('models', $d)) $d['models'] = array_filter(explode(',', (string) $d['models']), 'strlen');
        if ($r->has('plug')) $d['plug'] = (string) $r->input('plug');
        foreach (['row', 'col'] as $k) if ($r->has($k)) $d[$k] = (string) $r->input($k);
        A::saveItem($shop, (int) $r->user()->id, $id, $d);
        return response()->json(['ok' => true]);
    }

    /** Ticks, names or renames one type, or one column of the cable and charger tables. */
    public function type(Request $r)
    {
        $shop = $this->shop($r); abort_unless(Kinds::on($shop), 404);
        Types::save($shop, (int) $r->user()->id, $r->validate(['cat' => 'required|integer|min:1', 'sub' => 'nullable|integer|min:1', 'id' => 'nullable|string|max:60', 'name' => 'nullable|string|max:60', 'on' => 'required|boolean', 'tablets' => 'nullable|boolean']));
        return response()->json(['ok' => true]);
    }

    /** Sort a mixed list: the page to check first. */
    public function sorting(Request $r)
    {
        $shop = $this->shop($r); abort_unless(Kinds::on($shop), 404);
        return response()->view('ra.prices.sort', ['data' => Sort::page($shop), 'models' => Models::models($shop)->map(fn ($m) => ['id' => $m->id, 'n' => $m->model, 'b' => $m->maker])->values()])->header('Cache-Control', 'no-store');
    }

    public function sort(Request $r)
    {
        $shop = $this->shop($r); abort_unless(Kinds::on($shop), 404);
        $d = $r->validate(['mark' => 'required|string|size:64', 'answers' => 'present|array|max:5000', 'answers.*.c' => 'nullable|string|max:60', 'answers.*.v' => 'nullable|string|max:130']);
        $n = Sort::go($shop, (int) $r->user()->id, $d['mark'], $d['answers']);
        $r->session()->flash('message', $n === 1 ? '1 item is sorted. Your prices stayed the same.' : "$n items are sorted. Your prices stayed the same.");
        return response()->json(['sorted' => $n]);
    }

    public function unsort(Request $r)
    {
        $shop = $this->shop($r); abort_unless(Kinds::on($shop), 404);
        $x = Sort::undo($shop, (int) $r->user()->id, (int) $r->validate(['id' => 'required|integer|min:1'])['id']);
        return redirect()->route('ra.prices.accessories')->with('message', ($x['back'] === 1 ? '1 item is' : "{$x['back']} items are").' back where '.($x['back'] === 1 ? 'it was' : 'they were').'.'.($x['kept'] ? " {$x['kept']} you moved yourself stayed where you put ".($x['kept'] === 1 ? 'it' : 'them').'.' : ''));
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
