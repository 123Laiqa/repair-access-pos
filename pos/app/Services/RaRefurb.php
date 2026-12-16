<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Refurbishment of a bought-in device: tests, data wipe, parts, grade, quality check, then back on sale.
 * While it is being refurbished the unit is out of sellable stock (status "refurbishing"), so the till cannot sell it.
 */
class RaRefurb
{
    public static function available(): bool
    {
        return (bool) config('ra_refurb.enabled') && Schema::hasTable('ra_refurb_jobs');
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now()]);
    }

    private static function move(object $unit, int $product, int $change, int $actor, string $reason): void
    {
        DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id' => $unit->ra_shop_id, 'ra_branch_id' => $unit->ra_branch_id, 'ra_product_id' => $product,
            'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $q = DB::table('ra_stocks')->where('ra_shop_id', $unit->ra_shop_id)->where('ra_branch_id', $unit->ra_branch_id)->where('ra_product_id', $product);
        $change < 0 ? $q->where('quantity', '>=', -$change)->decrement('quantity', -$change, ['updated_at' => now()]) : $q->increment('quantity', $change, ['updated_at' => now()]);
        DB::table('ra_stock_movements')->insert(['ra_shop_id' => $unit->ra_shop_id, 'ra_branch_id' => $unit->ra_branch_id, 'ra_product_id' => $product,
            'user_id' => $actor, 'quantity_change' => $change, 'reason' => $reason, 'serial' => $unit->serial, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Takes an in-stock device out of sellable stock and opens a refurbishment job for it. */
    public static function start(int $shop, string $serial, int $actor, ?array $branches = null): int
    {
        return DB::transaction(function () use ($shop, $serial, $actor, $branches) {
            $unit = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', trim($serial))->lockForUpdate()->first();
            if (!$unit) self::fail('serial', 'No device with that IMEI or serial in this shop.');
            if ($branches !== null && !in_array((int) $unit->ra_branch_id, $branches, true)) self::fail('serial', 'That device is at a branch you cannot manage.');
            if ($unit->status !== 'in_stock') self::fail('serial', 'Only a device that is in stock can go into refurbishment (this one is '.str_replace('_', ' ', $unit->status).').');
            $held = Schema::hasTable('ra_stripe_stock_reservations') && DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)
                ->where('serial', $unit->serial)->where('status', 'reserved')->exists();
            if ($held) self::fail('serial', 'This device is reserved for an online order.');
            $cost = (int) DB::table('ra_catalog_buy_intakes')->where('ra_shop_id', $shop)->where('serial_unit_id', $unit->id)->orderByDesc('id')->value('acquisition_pence');
            DB::table('ra_serial_units')->where('id', $unit->id)->update(['status' => 'refurbishing', 'updated_at' => now()]);
            self::move($unit, (int) $unit->ra_product_id, -1, $actor, 'Into refurbishment');
            $id = DB::table('ra_refurb_jobs')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $unit->ra_branch_id, 'ra_serial_unit_id' => $unit->id,
                'source_product_id' => $unit->ra_product_id, 'serial' => $unit->serial, 'status' => 'testing', 'acquisition_pence' => $cost,
                'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            self::audit($shop, $actor, 'refurb.started', ['job' => $id, 'serial' => $unit->serial]);
            return $id;
        }, 3);
    }

    private static function lockOpen(object $job): object
    {
        $j = DB::table('ra_refurb_jobs')->where('id', $job->id)->lockForUpdate()->first();
        if (in_array($j->status, ['done', 'scrapped'], true)) self::fail('job', 'This refurbishment is closed.');
        return $j;
    }

    public static function saveChecks(object $job, array $results, int $actor): void
    {
        DB::transaction(function () use ($job, $results, $actor) {
            $j = self::lockOpen($job);
            $clean = [];
            foreach (array_keys(config('ra_refurb.checks')) as $k) {
                $v = $results[$k] ?? null;
                if (in_array($v, ['pass', 'fail', 'n/a'], true)) $clean[$k] = $v;
            }
            DB::table('ra_refurb_jobs')->where('id', $j->id)->update(['checks' => json_encode($clean), 'updated_at' => now()]);
        });
    }

    public static function wipe(object $job, string $method, string $reference, int $actor): void
    {
        DB::transaction(function () use ($job, $method, $reference, $actor) {
            $j = self::lockOpen($job);
            DB::table('ra_refurb_jobs')->where('id', $j->id)->update(['wipe_method' => mb_substr($method, 0, 60), 'wipe_reference' => mb_substr($reference, 0, 120),
                'wiped_by' => $actor, 'wiped_at' => now(), 'status' => $j->status === 'testing' ? 'wiped' : $j->status, 'updated_at' => now()]);
            self::audit((int) $j->ra_shop_id, $actor, 'refurb.wiped', ['job' => $j->id, 'method' => $method, 'reference' => $reference]);
        });
    }

    /** Uses a part from the branch's stock; its cost is added to the device's cost. */
    public static function addPart(object $job, string $sku, int $qty, int $actor): void
    {
        DB::transaction(function () use ($job, $sku, $qty, $actor) {
            $j = self::lockOpen($job);
            $p = DB::table('ra_products')->where('ra_shop_id', $j->ra_shop_id)->where(fn ($q) => $q->where('sku', $sku)->orWhere('barcode', $sku))->first();
            if (!$p) self::fail('sku', 'No part with that SKU or barcode.');
            if ($p->serialized) self::fail('sku', 'Choose a quantity-tracked part, not a tracked device.');
            if ((int) $p->id === (int) $j->source_product_id) self::fail('sku', 'That is the device itself.');
            RaStockCount::adjust((int) $j->ra_shop_id, (int) $j->ra_branch_id, $actor, ['product_id' => $p->id, 'change' => -$qty, 'reason' => 'Refurbishment #'.$j->id.' ('.$j->serial.')']);
            DB::table('ra_refurb_parts')->insert(['ra_refurb_job_id' => $j->id, 'ra_product_id' => $p->id, 'quantity' => $qty, 'unit_cost_pence' => (int) $p->cost_pence,
                'added_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_refurb_jobs')->where('id', $j->id)->update(['parts_pence' => (int) $j->parts_pence + $qty * (int) $p->cost_pence, 'updated_at' => now()]);
        }, 3);
    }

    public static function grade(object $job, string $grade, ?string $notes, int $labourPence, int $actor): void
    {
        DB::transaction(function () use ($job, $grade, $notes, $labourPence, $actor) {
            $j = self::lockOpen($job);
            if (!$j->wiped_at) self::fail('grade', 'Record the data wipe before grading.');
            $checks = json_decode((string) $j->checks, true) ?: [];
            $missing = array_diff(array_keys(config('ra_refurb.checks')), array_keys($checks));
            if ($missing) self::fail('grade', 'Complete every test first ('.count($missing).' left).');
            if (in_array('fail', $checks, true) && $grade !== 'D') self::fail('grade', 'A device with a failed test can only be Grade D (sold as described), or fix it and retest.');
            if (in_array($checks['locks'] ?? null, ['fail', 'n/a'], true) || in_array($checks['blacklist'] ?? null, ['fail', 'n/a'], true)) {
                self::fail('grade', 'A device with an account lock or a blacklisted IMEI cannot be sold. Scrap it or return it.');
            }
            DB::table('ra_refurb_jobs')->where('id', $j->id)->update(['grade' => $grade, 'grade_notes' => $notes !== null ? mb_substr($notes, 0, 2000) : null,
                'labour_pence' => $labourPence, 'status' => 'grading', 'updated_at' => now()]);
        });
    }

    /** Quality check by a second person, then the device goes back on sale as the chosen product. */
    public static function release(object $job, int $productId, int $actor): void
    {
        DB::transaction(function () use ($job, $productId, $actor) {
            $j = self::lockOpen($job);
            if ($j->status !== 'grading' || !$j->grade) self::fail('job', 'Grade the device before releasing it.');
            if ((int) $j->created_by === $actor && config('ra_refurb.four_eyes', true)) self::fail('job', 'A different member of staff must do the final quality check.');
            $p = DB::table('ra_products')->where('id', $productId)->where('ra_shop_id', $j->ra_shop_id)->first();
            if (!$p || !$p->serialized) self::fail('product_id', 'Choose a device product tracked by IMEI.');
            $unit = DB::table('ra_serial_units')->where('id', $j->ra_serial_unit_id)->lockForUpdate()->first();
            if (!$unit || $unit->status !== 'refurbishing') self::fail('job', 'The device is no longer in refurbishment.');
            DB::table('ra_serial_units')->where('id', $unit->id)->update(['status' => 'in_stock', 'ra_product_id' => $p->id, 'grade' => $j->grade, 'updated_at' => now()]);
            self::move($unit, (int) $p->id, 1, $actor, 'Refurbished, Grade '.$j->grade);
            DB::table('ra_refurb_jobs')->where('id', $j->id)->update(['status' => 'done', 'result_product_id' => $p->id, 'qc_by' => $actor, 'closed_by' => $actor,
                'closed_at' => now(), 'updated_at' => now()]);
            self::audit((int) $j->ra_shop_id, $actor, 'refurb.released', ['job' => $j->id, 'serial' => $j->serial, 'grade' => $j->grade, 'product' => $p->id,
                'cost_pence' => (int) $j->acquisition_pence + (int) $j->parts_pence + (int) $j->labour_pence]);
        }, 3);
    }

    public static function scrap(object $job, string $reason, int $actor): void
    {
        DB::transaction(function () use ($job, $reason, $actor) {
            $j = self::lockOpen($job);
            DB::table('ra_serial_units')->where('id', $j->ra_serial_unit_id)->where('status', 'refurbishing')->update(['status' => 'scrapped', 'updated_at' => now()]);
            DB::table('ra_refurb_jobs')->where('id', $j->id)->update(['status' => 'scrapped', 'close_reason' => mb_substr($reason, 0, 200), 'closed_by' => $actor,
                'closed_at' => now(), 'updated_at' => now()]);
            self::audit((int) $j->ra_shop_id, $actor, 'refurb.scrapped', ['job' => $j->id, 'serial' => $j->serial, 'reason' => $reason]);
        });
    }
}
