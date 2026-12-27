<?php

namespace App\Http\Controllers;

use App\Services\DevicePrices\RaDevicePriceSheet as Devices;
use App\Services\Prices\{RaPriceGrades as Grades, RaPricePage as Page};
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use App\Support\RaBrandOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Route};

/** One price page (owner's design, 26 Dec 2026): Repairs, Buy and Sell, a check before going live, and the words for each grade. */
class RaPricePageController extends Controller
{
    private function shop(Request $r, bool $owner = false): int
    {
        $u = $r->user();
        abort_unless(RaDevicePriceGridController::allowed($u) && Grades::on((int) $u->ra_shop_id) && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 404);
        abort_if($owner && $u->ra_role !== 'owner', 403, 'Only the owner can change these names and words.');
        Grades::splitShop((int) $u->ra_shop_id);
        return (int) $u->ra_shop_id;
    }

    /** The earlier price screens lead here for a shop on this page. */
    public static function moved(Request $r, string $tab): ?\Illuminate\Http\RedirectResponse
    {
        if (!Grades::on((int) $r->user()->ra_shop_id)) return null;
        $q = RaRepairPriceSheetController::text($r, 'q');
        return redirect()->route('ra.prices', ['tab' => $tab] + ($q !== '' ? ['q' => $q] : []));
    }

    /** What the person asked to see: the models of one type and brand, one model, or a search. */
    private function pick(Request $r, Collection $all): array
    {
        $q = RaRepairPriceSheetController::text($r, 'q');
        $one = $all->firstWhere('id', (int) $r->input('model'));
        $brands = $all->unique('brand_id')->map(fn ($m) => ['id' => (int) $m->brand_id, 'type' => (int) $m->type_id, 'n' => $m->maker])->sortBy(fn ($b) => [RaBrandOrder::rank($b['n']), mb_strtolower($b['n'])])->values();
        // Phones first, then the shop's other device types.
        $kinds = array_flip(array_keys(Models::TYPES));
        $types = $all->unique('type_id')->map(fn ($m) => ['id' => (int) $m->type_id, 'n' => $m->type_name, 'k' => $all->where('type_id', $m->type_id)->min(fn ($x) => $kinds[$x->type])])->sortBy(fn ($t) => [$t['k'], mb_strtolower($t['n'])])->values();
        $brand = (int) ($one->brand_id ?? $r->input('brand'));
        $type = (int) ($one->type_id ?? $r->input('type'));
        if (!$one && $q !== '') $some = RaRepairPriceSheetController::search($all, $q);
        else {
            if (!$types->contains('id', $type)) $type = (int) ($brands->firstWhere('id', $brand)['type'] ?? $types[0]['id'] ?? 0);
            $here = $brands->where('type', $type)->values();
            if (!$here->contains('id', $brand)) $brand = (int) ($here[0]['id'] ?? 0);
            $some = $one ? collect([$one]) : $all->where('brand_id', $brand)->values();
        }
        return ['q' => $one ? '' : $q, 'type' => $type, 'brand' => $brand, 'one' => $one, 'some' => $some, 'types' => $types, 'brands' => $brands];
    }

    public function page(Request $r, string $tab = 'repairs')
    {
        $shop = $this->shop($r);
        $view = in_array($r->query('view'), ['table', 'suggested'], true) ? $r->query('view') : ($r->cookie('ra_prices_view') === 'suggested' ? 'suggested' : 'table');
        $all = Models::models($shop);
        $p = $this->pick($r, $all);
        $empty = $view === 'suggested' && $r->boolean('empty');
        $open = fn (array $c) => !$c['p'] && !$c['q'];
        $models = $p['some'];
        $rows = null; $trade = ['sellers' => [], 'prices' => [], 'one' => false];
        if ($empty) {
            $rows = [];
            foreach (Page::rows($shop, $tab, $models, true, null, null, $tab === 'repairs' ? Page::sold(Page::trade($shop, $tab, $models, $all)) : []) as $d => $some) {
                foreach ($some as $i => $x) { $some[$i]['cells'] = array_filter($x['cells'], $open); if (!$some[$i]['cells']) unset($some[$i]); }
                if ($some) $rows[$d] = array_values($some);
            }
            $models = $models->filter(fn ($m) => isset($rows[$m->id]))->values();
        }
        $per = max(1, (int) config("ra_price_page.per_page.$tab"));
        $n = max(1, min((int) $r->query('page', 1), (int) ceil($models->count() / $per) ?: 1));
        $shown = $models->forPage($n, $per)->values();
        if ($tab === 'repairs' || $view === 'suggested') $trade = Page::trade($shop, $tab, $shown, $all);
        $rows ??= Page::rows($shop, $tab, $shown, true, null, null, Page::sold($trade));
        $columns = $tab === 'repairs' ? array_map(fn ($k, $x) => ['k' => (string) $k, 'n' => $x, 'l' => $x], array_keys($c = Page::repairColumns($shop, array_intersect_key($rows, $shown->pluck('id', 'id')->all()), $shown)), $c)
            : array_map(fn ($k, $x) => ['k' => $k, 'n' => $x['label'], 'l' => $x['label']], array_keys($c = Page::columns($shop, $tab)), $c);
        // ?add[]=Name puts a repair on the page before it has a price (Eva, and the link from a booking).
        $asked = [];
        if ($tab === 'repairs') foreach (array_slice(array_filter((array) $r->query('add'), 'is_string'), 0, 10) as $x) {
            $x = mb_substr(trim(preg_replace('/\s+/u', ' ', $x) ?? ''), 0, 80);
            $x = Page::knownRepair($shop, $x); // the shop's own name for it, not a second one
            if (mb_strlen($x) > 1) $asked[] = \App\Support\RaRepairServiceIdentity::key($x);
            if (mb_strlen($x) > 1 && !in_array($k = \App\Support\RaRepairServiceIdentity::key($x), array_column($columns, 'k'), true)) $columns[] = ['k' => $k, 'n' => $x, 'l' => $x];
        }
        // Screens stand together under one name. 't' is the type, 'tl' what its line is called, 'own' a repair the shop put on the page for every model.
        if ($tab === 'repairs') {
            $own = DB::table('ra_price_columns')->where('ra_shop_id', $shop)->whereIn('device_brand_id', $shown->pluck('brand_id')->unique()->all())->when(\Illuminate\Support\Facades\Schema::hasColumn('ra_price_columns', 'screen_type'), fn ($q) => $q->whereNull('screen_type'))->pluck('name')->mapWithKeys(fn ($x) => [\App\Support\RaRepairServiceIdentity::key($x) => 1])->all();
            $columns = array_map(function ($c) use ($shop, $shown, $own, $asked) {
                $screen = Models::kind($c['n']) === 'screen';
                $t = $screen ? Models::screenType($shop, (int) ($shown[0]->brand_id ?? 0), $c['n']) : '';
                return $c + ['kd' => Models::kind($c['n']), 'own' => isset($own[$c['k']]) || in_array($c['k'], $asked, true)] + ($screen ? ['t' => $t, 'tl' => \App\Services\RepairPrices\RaScreenTypes::label($t, $c['n'])] : []);
            }, $columns);
        }
        $data = ['tab' => $tab, 'view' => $view, 'q' => $p['q'], 'type' => $p['type'], 'brand' => $p['brand'], 'model' => $p['one']->id ?? 0, 'types' => $p['types'], 'brands' => $p['brands'],
            'models' => $all->where('brand_id', $p['brand'])->map(fn ($m) => ['id' => $m->id, 'n' => $m->model])->values(),
            'rows' => $shown->map(fn ($m) => ['id' => $m->id, 'n' => $m->model, 'rows' => array_map(fn ($x) => ['g' => $x['g'], 'gl' => Devices::size($x['g']), 'cells' => (object) $x['cells']], $rows[$m->id] ?? [])])->values(),
            'columns' => $columns, 'trade' => $view === 'suggested' ? $trade : ['sellers' => [], 'prices' => [], 'one' => false],
            'page' => $n, 'pages' => (int) ceil($models->count() / $per), 'empty' => $empty, 'waiting' => Page::waiting($shop)[$tab], 'fresh' => Page::fresh($shop, $tab), 'checked' => Page::checkedOn($tab), 'search' => \App\Services\Prices\RaPriceSearch::state($shop, $tab),
            'missing' => $tab === 'buy' ? Devices::others($shop) : 0];
        if ($r->expectsJson()) return response()->json($data)->header('Cache-Control', 'no-store')->withCookie(cookie('ra_prices_view', $view, 60 * 24 * 365));
        return response()->view('ra.prices.page', ['data' => $data, 'tab' => $tab, 'q' => $p['q'], 'owner' => $r->user()->ra_role === 'owner', 'drive' => RaRepairPriceSheetController::drive($r->user()),
            'manage' => Route::has('ra.catalog2.repairs') ? route('ra.catalog2.repairs') : null, 'accessories' => $this->accessories($r)])->withCookie(cookie('ra_prices_view', $view, 60 * 24 * 365));
    }

    private function accessories(Request $r): ?string
    {
        if (\App\Services\Prices\RaPriceAccessories::on((int) $r->user()->ra_shop_id)) return route('ra.prices.accessories', array_filter(['brand' => (int) $r->input('brand')]));
        if (\App\Services\AccessoryPrices\RaAccessoryPriceSheet::on((int) $r->user()->ra_shop_id)) return route('ra.grid.accessories');
        return Route::has('ra.accessory.manage') ? route('ra.accessory.manage') : null;
    }

    private function to(Request $r): array
    {
        return $r->validate(['d' => 'required|integer|min:1', 'r' => 'nullable|string|max:160', 'g' => 'nullable|integer|min:0|max:65535', 'key' => 'nullable|string|max:24', 'c' => 'nullable|string|max:80']);
    }

    /** One price, "Ask for quote", or Hide. It waits until the tab goes live. */
    public function cell(Request $r, string $tab)
    {
        $shop = $this->shop($r);
        $at = $this->to($r);
        $do = $r->validate(['price' => 'sometimes|nullable|string|max:12', 'quote' => 'sometimes|boolean', 'hidden' => 'sometimes|boolean', 'checked' => 'sometimes|boolean']);
        $c = Page::change($shop, (int) $r->user()->id, $tab, $at, $do);
        return response()->json(['cell' => $c, 'waiting' => Page::waiting($shop)[$tab]]);
    }

    public function fill(Request $r, string $tab)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['level' => 'required|in:low,medium,high', 'go' => 'required|boolean']);
        $p = $this->pick($r, Models::models($shop));
        return response()->json(['count' => Page::fill($shop, (int) $r->user()->id, $tab, $p['some'], $d['level'], (bool) $d['go'])]);
    }

    /** A new column, or a new name for one: a repair for one brand, or a grade or condition for everything. */
    public function column(Request $r, string $tab)
    {
        $shop = $this->shop($r, $tab !== 'repairs');
        $d = $r->validate(['key' => 'nullable|string|max:160', 'name' => 'required|string|max:80', 'brand' => 'nullable|integer|min:1', 'screen' => 'nullable|boolean']);
        $u = (int) $r->user()->id;
        if ($tab === 'repairs') isset($d['key']) ? Page::renameRepair($shop, $u, (int) ($d['brand'] ?? 0), $d['key'], $d['name']) : Page::addRepair($shop, $u, (int) ($d['brand'] ?? 0), $d['name'], (bool) ($d['screen'] ?? false));
        else isset($d['key']) ? Grades::rename($shop, $u, $d['key'], Grades::plain($d['name'])) : Grades::add($shop, $u, $tab, Grades::plain($d['name']));
        return response()->json(['ok' => true]);
    }

    /** The grades or conditions with the words customers read, for one type and brand. */
    public function grades(Request $r, string $tab)
    {
        $shop = $this->shop($r, true);
        abort_if($tab === 'repairs', 404);
        $words = Grades::words($shop, $tab, (int) $r->query('type'), (int) $r->query('brand'));
        return response()->json(['rows' => array_map(fn ($k, $c) => ['key' => $k, 'name' => $c['name'], 'words' => $words[$k], 'count' => Grades::count($shop, $c)], array_keys($c = Page::columns($shop, $tab)), $c)]);
    }

    public function saveGrades(Request $r, string $tab)
    {
        $shop = $this->shop($r, true);
        abort_if($tab === 'repairs', 404);
        $d = $r->validate(['type' => 'nullable|integer|min:0', 'brand' => 'nullable|integer|min:0', 'remove' => 'array|max:20', 'remove.*' => 'string|max:24', 'rows' => 'required|array|min:1|max:20', 'rows.*.key' => 'nullable|string|max:24', 'rows.*.name' => 'required|string|max:40', 'rows.*.words' => 'nullable|string|max:500']);
        $u = (int) $r->user()->id;
        DB::transaction(function () use ($shop, $u, $tab, $d) {
            $words = [];
            // New ones first, so the last old one can go.
            foreach ($d['rows'] as $x) if (!empty($x['key'])) { if (!in_array($x['key'], $d['remove'] ?? [], true)) { Grades::rename($shop, $u, $x['key'], Grades::plain($x['name'])); $words[$x['key']] = (string) ($x['words'] ?? ''); } }
            foreach ($d['rows'] as $x) if (empty($x['key'])) $words[Grades::add($shop, $u, $tab, Grades::plain($x['name']))] = (string) ($x['words'] ?? '');
            foreach ($d['remove'] ?? [] as $key) Grades::remove($shop, $u, $key);
            Grades::saveWords($shop, $u, $tab, (int) ($d['type'] ?? 0), (int) ($d['brand'] ?? 0), $words);
        });
        return response()->json(['ok' => true]);
    }

    // ---------------------------------------------------------------- the short check, then live

    public function check(Request $r, string $tab)
    {
        $shop = $this->shop($r);
        return view('ra.prices.live', ['tab' => $tab, 'title' => Page::TABS[$tab], 'x' => Page::check($shop, $tab), 'shopName' => DB::table('ra_shops')->where('id', $shop)->value('name'),
            'stock' => RaPriceStockController::on($r->user()) ? route('ra.price-stock', ['tab' => 'devices']) : (Route::has('ra.stock-wizard') ? route('ra.stock-wizard') : route('ra.inventory'))]);
    }

    public function live(Request $r, string $tab)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['after' => 'required|integer|min:0', 'start' => 'nullable|boolean']);
        $u = (int) $r->user()->id;
        $total = !empty($d['start']) ? Page::prepare($shop, $u, $tab) : null;
        return response()->json(Page::step($shop, $u, $tab, (int) $d['after']) + ['total' => $total]);
    }

    public function undo(Request $r, string $tab)
    {
        $n = Page::undo($this->shop($r), (int) $r->user()->id, $tab);
        return redirect()->route('ra.prices', ['tab' => $tab])->with('message', $n ? 'The changes that were waiting are gone. Your live prices stay as they were.' : 'There was nothing waiting.');
    }
}
