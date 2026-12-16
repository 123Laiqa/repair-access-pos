<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Stocktake while the till stays open. Each counted line keeps the system quantity at the moment it was counted, so
 * posting applies only the difference the count found (counted - system then) to today's stock. Sales and deliveries
 * after a line was counted are kept. A line whose system quantity changed while it was being counted is flagged for a
 * recount and not posted. Tracked devices are counted by scanning their IMEI/serial.
 */
class RaStocktake
{
    public static function available(): bool
    {
        return (bool) config('ra_stocktake.enabled') && Schema::hasTable('ra_stocktakes');
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function systemQuantity(int $shop, int $branch, int $product): int
    {
        return (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $product)->value('quantity');
    }

    public static function open(int $shop, int $branch, string $name, int $actor): int
    {
        return DB::transaction(function () use ($shop, $branch, $name, $actor) {
            DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $shop)->lockForUpdate()->first();
            if (DB::table('ra_stocktakes')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('status', 'open')->exists()) {
                self::fail('name', 'This branch already has a stocktake in progress. Finish or cancel it first.');
            }
            $id = DB::table('ra_stocktakes')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'name' => mb_substr(trim($name), 0, 120),
                'status' => 'open', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            self::audit($shop, $actor, 'stocktake.started', ['stocktake' => $id, 'branch' => $branch]);
            return $id;
        });
    }

    /**
     * Records a scan or typed count. $mode 'add' adds $qty (scanning items one by one), 'set' replaces the count.
     * A code that is a tracked unit's IMEI/serial marks that unit as seen.
     * @return string message for the counter
     */
    public static function count(object $take, string $code, int $qty, string $mode, int $actor): string
    {
        $code = trim($code);
        if ($code === '' || mb_strlen($code) > 120) self::fail('code', 'Scan or type a barcode, SKU or IMEI.');
        if ($qty < 0 || $qty > 100000) self::fail('quantity', 'Enter a quantity from 0 to 100,000.');
        return DB::transaction(function () use ($take, $code, $qty, $mode, $actor) {
            $take = DB::table('ra_stocktakes')->where('id', $take->id)->lockForUpdate()->first();
            if ($take->status !== 'open') self::fail('code', 'This stocktake is closed.');
            $shop = (int) $take->ra_shop_id; $branch = (int) $take->ra_branch_id;

            $unit = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $code)->first();
            $product = $unit ? null : DB::table('ra_products')->where('ra_shop_id', $shop)
                ->where(fn ($q) => $q->where('sku', $code)->orWhere('barcode', $code))->orderBy('id')->get(['id', 'name', 'serialized']);
            if ($product !== null && $product->count() > 1) self::fail('code', 'That code matches more than one product. Scan the SKU instead.');
            $product = $product?->first();

            if ($unit) {
                $p = DB::table('ra_products')->where('id', $unit->ra_product_id)->first(['id', 'name', 'serialized']);
                $here = (int) $unit->ra_branch_id === $branch && $unit->status === 'in_stock';
                $added = DB::table('ra_stocktake_serials')->insertOrIgnore(['ra_stocktake_id' => $take->id, 'ra_product_id' => $here ? $p->id : null,
                    'serial' => $code, 'scanned_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                if ($here) self::touchLine($take, (int) $p->id, null, $actor);
                if (!$here) return "{$code} is not in stock at this branch (it is ".str_replace('_', ' ', $unit->status).'). It is listed for checking.';
                return $added ? "{$p->name}: {$code} counted." : "{$code} was already counted.";
            }
            if (!$product) {
                if (preg_match('/^\d{14,17}$/', $code)) {
                    DB::table('ra_stocktake_serials')->insertOrIgnore(['ra_stocktake_id' => $take->id, 'ra_product_id' => null, 'serial' => $code,
                        'scanned_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                    return "{$code} is not in this shop's stock. It is listed for checking.";
                }
                self::fail('code', 'No product with that barcode or SKU in this shop.');
            }
            if ($product->serialized) {
                if ($mode === 'set' && $qty === 0) {
                    self::touchLine($take, (int) $product->id, null, $actor);
                    return "{$product->name}: marked as counted. Units not scanned will be removed when the stocktake is posted.";
                }
                self::fail('code', "{$product->name} is tracked by IMEI or serial. Scan each device's IMEI instead.");
            }
            $line = self::touchLine($take, (int) $product->id, ['qty' => $qty, 'mode' => $mode], $actor);
            return "{$product->name}: counted {$line->counted_quantity}.";
        }, 3);
    }

    private static function touchLine(object $take, int $product, ?array $count, int $actor): object
    {
        $system = self::systemQuantity((int) $take->ra_shop_id, (int) $take->ra_branch_id, $product);
        $line = DB::table('ra_stocktake_lines')->where('ra_stocktake_id', $take->id)->where('ra_product_id', $product)->lockForUpdate()->first();
        $serialCount = DB::table('ra_stocktake_serials')->where('ra_stocktake_id', $take->id)->where('ra_product_id', $product)->count();
        if (!$line) {
            DB::table('ra_stocktake_lines')->insert(['ra_stocktake_id' => $take->id, 'ra_product_id' => $product,
                'counted_quantity' => $count ? $count['qty'] : $serialCount, 'system_first' => $system, 'system_at_count' => $system,
                'first_counted_at' => now(), 'counted_at' => now(), 'counted_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $counted = $count ? ($count['mode'] === 'add' ? (int) $line->counted_quantity + $count['qty'] : $count['qty']) : $serialCount;
            // A fresh "set" count is a recount: it starts the line again from today's quantity.
            $restart = $count && $count['mode'] === 'set';
            DB::table('ra_stocktake_lines')->where('id', $line->id)->update(['counted_quantity' => min($counted, 100000), 'system_at_count' => $system,
                'counted_at' => now(), 'counted_by' => $actor, 'updated_at' => now()]
                + ($restart ? ['system_first' => $system, 'first_counted_at' => now()] : []));
        }
        return DB::table('ra_stocktake_lines')->where('ra_stocktake_id', $take->id)->where('ra_product_id', $product)->first();
    }

    /** What posting would do now. */
    public static function preview(object $take): array
    {
        $shop = (int) $take->ra_shop_id; $branch = (int) $take->ra_branch_id;
        $lines = DB::table('ra_stocktake_lines as l')->join('ra_products as p', 'p.id', '=', 'l.ra_product_id')
            ->where('l.ra_stocktake_id', $take->id)->orderBy('p.name')
            ->get(['l.*', 'p.name', 'p.sku', 'p.serialized']);
        $rows = []; $missing = [];
        foreach ($lines as $l) {
            $now = self::systemQuantity($shop, $branch, (int) $l->ra_product_id);
            $row = ['line' => $l, 'name' => $l->name, 'sku' => $l->sku, 'serialized' => (bool) $l->serialized, 'counted' => (int) $l->counted_quantity,
                'system_then' => (int) $l->system_at_count, 'system_now' => $now, 'recount' => false, 'change' => 0, 'missing' => []];
            if ($l->serialized) {
                $seen = DB::table('ra_stocktake_serials')->where('ra_stocktake_id', $take->id)->where('ra_product_id', $l->ra_product_id)->pluck('serial')->all();
                // Units that were in stock here when the line was first counted, are still in stock and were not scanned.
                $row['missing'] = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)
                    ->where('ra_product_id', $l->ra_product_id)->where('status', 'in_stock')->where('created_at', '<', $l->first_counted_at)
                    ->whereNotIn('serial', $seen ?: [''])->orderBy('serial')->pluck('serial')->all();
                $row['change'] = -count($row['missing']);
                foreach ($row['missing'] as $s) $missing[] = $s;
            } else {
                $row['recount'] = (int) $l->system_first !== (int) $l->system_at_count;
                $row['change'] = $row['recount'] ? 0 : (int) $l->counted_quantity - (int) $l->system_at_count;
            }
            $rows[] = $row;
        }
        $unknown = DB::table('ra_stocktake_serials')->where('ra_stocktake_id', $take->id)->whereNull('ra_product_id')->orderBy('serial')->pluck('serial')->all();
        return ['rows' => $rows, 'unknown' => $unknown,
            'changes' => count(array_filter($rows, fn ($r) => $r['change'] !== 0)), 'recounts' => count(array_filter($rows, fn ($r) => $r['recount']))];
    }

    /** Applies every difference in one go. Nothing changes if any line cannot be applied. */
    public static function post(object $take, int $actor): array
    {
        return DB::transaction(function () use ($take, $actor) {
            $take = DB::table('ra_stocktakes')->where('id', $take->id)->lockForUpdate()->first();
            if ($take->status !== 'open') self::fail('stocktake', 'This stocktake is already closed.');
            $shop = (int) $take->ra_shop_id; $branch = (int) $take->ra_branch_id;
            $preview = self::preview($take);
            if ($preview['recounts']) self::fail('stocktake', 'Recount the lines marked "Recount" before posting: their stock changed while they were being counted.');
            $reason = 'Stocktake #'.$take->id.': '.$take->name;
            $applied = [];
            foreach ($preview['rows'] as $r) {
                if ($r['change'] === 0) continue;
                $pid = (int) $r['line']->ra_product_id;
                try {
                    if ($r['serialized']) {
                        foreach ($r['missing'] as $serial) RaStockCount::adjust($shop, $branch, $actor, ['product_id' => $pid, 'change' => -1, 'serial' => $serial, 'reason' => $reason]);
                    } else {
                        RaStockCount::adjust($shop, $branch, $actor, ['product_id' => $pid, 'change' => $r['change'], 'reason' => $reason]);
                    }
                } catch (ValidationException $e) {
                    self::fail('stocktake', $r['name'].': '.collect($e->errors())->flatten()->first());
                }
                $applied[] = ['product' => $pid, 'sku' => $r['sku'], 'change' => $r['change'], 'counted' => $r['counted'], 'system_then' => $r['system_then']];
            }
            $summary = ['lines' => count($preview['rows']), 'changed' => $applied, 'not_in_stock_here' => $preview['unknown']];
            DB::table('ra_stocktakes')->where('id', $take->id)->update(['status' => 'posted', 'closed_by' => $actor, 'closed_at' => now(),
                'summary' => json_encode($summary), 'updated_at' => now()]);
            self::audit($shop, $actor, 'stocktake.posted', ['stocktake' => $take->id, 'branch' => $branch, 'changed' => count($applied)]);
            return $summary;
        }, 3);
    }

    public static function cancel(object $take, int $actor): void
    {
        $n = DB::table('ra_stocktakes')->where('id', $take->id)->where('status', 'open')
            ->update(['status' => 'cancelled', 'closed_by' => $actor, 'closed_at' => now(), 'updated_at' => now()]);
        if ($n) self::audit((int) $take->ra_shop_id, $actor, 'stocktake.cancelled', ['stocktake' => $take->id]);
    }

    private static function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now()]);
    }
}
