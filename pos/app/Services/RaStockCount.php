<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Stock count rows and stock adjustments, shared by Inventory > Stock spreadsheets (shop staff)
 * and Super Admin stock drafts. Moved unchanged from RaStockFileController / RaOperationsController.
 */
class RaStockCount
{
    public static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['stock' => $message]);
    }

    /** Units held for online orders and approved stock requests at one branch. */
    public static function holds(int $shop, int $branch, int $product): int
    {
        if (!Schema::hasTable('ra_stripe_stock_reservations')) return 0;
        return (int) DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)
            ->where('ra_product_id', $product)->where('status', 'reserved')->sum('quantity')
            + \App\Support\RaStockRequestHolds::held($shop, $branch, $product);
    }

    /**
     * Checks one absolute count row {sku, quantity, serial, source_date} for a branch.
     * Returns the row with id, current and a normalised sku and quantity.
     */
    public static function check(int $shop, int $branch, array $row, bool $lock = false): array
    {
        $row += ['serial' => '', 'source_date' => ''];
        if ($row['sku'] === '' || mb_strlen($row['sku']) > 100) self::invalid('Enter a SKU of up to 100 characters.');
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', (string) $row['quantity'])) self::invalid('Quantity must be a non-negative whole number.');
        if (mb_strlen($row['serial']) > 120) self::invalid('Enter an IMEI or device serial of up to 120 characters.');
        if ($row['source_date'] !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $row['source_date']);
            if (!$date || $date->format('Y-m-d') !== $row['source_date']) self::invalid('Use YYYY-MM-DD or an Excel date.');
        }
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $row['sku'])->when($lock, fn ($q) => $q->lockForUpdate())->first(['id', 'sku', 'serialized']);
        if (!$p) self::invalid('SKU is absent from this shop. Add or correct the product first.');
        $qty = (int) $row['quantity'];
        if ($p->serialized) {
            if ($row['serial'] === '' || $qty > 1) self::invalid('Enter one IMEI per tracked unit with quantity 1 (present) or 0 (remove). For a device without an IMEI, enter its serial number.');
            $unit = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $row['serial'])->when($lock, fn ($q) => $q->lockForUpdate())->first();
            if ($unit && ((int) $unit->ra_product_id !== (int) $p->id || (int) $unit->ra_branch_id !== $branch || $unit->status !== 'in_stock')) {
                self::invalid('This IMEI or device serial is unavailable at the selected branch.');
            }
            $current = $unit ? 1 : 0;
        } else {
            if ($row['serial'] !== '') self::invalid('Leave IMEI blank for quantity-tracked products.');
            $current = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $p->id)->when($lock, fn ($q) => $q->lockForUpdate())->value('quantity');
        }
        if ($qty < $current && Schema::hasTable('ra_stripe_stock_reservations')) {
            $holds = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)
                ->where('ra_product_id', $p->id)->where('status', 'reserved');
            $held = (int) (clone $holds)->sum('quantity');
            $branchCount = $p->serialized ? (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)
                ->where('ra_product_id', $p->id)->value('quantity') : $current;
            if ($branchCount + $qty - $current < $held || ($p->serialized && $holds->where('serial', $row['serial'])->exists())) {
                self::invalid('This count would remove stock reserved for an order.');
            }
        }
        if (abs($qty - $current) > 10000) self::invalid('One adjustment is limited to a change of 10,000 units.');
        $row['quantity'] = $qty; $row['id'] = (int) $p->id; $row['current'] = $current; $row['sku'] = $p->sku; $row['serialized'] = (bool) $p->serialized;
        return $row;
    }

    private static function locationFields(array $data): array
    {
        $out = [];
        foreach (['box_number', 'row_number'] as $k) if (isset($data[$k]) && trim((string) $data[$k]) !== '') $out[$k] = trim((string) $data[$k]);
        return $out;
    }

    /** One stock adjustment with movement and audit rows. $data: product_id, change, serial?, reason, expected_quantity?, box_number?, row_number? */
    public static function adjust(int $shopId, int $branchId, int $userId, array $data): void
    {
        DB::transaction(function () use ($shopId, $branchId, $userId, $data) {
            $p = DB::table('ra_products')->where('id', $data['product_id'])->where('ra_shop_id', $shopId)->lockForUpdate()->first();
            abort_unless($p, 404, 'Product not found in your shop.');
            $change = (int) $data['change'];
            DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId,
                'ra_product_id' => $p->id, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $stock = DB::table('ra_stocks')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
                ->where('ra_product_id', $p->id)->lockForUpdate()->first();
            if (isset($data['expected_quantity']) && (int) $stock->quantity !== $data['expected_quantity']) {
                throw ValidationException::withMessages(['change' => 'Stock changed after preview. Start a fresh import.']);
            }
            if ($p->serialized) {
                if (abs($change) !== 1) throw ValidationException::withMessages(['change' => 'Serialized stock: adjust one unit at a time (+1 or -1).']);
                $serial = trim((string) ($data['serial'] ?? ''));
                if (!$serial) throw ValidationException::withMessages(['serial' => 'IMEI/serial is required for serialized stock.']);
                if ($change === 1) {
                    if (DB::table('ra_serial_units')->where('ra_shop_id', $shopId)->where('serial', $serial)->exists() || RaScanStock::taken($shopId, $serial)) {
                        throw ValidationException::withMessages(['serial' => 'This IMEI/serial already exists in your shop.']);
                    }
                    DB::table('ra_serial_units')->insert(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId,
                        'ra_product_id' => $p->id, 'serial' => $serial, 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]
                        + self::locationFields($data));
                } else {
                    $unit = DB::table('ra_serial_units')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
                        ->where('ra_product_id', $p->id)->where('serial', $serial)->where('status', 'in_stock')->lockForUpdate()->first();
                    if (!$unit) throw ValidationException::withMessages(['serial' => 'This available IMEI/serial was not found at that branch.']);
                    DB::table('ra_serial_units')->where('id', $unit->id)->update(['status' => 'removed', 'updated_at' => now()]);
                }
            }
            // W141_SHARED_RESERVATION_GUARD: never consume stock held for an unreconciled online attempt.
            if ($change < 0) {
                $held = (int) DB::table('ra_stripe_stock_reservations')
                    ->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
                    ->where('ra_product_id', $p->id)->where('status', 'reserved')
                    ->sum('quantity') + \App\Support\RaStockRequestHolds::held($shopId, $branchId, (int) $p->id);
                if ((int) $stock->quantity + $change < $held) {
                    throw ValidationException::withMessages(['change' => 'Cannot remove stock reserved for an online order or an approved stock request.']);
                }
                if ($p->serialized && DB::table('ra_stripe_stock_reservations')
                    ->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
                    ->where('ra_product_id', $p->id)->where('serial', $serial)
                    ->where('status', 'reserved')->exists()) {
                    throw ValidationException::withMessages(['serial' => 'This IMEI/serial is reserved for an online order.']);
                }
            }
            if ($stock->quantity + $change < 0) throw ValidationException::withMessages(['change' => 'Insufficient stock to remove that quantity.']);
            DB::table('ra_stocks')->where('id', $stock->id)->update(['quantity' => $stock->quantity + $change, 'updated_at' => now()]
                + (!$p->serialized ? self::locationFields($data) : []));
            DB::table('ra_stock_movements')->insert(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId,
                'ra_product_id' => $p->id, 'user_id' => $userId, 'quantity_change' => $change,
                'reason' => $data['reason'], 'serial' => $p->serialized ? trim((string) $data['serial']) : null,
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $userId, 'ra_shop_id' => $shopId, 'action' => 'stock.adjusted',
                'details' => json_encode(['product_id' => $p->id, 'branch_id' => $branchId, 'change' => $change]), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }
}
