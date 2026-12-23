<?php

namespace App\Services\Customers;

use App\Services\RaGiftCards;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Store credit (switch store-credit, needs gift cards). Each customer's credit is one hidden gift card found by the customer, so
 * spending, refunds and history use the gift card rules: locked, never below zero and safe to retry.
 */
final class RaStoreCredit
{
    public const MAX_PENCE = 500000;

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_gift_cards') && Schema::hasColumn('ra_gift_cards', 'kind') && RaShopFeatures::allows($shop, 'store-credit');
    }

    /** Never shown to anyone. The app key makes it impossible to guess from the customer number. */
    private static function code(int $shop, int $customer): string
    {
        return 'SC'.strtoupper(substr(hash_hmac('sha256', 'store-credit:'.$shop.':'.$customer, (string) config('app.key')), 0, 28));
    }

    public static function balance(int $shop, int $customer): int
    {
        return (int) DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('kind', 'credit')->where('status', 'active')->where('ra_customer_id', $customer)->sum('balance_pence');
    }

    /** The customer's one card, made on first use. After two customers are merged their credit is moved onto it. */
    private static function card(int $shop, int $customer, int $branch, int $actor): object
    {
        DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->lockForUpdate()->first() ?? abort(404);
        $code = self::code($shop, $customer);
        $hash = RaGiftCards::hashCode($shop, $code);
        DB::table('ra_gift_cards')->insertOrIgnore(['ra_shop_id' => $shop, 'issued_branch_id' => $branch, 'ra_customer_id' => $customer, 'code_hash' => $hash, 'code_last4' => 'CRED', 'balance_pence' => 0,
            'status' => 'active', 'kind' => 'credit', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        $card = DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('code_hash', $hash)->lockForUpdate()->first();
        $gift = app(RaGiftCards::class);
        foreach (DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('kind', 'credit')->where('status', 'active')->where('ra_customer_id', $customer)->where('id', '!=', $card->id)->orderBy('id')->lockForUpdate()->get() as $old) {
            $left = (int) $old->balance_pence;
            if ($left > 0) {
                $gift->adjust($shop, $old, $branch, -$left, 'move:'.$old->id.':out', $actor, 'Moved when customers were merged');
                $gift->adjust($shop, $card, $branch, $left, 'move:'.$old->id.':in', $actor, 'Moved when customers were merged');
                $card->balance_pence = (int) $card->balance_pence + $left;
            }
            DB::table('ra_gift_cards')->where('id', $old->id)->update(['status' => 'void', 'updated_at' => now()]);
        }
        return $card;
    }

    /** The code the till uses to spend this customer's credit. Always the same, so a repeated checkout is recognised. */
    public static function codeFor(int $shop, int $customer, int $branch, int $actor): string
    {
        if (self::balance($shop, $customer) > 0) DB::transaction(fn () => self::card($shop, $customer, $branch, $actor), 3);
        return self::code($shop, $customer);
    }

    /** Add (or with a minus amount take off) credit. Repeating the same key changes nothing. Returns the new balance. */
    public static function change(int $shop, int $customer, int $branch, int $pence, string $note, string $key, int $actor, ?int $refund = null, ?int $sale = null): int
    {
        return DB::transaction(function () use ($shop, $customer, $branch, $pence, $note, $key, $actor, $refund, $sale) {
            $card = self::card($shop, $customer, $branch, $actor);
            $done = DB::table('ra_gift_card_entries')->where('ra_shop_id', $shop)->where('idempotency_key', $key)->exists();
            if (!$done && (int) $card->balance_pence + $pence < 0) throw ValidationException::withMessages(['amount' => 'This customer has only £'.number_format($card->balance_pence / 100, 2).' of store credit.']);
            if (!$done && $pence > 0 && (int) $card->balance_pence + $pence > self::MAX_PENCE) throw ValidationException::withMessages(['amount' => 'A customer can hold up to £'.number_format(self::MAX_PENCE / 100, 2).' of store credit.']);
            app(RaGiftCards::class)->adjust($shop, $card, $branch, $pence, $key, $actor, $note, $refund, $sale);
            if (!$done) RaCustomerGroups::audit($shop, $actor, 'store_credit.changed', ['customer_id' => $customer, 'pence' => $pence, 'note' => $note, 'refund_id' => $refund]);
            return self::balance($shop, $customer);
        }, 3);
    }

    /** Call inside the refund-completion transaction. */
    public static function onRefundCompleted(int $shop, int $refundId, int $actor): void
    {
        $f = DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('id', $refundId)->first();
        if (!$f || $f->method !== 'store_credit') return;
        $customer = (int) DB::table('ra_sales')->where('id', $f->ra_sale_id)->value('ra_customer_id');
        abort_unless($customer && $f->status === 'completed', 409, 'Store credit needs a customer on the original sale.');
        self::change($shop, $customer, (int) $f->ra_branch_id, (int) $f->amount_pence, 'Refund of sale RA-'.str_pad((string) $f->ra_sale_id, 6, '0', STR_PAD_LEFT), 'refund-credit:'.$refundId, $actor, $refundId, (int) $f->ra_sale_id);
    }
}
