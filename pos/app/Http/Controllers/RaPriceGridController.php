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

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        $types = DB::table('ra_device_types')->where('ra_shop_id', $shop)->orderBy('name')->pluck('name', 'id');
        $type = (int) ($r->query('type') ?: $types->keys()->first());
        $brands = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('device_type_id', $type)->orderBy('name')->pluck('name', 'id');
        $brand = (int) ($r->query('brand') ?: $brands->keys()->first());
        if (!$brands->has($brand)) $brand = (int) $brands->keys()->first();
        $series = Schema::hasTable('ra_device_series') ? DB::table('ra_device_series')->where('ra_shop_id', $shop)->where('device_brand_id', $brand)->orderBy('name')->pluck('name', 'id') : collect();
        $seriesId = (int) $r->query('series');
        $lists = Schema::hasTable('ra_price_lists') ? DB::table('ra_price_lists')->where('ra_shop_id', $shop)->where('active', true)->orderBy('name')->pluck('name', 'id') : collect();
        $mode = (string) $r->query('show', 'till');
        if (!($mode === 'till' || $mode === 'stock' || (str_starts_with($mode, 'list:') && $lists->has((int) substr($mode, 5))))) $mode = 'till';
        $q = mb_substr(trim((string) $r->query('q', '')), 0, 60);

        $models = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('device_type_id', $type)->where('device_brand_id', $brand)
            ->when($seriesId, fn ($w) => $w->where('series_id', $seriesId))
            ->when($q !== '', fn ($w) => $w->where('model', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%'))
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
        return view('ra.price-grid', compact('types', 'type', 'brands', 'brand', 'series', 'seriesId', 'lists', 'mode', 'q', 'models', 'grid') + ['parts' => array_keys($parts),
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

    private function audit(int $shop, int $user, int $product, string $mode, ?int $pence): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => 'price_grid.changed',
            'details' => json_encode(['product_id' => $product, 'what' => $mode, 'price_pence' => $pence]), 'created_at' => now(), 'updated_at' => now()]);
    }
}
