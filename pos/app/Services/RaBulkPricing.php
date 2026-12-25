<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Change many product prices at once by a percentage.
 *
 * Example: set the trade price of every Apple phone to the retail price -20%, or the app price of a
 * whole category to the website price +5%. Products can be narrowed by device type, brand, model and category.
 */
final class RaBulkPricing
{
    /** Price name => column. "web" and "app" fall back to the next price when not set. */
    public const PRICES = ['retail' => 'price_pence', 'trade' => 'trade_price_pence', 'web' => 'website_price_pence', 'app' => 'app_price_pence'];
    public const BASES = ['retail', 'trade', 'web', 'app', 'cost'];

    public function filters(int $shop): array
    {
        $types = DB::table('ra_device_types')->where('ra_shop_id', $shop)->orderBy('name')->get(['id', 'name']);
        $brands = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->orderByRaw(\App\Support\RaBrandOrder::sql('name'))->orderBy('name')->get(['id', 'name', 'device_type_id']);
        $models = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)->orderBy('model')->get(['id', 'model', 'device_type_id', 'device_brand_id']);
        $categories = DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->orderBy('name')->get(['id', 'name', 'channel']);
        return compact('types', 'brands', 'models', 'categories');
    }

    /** Products of the shop matching the filters. */
    private function query(int $shop, array $f)
    {
        $q = DB::table('ra_products as p')->where('p.ra_shop_id', $shop)
            ->leftJoin('ra_catalog_product_details as d', function ($j) {
                $j->on('d.product_id', '=', 'p.id')->on('d.ra_shop_id', '=', 'p.ra_shop_id');
            })
            ->leftJoin('ra_catalog_devices as m', function ($j) {
                $j->on('m.id', '=', 'd.device_id')->on('m.ra_shop_id', '=', 'p.ra_shop_id');
            })
            ->where('p.sku', '!=', 'RA-REPAIR-SERVICE')->where('p.sku', 'not like', 'RA-TILL-%');
        if (!empty($f['device_type_id'])) $q->where('m.device_type_id', (int) $f['device_type_id']);
        if (!empty($f['brand_id'])) $q->where('m.device_brand_id', (int) $f['brand_id']);
        if (!empty($f['model_id'])) $q->where('m.id', (int) $f['model_id']);
        if (!empty($f['category_id'])) $q->where('d.category_id', (int) $f['category_id']);
        if (!empty($f['active_only'])) $q->where('p.is_active', 1);
        return $q;
    }

    private function base(object $p, string $base): ?int
    {
        $value = match ($base) {
            'retail' => $p->price_pence,
            'trade' => $p->trade_price_pence,
            'web' => $p->website_price_pence ?? $p->price_pence,
            'app' => $p->app_price_pence ?? $p->website_price_pence ?? $p->price_pence,
            'cost' => $p->cost_pence,
        };
        return $value === null || (int) $value <= 0 ? null : (int) $value;
    }

    public static function round(int $pence, string $mode): int
    {
        $pence = max(1, $pence);
        return match ($mode) {
            'pound' => max(100, (int) (round($pence / 100) * 100)),
            '99' => max(99, (int) (ceil(($pence + 1) / 100) * 100) - 1),
            default => $pence,
        };
    }

    private function validated(array $input): array
    {
        $target = $input['target'] ?? null;
        $base = $input['base'] ?? null;
        $percent = $input['percent'] ?? null;
        if (!isset(self::PRICES[$target])) throw ValidationException::withMessages(['target' => 'Choose which price to change.']);
        if (!in_array($base, self::BASES, true)) throw ValidationException::withMessages(['base' => 'Choose which price to start from.']);
        if (!is_numeric($percent) || (float) $percent < -90 || (float) $percent > 500) {
            throw ValidationException::withMessages(['percent' => 'Enter a percentage between -90 and 500.']);
        }
        if ($target === $base && (float) $percent === 0.0) throw ValidationException::withMessages(['percent' => 'This change would not alter any price.']);
        if (!Schema::hasColumn('ra_products', self::PRICES[$target])) throw ValidationException::withMessages(['target' => 'This price is not available yet.']);
        $rounding = in_array($input['rounding'] ?? 'none', ['none', 'pound', '99'], true) ? ($input['rounding'] ?? 'none') : 'none';
        return [$target, $base, (float) $percent, $rounding];
    }

    /** Rows that would change: product, current target price, new price. */
    public function preview(int $shop, array $input, int $limit = 0): array
    {
        [$target, $base, $percent, $rounding] = $this->validated($input);
        $column = self::PRICES[$target];
        $rows = [];
        foreach ($this->query($shop, $input)->orderBy('p.name')->get(['p.*']) as $p) {
            $from = $this->base($p, $base);
            if ($from === null) continue;
            $new = self::round((int) round($from * (1 + $percent / 100)), $rounding);
            $rows[] = ['id' => (int) $p->id, 'name' => $p->name, 'sku' => $p->sku, 'current' => $p->{$column} === null ? null : (int) $p->{$column}, 'new' => $new];
        }
        return $limit > 0 ? array_slice($rows, 0, $limit) + ['_total' => count($rows)] : $rows;
    }

    public function apply(int $shop, int $actor, array $input): int
    {
        [$target, $base, $percent, $rounding] = $this->validated($input);
        $column = self::PRICES[$target];
        return DB::transaction(function () use ($shop, $actor, $input, $target, $base, $percent, $rounding, $column) {
            $changed = 0;
            $ids = $this->query($shop, $input)->pluck('p.id');
            foreach (DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->lockForUpdate()->get() as $p) {
                $from = $this->base($p, $base);
                if ($from === null) continue;
                $new = self::round((int) round($from * (1 + $percent / 100)), $rounding);
                if ((int) ($p->{$column} ?? -1) === $new) continue;
                DB::table('ra_products')->where('id', $p->id)->where('ra_shop_id', $shop)->update([$column => $new, 'updated_at' => now()]);
                $changed++;
            }
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'product.bulk_price',
                'details' => json_encode(['target' => $target, 'base' => $base, 'percent' => $percent, 'rounding' => $rounding, 'changed' => $changed,
                    'filters' => array_intersect_key($input, array_flip(['device_type_id', 'brand_id', 'model_id', 'category_id', 'active_only']))]),
                'created_at' => now(), 'updated_at' => now()]);
            return $changed;
        });
    }
}
