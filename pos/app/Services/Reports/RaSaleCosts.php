<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps what each sold item cost the shop, so later cost changes never alter past profit.
 * Runs hourly and before each report, so every way of selling is covered. A sale more than two days old when it is
 * first seen gets today's cost and is marked as an estimate.
 */
final class RaSaleCosts
{
    public const REPAIR_SKU = 'RA-REPAIR-SERVICE'; // repair payments; their cost is the parts used

    public static function stamp(?int $shop = null, int $limit = 20000): int
    {
        if (!Schema::hasTable('ra_sale_line_costs')) return 0;
        $done = 0;
        while ($done < $limit) {
            $lines = DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->leftJoin('ra_products as p', 'p.id', '=', 'l.ra_product_id')
                ->leftJoin('ra_sale_line_costs as c', 'c.ra_sale_line_id', '=', 'l.id')->whereNull('c.ra_sale_line_id')
                ->when($shop, fn ($q) => $q->where('s.ra_shop_id', $shop))->orderBy('l.id')->limit(500)
                ->get(['l.id', 'l.ra_product_id', 'l.ra_serial_unit_id', 's.ra_shop_id', 's.created_at', 'p.cost_pence']);
            if ($lines->isEmpty()) break;
            $serial = self::serialCosts($lines->pluck('ra_serial_unit_id')->filter()->unique()->all());
            $old = CarbonImmutable::now()->subDays(2);
            DB::table('ra_sale_line_costs')->insertOrIgnore($lines->map(function ($l) use ($serial, $old) {
                $own = $serial[(int) $l->ra_serial_unit_id] ?? null;
                return ['ra_sale_line_id' => $l->id, 'unit_cost_pence' => max(0, (int) ($own ?? $l->cost_pence ?? 0)),
                    'estimated' => $own === null && CarbonImmutable::parse($l->created_at)->lt($old), 'created_at' => now()];
            })->all());
            $done += $lines->count();
        }
        return $done;
    }

    /** What this exact device cost: refurbishment total, else what the shop paid a customer for it, else its purchase order. */
    private static function serialCosts(array $units, bool $extras = true): array
    {
        if (!$units) return [];
        $out = [];
        $rows = DB::table('ra_goods_receipts as g')->join('ra_serial_units as u', fn ($j) => $j->on('u.serial', '=', 'g.serial')->on('u.ra_product_id', '=', 'g.ra_product_id')->on('u.ra_shop_id', '=', 'g.ra_shop_id'))
            ->whereIn('u.id', $units)->whereNotNull('g.unit_cost_pence')->orderBy('g.id')->get(['u.id', 'g.unit_cost_pence as p']);
        $rows = $rows->concat(DB::table('ra_catalog_buy_intakes')->whereIn('serial_unit_id', $units)->orderBy('id')->get(['serial_unit_id as id', 'acquisition_pence as p']));
        if (Schema::hasTable('ra_refurb_jobs')) $rows = $rows->concat(DB::table('ra_refurb_jobs')->whereIn('ra_serial_unit_id', $units)->whereNotNull('closed_at')->orderBy('id')
            ->selectRaw('ra_serial_unit_id as id, acquisition_pence + parts_pence + labour_pence as p')->get());
        foreach ($rows as $r) $out[(int) $r->id] = (int) $r->p; // later sources win
        // Phones by IMEI: the purchase price typed for this phone, plus its own extra costs (screen, battery, postage).
        if (Schema::hasTable('ra_unit_costs')) {
            foreach (DB::table('ra_unit_details')->whereIn('ra_serial_unit_id', $units)->whereNotNull('purchase_pence')->get(['ra_serial_unit_id as id', 'purchase_pence as p']) as $r) $out[(int) $r->id] = (int) $r->p;
            if ($extras) foreach (DB::table('ra_unit_costs')->whereIn('ra_serial_unit_id', $units)->whereNull('removed_at')->where('past', false)->groupBy('ra_serial_unit_id')->selectRaw('ra_serial_unit_id as id, SUM(pence) as p')->get() as $r)
                if (isset($out[(int) $r->id])) $out[(int) $r->id] += (int) $r->p;
        }
        return $out;
    }

    /** What the shop paid for each of these units, before extra costs. */
    public static function bought(array $units): array
    {
        $out = [];
        foreach (array_chunk($units, 500) as $some) $out += self::serialCosts($some, false);
        return $out;
    }
}
