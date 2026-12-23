<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Customer loyalty points. The balance row is locked for every change and
 * equals the sum of the customer's entries. Each entry carries a per-shop
 * idempotency key tied to its sale or refund, so retries never double-count.
 */
final class RaLoyalty
{
    public const DEFAULTS = ['points_per_pound' => 1, 'point_value_pence' => 1, 'min_redeem_points' => 100];

    public function enabled(int $shop): bool
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('ra_loyalty_entries')) return false;
        foreach (['retail-checkout', 'retail-customers', 'loyalty-points'] as $f) if (!RaShopFeatures::allows($shop, $f)) return false;
        return true;
    }

    public function requireOn(int $shop): void
    {
        if (!$this->enabled($shop)) throw new HttpException(403, 'Loyalty points are switched off for this shop.');
    }

    public function settings(int $shop): array
    {
        $row = DB::table('ra_loyalty_settings')->where('ra_shop_id', $shop)->first();
        return $row ? ['points_per_pound' => (int) $row->points_per_pound, 'point_value_pence' => (int) $row->point_value_pence,
            'min_redeem_points' => (int) $row->min_redeem_points] : self::DEFAULTS;
    }

    public function saveSettings(int $shop, int $actor, array $in): array
    {
        DB::table('ra_loyalty_settings')->updateOrInsert(['ra_shop_id' => $shop], [
            'points_per_pound' => (int) $in['points_per_pound'], 'point_value_pence' => (int) $in['point_value_pence'],
            'min_redeem_points' => (int) $in['min_redeem_points'], 'updated_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($shop, $actor, 'loyalty.settings_saved', $this->settings($shop));
        return $this->settings($shop);
    }

    public function balance(int $shop, int $customer): int
    {
        return (int) (DB::table('ra_loyalty_balances')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)->value('points') ?? 0);
    }

    private function lockBalance(int $shop, int $customer): object
    {
        DB::table('ra_loyalty_balances')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_customer_id' => $customer, 'points' => 0,
            'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_loyalty_balances')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)->lockForUpdate()->first();
    }

    /**
     * Checkout, before the sale row: lock the balance and work out what the
     * points cover. Returns the money value; the redeem entry is posted later.
     */
    public function quoteRedemption(int $shop, ?int $customer, int $points, int $total): int
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Loyalty redemption requires a transaction.');
        $this->requireOn($shop);
        if (!$customer) throw ValidationException::withMessages(['customer_id' => 'Select the customer whose points are being used.']);
        $s = $this->settings($shop);
        $bal = $this->lockBalance($shop, $customer);
        if ($points < $s['min_redeem_points']) throw ValidationException::withMessages(['redeem_points' => 'Use at least '.$s['min_redeem_points'].' points.']);
        if ($points > (int) $bal->points) throw ValidationException::withMessages(['redeem_points' => 'The customer has '.max(0, (int) $bal->points).' points.']);
        $value = $points * $s['point_value_pence'];
        if ($value > $total) {
            throw ValidationException::withMessages(['redeem_points' => 'Use at most '.intdiv($total, max(1, $s['point_value_pence'])).' points on this sale.']);
        }
        return $value;
    }

    public function redeemForSale(int $shop, int $customer, int $saleId, int $points, int $actor): void
    {
        $s = $this->settings($shop);
        $this->post($shop, $customer, 'redeem', -$points, 'redeem:sale:'.$saleId, $actor,
            ['ra_sale_id' => $saleId, 'value_pence' => $points * $s['point_value_pence'], 'point_value_pence' => $s['point_value_pence']]);
    }

    /** Earn on the money part of a completed sale (not on what points paid). */
    public function earnForSale(int $shop, int $saleId, int $actor): ?int
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Loyalty earning requires a transaction.');
        if (!$this->enabled($shop)) return null;
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $saleId)->first();
        if (!$sale || !$sale->ra_customer_id || $sale->status !== 'completed') return null;
        $basis = (int) $sale->paid_pence - $this->pointsValueOnSale($shop, $saleId) - \App\Services\Till\RaTillExtras::passedOn($saleId);
        $points = intdiv(max(0, $basis), 100) * $this->settings($shop)['points_per_pound'];
        if ($points <= 0) return null;
        return $this->post($shop, (int) $sale->ra_customer_id, 'earn', $points, 'earn:sale:'.$saleId, $actor,
            ['ra_sale_id' => $saleId, 'value_pence' => $basis]);
    }

    public function pointsValueOnSale(int $shop, int $saleId): int
    {
        return (int) DB::table('ra_loyalty_entries')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)
            ->where('type', 'redeem')->sum('value_pence');
    }

    /** Money still refundable as points for this sale. */
    public function refundablePointsValue(int $shop, int $saleId): int
    {
        $refunding = (int) DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)
            ->where('method', 'loyalty_points')->whereIn('status', ['pending', 'completed'])->sum('amount_pence');
        return max(0, $this->pointsValueOnSale($shop, $saleId) - $refunding);
    }

    /**
     * Refund completed (any method): take back the points earned on the
     * refunded share, and, for a loyalty_points refund, give the used points back.
     */
    public function onRefundCompleted(int $shop, int $refundId, int $actor): void
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Loyalty refund requires a transaction.');
        $refund = DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('id', $refundId)->first();
        if (!$refund || $refund->status !== 'completed') return;
        $saleId = (int) $refund->ra_sale_id;
        $earn = DB::table('ra_loyalty_entries')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)->where('type', 'earn')->first();

        if ($refund->method === 'loyalty_points') {
            $redeem = DB::table('ra_loyalty_entries')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)->where('type', 'redeem')->first();
            if (!$redeem) throw new HttpException(409, 'This sale was not paid with points.');
            $rate = max(1, (int) $redeem->point_value_pence);
            $restoredValue = (int) DB::table('ra_loyalty_entries')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)
                ->where('type', 'restore')->where('ra_sale_refund_id', '!=', $refundId)->sum('value_pence');
            if ($restoredValue + (int) $refund->amount_pence > (int) $redeem->value_pence) {
                throw new HttpException(409, 'Refund in points exceeds what points paid on this sale.');
            }
            $this->post($shop, (int) $redeem->ra_customer_id, 'restore', intdiv((int) $refund->amount_pence, $rate), 'restore:refund:'.$refundId, $actor,
                ['ra_sale_id' => $saleId, 'ra_sale_refund_id' => $refundId, 'value_pence' => (int) $refund->amount_pence]);
        } elseif ($earn && (int) $earn->value_pence > 0) {
            // Only money refunds reduce the earning basis; a points refund never earned points.
            $refundedMoney = (int) DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)
                ->where('status', 'completed')->where('method', '!=', 'loyalty_points')->sum('amount_pence');
            $target = intdiv((int) $earn->points * min($refundedMoney, (int) $earn->value_pence), (int) $earn->value_pence);
            $already = -(int) DB::table('ra_loyalty_entries')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)
                ->where('type', 'reverse')->sum('points');
            $take = $target - $already;
            if ($take > 0) {
                $this->post($shop, (int) $earn->ra_customer_id, 'reverse', -$take, 'reverse:refund:'.$refundId, $actor,
                    ['ra_sale_id' => $saleId, 'ra_sale_refund_id' => $refundId]);
            }
        }
    }

    public function adjust(int $shop, int $customer, int $points, string $reason, string $key, int $actor): int
    {
        $this->requireOn($shop);
        if (!DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists()) throw new HttpException(404, 'Customer not found.');
        return DB::transaction(function () use ($shop, $customer, $points, $reason, $key, $actor) {
            $id = $this->post($shop, $customer, 'adjust', $points, 'adjust:'.$key, $actor, ['note' => $reason]);
            $this->audit($shop, $actor, 'loyalty.adjusted', ['customer_id' => $customer, 'points' => $points, 'reason' => $reason]);
            return $id;
        }, 3);
    }

    public function history(int $shop, int $customer): array
    {
        return DB::table('ra_loyalty_entries')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)->orderByDesc('id')->limit(200)
            ->get(['id', 'type', 'points', 'value_pence', 'ra_sale_id', 'ra_sale_refund_id', 'note', 'created_at'])->map(fn ($e) => (array) $e)->all();
    }

    private function post(int $shop, int $customer, string $type, int $points, string $key, int $actor, array $extra = []): int
    {
        $bal = $this->lockBalance($shop, $customer);
        $existing = DB::table('ra_loyalty_entries')->where('ra_shop_id', $shop)->where('idempotency_key', $key)->first();
        if ($existing) {
            if ((int) $existing->ra_customer_id !== $customer || (int) $existing->points !== $points || $existing->type !== $type) {
                throw new HttpException(409, 'This request was already used for a different points change.');
            }
            return (int) $existing->id;
        }
        if ($points === 0) return 0;
        if ($type === 'redeem' && (int) $bal->points + $points < 0) throw new HttpException(409, 'Not enough points.');
        $id = (int) DB::table('ra_loyalty_entries')->insertGetId([
            'ra_shop_id' => $shop, 'ra_customer_id' => $customer, 'type' => $type, 'points' => $points,
            'value_pence' => $extra['value_pence'] ?? 0, 'point_value_pence' => $extra['point_value_pence'] ?? null,
            'ra_sale_id' => $extra['ra_sale_id'] ?? null, 'ra_sale_refund_id' => $extra['ra_sale_refund_id'] ?? null,
            'idempotency_key' => $key, 'actor_id' => $actor, 'note' => $extra['note'] ?? null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ra_loyalty_balances')->where('id', $bal->id)->update(['points' => (int) $bal->points + $points, 'updated_at' => now()]);
        return $id;
    }

    private function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
