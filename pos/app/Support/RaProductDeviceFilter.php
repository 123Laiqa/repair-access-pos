<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 19 Dec call: filter Products, Inventory and Bulk edit by brand, device type and model, in that order (as SPT
 * shows brand first). A product belongs to a model through its catalogue details (ra_catalog_product_details.device_id).
 * Shop-scoped throughout; unknown or foreign ids simply match nothing.
 */
class RaProductDeviceFilter
{
    public static function available(): bool
    {
        return Schema::hasTable('ra_catalog_product_details') && Schema::hasTable('ra_catalog_devices');
    }

    /** @return array{brand: string, type: int, model: int} */
    public static function chosen(Request $r): array
    {
        return ['brand' => mb_substr(trim((string) $r->query('brand', '')), 0, 100), 'type' => max(0, (int) $r->query('type')), 'model' => max(0, (int) $r->query('model'))];
    }

    public static function active(Request $r): bool
    {
        $c = self::chosen($r);
        return $c['brand'] !== '' || $c['type'] > 0 || $c['model'] > 0;
    }

    /** Options for the three selects, with ids the page script uses to narrow types and models to the chosen brand. */
    public static function options(int $shop): array
    {
        if (!self::available()) return ['brands' => [], 'types' => [], 'models' => []];
        $models = DB::table('ra_catalog_devices as d')->leftJoin('ra_device_types as t', fn ($j) => $j->on('t.id', '=', 'd.device_type_id')->where('t.ra_shop_id', $shop))
            ->where('d.ra_shop_id', $shop)->whereExists(fn ($e) => $e->from('ra_catalog_product_details as x')->whereColumn('x.device_id', 'd.id')->where('x.ra_shop_id', $shop))
            ->orderByRaw(RaBrandOrder::sql('d.brand'))->orderBy('d.brand')->orderBy('d.model')->get(['d.id', 'd.brand', 'd.model', 'd.device_type_id', DB::raw('COALESCE(t.name, d.device_type) as type_name')]);
        $types = [];
        foreach ($models as $m) if ($m->device_type_id) $types[(int) $m->device_type_id] = (string) $m->type_name;
        asort($types, SORT_NATURAL | SORT_FLAG_CASE);
        return [
            'brands' => RaBrandOrder::sort($models->pluck('brand')->filter()->unique())->all(),
            'types' => $types,
            'models' => $models->map(fn ($m) => ['id' => (int) $m->id, 'name' => (string) $m->model, 'brand' => (string) $m->brand, 'type' => (int) $m->device_type_id])->values()->all(),
        ];
    }

    /** Narrows a query to products of the chosen brand, device type and model. $column is the product id column. */
    public static function apply($query, int $shop, Request $r, string $column = 'id')
    {
        if (!self::available() || !self::active($r)) return $query;
        $c = self::chosen($r);
        return $query->whereIn($column, function ($s) use ($shop, $c) {
            $s->from('ra_catalog_product_details as x')->join('ra_catalog_devices as d', 'd.id', '=', 'x.device_id')
                ->where('x.ra_shop_id', $shop)->where('d.ra_shop_id', $shop)
                ->when($c['brand'] !== '', fn ($w) => $w->where('d.brand', $c['brand']))
                ->when($c['type'] > 0, fn ($w) => $w->where('d.device_type_id', $c['type']))
                ->when($c['model'] > 0, fn ($w) => $w->where('d.id', $c['model']))
                ->select('x.product_id');
        });
    }
}
