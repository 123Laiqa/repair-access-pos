<?php

namespace App\Http\Controllers;

use App\Services\RaStockCount;
use App\Services\Spt\RaSptDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Price grid: one brand and device type at a time, models down the left, parts across the top, a price (till price,
 * any price list) or the stock in each cell. A click on a cell edits it; Enter saves. Products are tied to models by
 * ra_catalog_product_details.device_id (as the SPT copy and the catalogue set them).
 */
class RaPriceGridController extends Controller
{
    public static function allowed($u): bool
    {
        if (!$u || $u->ra_status !== 'active' || !in_array($u->ra_role, ['owner', 'manager'], true)) return false;
        if (!Schema::hasTable('ra_catalog_product_details')) return false;
        return (bool) config('ra_spt.price_grid_all_shops')
            || (RaSptDashboard::enabled() && in_array((int) $u->ra_shop_id, config('ra_spt.shop_ids', []), true));
    }

    private function shop(Request $r): int
    {
        abort_unless(self::allowed($r->user()), 404);
        return (int) $r->user()->ra_shop_id;
    }

    /** "iPhone 15 Pro Screen" on model "iPhone 15 Pro" -> "Screen". */
    public static function partName(string $product, string $model, ?string $category): string
    {
        $part = trim(preg_replace('/\s+/', ' ', str_ireplace($model, '', $product)), " -–|,/");
        return $part !== '' ? mb_substr($part, 0, 60) : (trim((string) $category) !== '' ? ucfirst((string) $category) : 'Item');
    }

    /**
     * Same order as SPT admin: pick a brand, then one of its devices (iPhone, iPad, MacBook...). Only that device's
     * models are shown, never every Apple model mixed together. Brands with the same name under different device
     * types count as one brand here. Shared by the parts, repair and device price grids.
     */
    public static function deviceFilter(Request $r, int $shop): array
    {
        $brandRows = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->orderByRaw(\App\Support\RaBrandOrder::sql('name'))->orderBy('name')->get(['id', 'name']);
        $brands = $brandRows->groupBy(fn ($b) => mb_strtolower(trim($b->name)))->map(fn ($g) => $g->first()->name);
        $brandKey = mb_strtolower(trim((string) $r->query('brand', '')));
        if (!$brands->has($brandKey)) $brandKey = (string) $brands->keys()->first();
        $brand = $brands[$brandKey] ?? '';
        $brandIds = $brandRows->filter(fn ($b) => mb_strtolower(trim($b->name)) === $brandKey)->pluck('id')->all();
        $hasSeries = Schema::hasTable('ra_device_series');
        $series = $hasSeries && $brandIds ? DB::table('ra_device_series')->where('ra_shop_id', $shop)->whereIn('device_brand_id', $brandIds)
            ->whereExists(fn ($e) => $e->from('ra_catalog_devices as c')->whereColumn('c.series_id', 'ra_device_series.id'))
            ->orderBy('name')->get(['id', 'name'])->groupBy(fn ($x) => mb_strtolower(trim($x->name)))->map(fn ($g) => ['name' => $g->first()->name, 'ids' => $g->pluck('id')->all()]) : collect();
        $noSeries = $brandIds && DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->whereIn('device_brand_id', $brandIds)->whereNull('series_id')->exists();
        if ($noSeries && $series->isNotEmpty()) $series['__other'] = ['name' => 'Other '.$brand, 'ids' => []];
        $seriesKey = mb_strtolower(trim((string) $r->query('device', '')));
        if (!$series->has($seriesKey)) $seriesKey = (string) $series->keys()->first();
        $seriesIds = $series[$seriesKey]['ids'] ?? [];
        return compact('brands', 'brandKey', 'brand', 'brandIds', 'series', 'seriesKey', 'seriesIds');
    }

    /** Models for the chosen brand and device, with an optional name search. */
    public static function modelQuery(int $shop, array $f, string $q = '')
    {
        return DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->whereIn('device_brand_id', $f['brandIds'] ?: [0])
            ->when($f['series']->isNotEmpty(), fn ($w) => $f['seriesKey'] === '__other' ? $w->whereNull('series_id') : $w->whereIn('series_id', $f['seriesIds'] ?: [0]))
            ->when($q !== '', fn ($w) => $w->where('model', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%'));
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        extract(self::deviceFilter($r, $shop));
        $types = collect($brands);
        $lists = Schema::hasTable('ra_price_lists') ? DB::table('ra_price_lists')->where('ra_shop_id', $shop)->where('active', true)->orderBy('name')->pluck('name', 'id') : collect();
        $mode = (string) $r->query('show', 'till');
        if (!($mode === 'till' || $mode === 'stock' || (str_starts_with($mode, 'list:') && $lists->has((int) substr($mode, 5))))) $mode = 'till';
        $q = mb_substr(trim((string) $r->query('q', '')), 0, 60);
        $empty = $r->boolean('empty') && $mode !== 'stock';
        $zeroTill = (int) DB::table('ra_products')->where('ra_shop_id', $shop)->where('price_pence', 0)->count();

        $models = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->whereIn('device_brand_id', $brandIds ?: [0])
            ->when($series->isNotEmpty(), fn ($w) => $seriesKey === '__other' ? $w->whereNull('series_id') : $w->whereIn('series_id', $seriesIds ?: [0]))
            ->when($q !== '', fn ($w) => $w->where('model', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%'))
            ->when($empty, fn ($w) => $w->whereIn('id', DB::table('ra_catalog_product_details as d')->join('ra_products as p', 'p.id', '=', 'd.product_id')->where('p.ra_shop_id', $shop)
                ->when($mode === 'till', fn ($x) => $x->where('p.price_pence', 0))
                ->when(str_starts_with($mode, 'list:'), fn ($x) => $x->whereNotExists(fn ($n) => $n->from('ra_price_list_items as i')->whereColumn('i.ra_product_id', 'p.id')->where('i.price_list_id', (int) substr($mode, 5))->where('i.price_pence', '>', 0)))
                ->select('d.device_id')))
            ->orderByDesc('id')->paginate(40, ['id', 'model'])->withQueryString();
        $ids = collect($models->items())->pluck('id');
        $products = $ids->isEmpty() ? collect() : DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')
            ->where('p.ra_shop_id', $shop)->whereIn('d.device_id', $ids)->get(['p.id', 'p.name', 'p.sku', 'p.category', 'p.price_pence', 'p.is_active', 'd.device_id']);
        $values = [];
        if ($mode === 'stock') {
            $values = DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $products->pluck('id'))->groupBy('ra_product_id')
                ->selectRaw('ra_product_id, SUM(quantity) as q')->pluck('q', 'ra_product_id')->map(fn ($v) => (int) $v)->all();
        } elseif (str_starts_with($mode, 'list:')) {
            $values = DB::table('ra_price_list_items')->where('price_list_id', (int) substr($mode, 5))->whereIn('ra_product_id', $products->pluck('id'))->pluck('price_pence', 'ra_product_id')->all();
        } else {
            $values = $products->pluck('price_pence', 'id')->all();
        }
        $modelName = collect($models->items())->pluck('model', 'id');
        $grid = []; $parts = [];
        foreach ($products as $p) {
            $part = self::partName($p->name, (string) ($modelName[$p->device_id] ?? ''), $p->category);
            $key = $part; $n = 2;
            while (isset($grid[$p->device_id][$key])) $key = $part.' ('.$n++.')';
            $grid[$p->device_id][$key] = ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'value' => $values[$p->id] ?? null, 'active' => (bool) $p->is_active];
            $parts[$key] = ($parts[$key] ?? 0) + 1;
        }
        arsort($parts);
        return view('ra.price-grid', compact('types', 'brands', 'brandKey', 'brand', 'series', 'seriesKey', 'lists', 'mode', 'q', 'models', 'grid', 'empty', 'zeroTill') + ['parts' => array_keys($parts),
            'sptLinked' => \App\Services\Spt\RaSptSync::enabled() && in_array((int) $shop, config('ra_spt.shop_ids', []), true)
                ? DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', 'spt')->where('kind', 'model')->whereIn('local_id', $ids)->pluck('local_id')->flip()->all() : [],
            'sync' => \App\Services\Spt\RaSptSync::enabled() && in_array((int) $shop, config('ra_spt.shop_ids', []), true)]);
    }

    public function cell(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['product_id' => 'required|integer|min:1', 'mode' => ['required', 'string', 'max:20', 'regex:/^(till|stock|list:\d{1,10})$/'], 'value' => 'nullable|string|max:12']);
        $product = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $d['product_id'])->first(['id', 'sku']);
        abort_unless($product, 404);
        $raw = trim((string) ($d['value'] ?? ''));
        $user = (int) $r->user()->id;
        if ($d['mode'] === 'stock') {
            if (!preg_match('/^\d{1,6}$/', $raw)) return response()->json(['ok' => false, 'message' => 'Enter a whole number of units.'], 422);
            $branch = (int) DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->orderBy('id')->value('id');
            $now = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_product_id', $product->id)->sum('quantity');
            $change = (int) $raw - $now;
            if ($change !== 0) {
                try { RaStockCount::adjust($shop, $branch, $user, ['product_id' => (int) $product->id, 'change' => $change, 'reason' => 'price_grid']); }
                catch (ValidationException $e) { return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first()], 422); }
            }
            return response()->json(['ok' => true, 'display' => (string) (int) $raw]);
        }
        if ($raw === '' && str_starts_with($d['mode'], 'list:')) {
            DB::table('ra_price_list_items')->where('price_list_id', (int) substr($d['mode'], 5))->where('ra_shop_id', $shop)->where('ra_product_id', $product->id)->delete();
            $this->audit($shop, $user, $product->id, $d['mode'], null);
            return response()->json(['ok' => true, 'display' => '']);
        }
        if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', ltrim($raw, '£'))) return response()->json(['ok' => false, 'message' => 'Enter a price like 49.99.'], 422);
        $pence = (int) round((float) ltrim($raw, '£') * 100);
        if ($d['mode'] === 'till') {
            DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $product->id)->update(['price_pence' => $pence, 'updated_at' => now()]);
        } else {
            $list = (int) substr($d['mode'], 5);
            abort_unless(DB::table('ra_price_lists')->where('ra_shop_id', $shop)->where('id', $list)->exists(), 404);
            DB::table('ra_price_list_items')->updateOrInsert(['price_list_id' => $list, 'ra_product_id' => $product->id], ['ra_shop_id' => $shop, 'price_pence' => $pence, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->audit($shop, $user, $product->id, $d['mode'], $pence);
        return response()->json(['ok' => true, 'display' => number_format($pence / 100, 2)]);
    }

    /** Adds a part for one model from the grid. In the POS only, unless "Also add to SPT" is ticked (SPT then tells app users about the new product). */
    public function add(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['device_id' => 'required|integer|min:1', 'part' => 'required|string|min:2|max:60', 'sku' => 'required|string|max:100|regex:/^[A-Za-z0-9._\/-]+$/',
            'category' => 'required|in:Display,Parts', 'price' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'], 'stock' => 'nullable|integer|min:0|max:100000', 'to_spt' => 'nullable|in:1']);
        $model = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $d['device_id'])->first(['id', 'model', 'brand']);
        abort_unless($model, 404);
        $sku = trim($d['sku']);
        if (DB::table('ra_products')->where('ra_shop_id', $shop)->whereRaw('LOWER(sku) = ?', [mb_strtolower($sku)])->exists()) return back()->withInput()->with('error', 'That SKU is already used in this shop.');
        $name = mb_substr($model->model.' '.trim($d['part']), 0, 180);
        $user = (int) $r->user()->id;
        $branch = (int) DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->orderBy('id')->value('id');
        $stock = (int) ($d['stock'] ?? 0);
        $id = DB::transaction(function () use ($shop, $model, $sku, $name, $d, $user, $branch, $stock) {
            $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'category' => $d['category'], 'barcode' => null,
                'price_pence' => (int) round((float) ($d['price'] ?? 0) * 100), 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => false,
                'created_at' => now(), 'updated_at' => now()] + (Schema::hasColumn('ra_products', 'product_line') ? ['product_line' => 'part'] : []));
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'category_id' => null, 'device_id' => $model->id, 'channel' => 'parts',
                'brand' => mb_substr((string) $model->brand, 0, 100), 'created_at' => now(), 'updated_at' => now()]);
            if ($branch) {
                DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
                if ($stock > 0) RaStockCount::adjust($shop, $branch, $user, ['product_id' => $id, 'change' => $stock, 'reason' => 'price_grid_new']);
            }
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => 'price_grid.product_added', 'details' => json_encode(['product_id' => $id]), 'created_at' => now(), 'updated_at' => now()]);
            return $id;
        });
        $msg = 'Added '.$name.' to the POS.';
        if (($d['to_spt'] ?? null) === '1') {
            [$ok, $why] = $this->addToSpt($shop, $id, (int) $model->id, $name, $sku, $d['category'], $stock);
            $msg .= $ok ? ' Also added to SPT.' : ' Not added to SPT: '.$why;
        }
        return back()->with('message', $msg);
    }

    private function addToSpt(int $shop, int $productId, int $modelId, string $name, string $sku, string $category, int $stock): array
    {
        if (!\App\Services\Spt\RaSptSync::enabled() || !in_array($shop, config('ra_spt.shop_ids', []), true)) return [false, 'the SPT sync is off.'];
        $sptModel = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', 'spt')->where('kind', 'model')->where('local_id', $modelId)->value('source_id');
        if (!$sptModel) return [false, 'this model is not linked to SPT.'];
        $spt = app(RaSptDashboard::class);
        try {
            $m = $spt->fresh("/models/$sptModel"); $m = is_array($m['data'] ?? null) ? $m['data'] : $m;
            if (!is_array($m) || !isset($m['_id'])) $m = collect($spt->all('/models'))->firstWhere('_id', $sptModel);
            $brand = is_array($m['brand'] ?? null) ? ($m['brand']['_id'] ?? null) : ($m['brand'] ?? null);
            $device = is_array($m['device'] ?? null) ? ($m['device']['_id'] ?? null) : ($m['device'] ?? null);
            if (!is_string($brand) || !is_string($device)) return [false, 'SPT did not send the model details.'];
            $res = $spt->call('POST', '/products', ['name' => $name, 'sku' => $sku, 'brand' => $brand, 'device' => $device, 'model' => $sptModel, 'category' => $category, 'stock' => $stock, 'isActive' => true]);
            $new = $res->json('data._id');
            if (!$res->successful() || !is_string($new)) return [false, is_string($res->json('message')) ? 'SPT said: '.mb_substr($res->json('message'), 0, 120) : 'SPT did not accept it.'];
        } catch (\Throwable) { return [false, 'SPT did not answer.']; }
        DB::table('ra_switch_links')->insert(['ra_shop_id' => $shop, 'source_system' => 'spt', 'kind' => 'product', 'source_id' => $new, 'local_id' => $productId, 'created_at' => now(), 'updated_at' => now()]);
        $p = DB::table('ra_products')->where('id', $productId)->first(['name', 'sku', 'is_active']);
        $lists = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', 'spt')->where('kind', 'price_list')->pluck('source_id')->all();
        DB::table('ra_spt_sync_state')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_product_id' => $productId, 'spt_id' => $new, 'stock' => $stock,
            'fields' => json_encode(['name' => $p->name, 'sku' => $p->sku, 'active' => (bool) $p->is_active]), 'prices' => json_encode(array_fill_keys($lists, null)), 'status' => 'ok', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        return [true, ''];
    }

    /** Fills till prices that are £0.00 from one price list (only products that have a price in that list). */
    public function fill(Request $r)
    {
        $shop = $this->shop($r);
        abort_unless($r->user()->ra_role === 'owner', 403);
        $d = $r->validate(['list_id' => 'required|integer|min:1', 'confirm' => 'required|in:1']);
        abort_unless(DB::table('ra_price_lists')->where('ra_shop_id', $shop)->where('id', $d['list_id'])->exists(), 404);
        $rows = DB::table('ra_products as p')->join('ra_price_list_items as i', fn ($j) => $j->on('i.ra_product_id', '=', 'p.id')->where('i.price_list_id', (int) $d['list_id']))
            ->where('p.ra_shop_id', $shop)->where('p.price_pence', 0)->where('i.price_pence', '>', 0)->pluck('i.price_pence', 'p.id');
        DB::transaction(function () use ($rows, $shop) {
            foreach ($rows as $id => $pence) DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->where('price_pence', 0)->update(['price_pence' => (int) $pence, 'updated_at' => now()]);
        });
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $r->user()->id, 'action' => 'price_grid.filled', 'details' => json_encode(['list_id' => (int) $d['list_id'], 'count' => $rows->count()]), 'created_at' => now(), 'updated_at' => now()]);
        $left = (int) DB::table('ra_products')->where('ra_shop_id', $shop)->where('price_pence', 0)->count();
        return back()->with('message', 'Filled '.$rows->count().' till prices from that price list. '.$left.' products still have a £0.00 till price.');
    }

    private function audit(int $shop, int $user, int $product, string $mode, ?int $pence): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => 'price_grid.changed',
            'details' => json_encode(['product_id' => $product, 'what' => $mode, 'price_pence' => $pence]), 'created_at' => now(), 'updated_at' => now()]);
    }
}
