<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RaStripeStockReservationService
{
    /**
     * Must be called inside the transaction which creates/locks
     * the Stripe payment attempt.
     *
     * Each product may appear only once per payment attempt.
     * Do not automatically release expired reservations:
     * reconcile the Stripe payment first.
     */
    public function reserve(
        int $shopId,
        int $branchId,
        int $attemptId,
        array $items,
        int $minutes = 30
    ): void {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException(
                'Stock reservation requires an active database transaction.'
            );
        }

        if ($minutes < 5 || $minutes > 1440 || !$items) { // up to the longest shop payment link (provider max 24h)
            throw ValidationException::withMessages([
                'items' => 'Invalid reservation duration or empty cart.',
            ]);
        }

        $attempt = DB::table('ra_stripe_payment_attempts')
            ->where('id', $attemptId)
            ->where('ra_shop_id', $shopId)
            ->where('ra_branch_id', $branchId)
            ->lockForUpdate()
            ->first();

        if (!$attempt || !in_array($attempt->mode, ['test', 'live'], true) ||
            $attempt->status !== 'initiating' ||
            $attempt->ra_sale_id !== null) {
            throw ValidationException::withMessages([
                'payment' => 'Payment attempt cannot reserve stock.',
            ]);
        }
        app(RaStripePaymentService::class)->assertMode($attempt->mode);

        $normalized = [];

        foreach ($items as $item) {
            $id = (int) ($item['product_id'] ?? 0);
            $qty = (int) ($item['quantity'] ?? 0);
            $serial = trim((string) ($item['serial'] ?? ''));

            if ($id < 1 || $qty < 1 || $qty > 100 ||
                strlen($serial) > 120 || isset($normalized[$id])) {
                throw ValidationException::withMessages([
                    'items' => 'Invalid or duplicate product in cart.',
                ]);
            }

            $normalized[$id] = [
                'quantity' => $qty,
                'serial' => $serial,
            ];
        }

        ksort($normalized, SORT_NUMERIC);

        foreach ($normalized as $productId => $item) {
            $product = DB::table('ra_products')
                ->where('id', $productId)
                ->where('ra_shop_id', $shopId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (!$product) {
                throw ValidationException::withMessages([
                    'items' => 'Product is unavailable.',
                ]);
            }

            DB::table('ra_stocks')->insertOrIgnore([
                'ra_shop_id' => $shopId,
                'ra_branch_id' => $branchId,
                'ra_product_id' => $productId,
                'quantity' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $stock = DB::table('ra_stocks')
                ->where('ra_shop_id', $shopId)
                ->where('ra_branch_id', $branchId)
                ->where('ra_product_id', $productId)
                ->lockForUpdate()
                ->first();

            $existing = DB::table('ra_stripe_stock_reservations')
                ->where('ra_stripe_payment_attempt_id', $attemptId)
                ->where('ra_product_id', $productId)
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'items' => 'This payment attempt already has a reservation.',
                ]);
            }

            // Reserved rows remain protected even after expires_at
            // until a separate verified reconciliation releases them.
            $held = (int) DB::table('ra_stripe_stock_reservations')
                ->where('ra_shop_id', $shopId)
                ->where('ra_branch_id', $branchId)
                ->where('ra_product_id', $productId)
                ->where('status', 'reserved')
                ->sum('quantity') + \App\Support\RaStockRequestHolds::held((int) $shopId, (int) $branchId, (int) $productId);

            if (!$stock ||
                (int) $stock->quantity - $held < $item['quantity']) {
                throw ValidationException::withMessages([
                    'items' => 'Insufficient unreserved stock.',
                ]);
            }

            if ($product->serialized) {
                if ($item['quantity'] !== 1 || $item['serial'] === '') {
                    throw ValidationException::withMessages([
                        'items' => 'Serialized products require one IMEI/serial.',
                    ]);
                }

                $unit = DB::table('ra_serial_units')
                    ->where('ra_shop_id', $shopId)
                    ->where('ra_branch_id', $branchId)
                    ->where('ra_product_id', $productId)
                    ->where('serial', $item['serial'])
                    ->where('status', 'in_stock')
                    ->lockForUpdate()
                    ->first();

                if (!$unit) {
                    throw ValidationException::withMessages([
                        'items' => 'IMEI/serial is not available.',
                    ]);
                }

                $serialHeld = DB::table('ra_stripe_stock_reservations')
                    ->where('ra_shop_id', $shopId)
                    ->where('ra_branch_id', $branchId)
                    ->where('ra_product_id', $productId)
                    ->where('serial', $item['serial'])
                    ->where('status', 'reserved')
                    ->exists();

                if ($serialHeld) {
                    throw ValidationException::withMessages([
                        'items' => 'IMEI/serial is already reserved.',
                    ]);
                }
            } elseif ($item['serial'] !== '') {
                throw ValidationException::withMessages([
                    'items' => 'Serial not expected for this product.',
                ]);
            }

            DB::table('ra_stripe_stock_reservations')->insert([
                'ra_stripe_payment_attempt_id' => $attemptId,
                'ra_shop_id' => $shopId,
                'ra_branch_id' => $branchId,
                'ra_product_id' => $productId,
                'serial' => $product->serialized ? $item['serial'] : null,
                'quantity' => $item['quantity'],
                'status' => 'reserved',
                'expires_at' => now()->addMinutes($minutes),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
