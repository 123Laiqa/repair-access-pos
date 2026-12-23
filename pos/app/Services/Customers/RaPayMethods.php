<?php

namespace App\Services\Customers;

use App\Support\RaShopFeatures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's own ways to pay, such as a finance company or a second card machine (switch invoice-tools). Each one is recorded as
 * a card or bank payment, so the till, refunds and accounts work as before; its name is kept beside the payment.
 */
final class RaPayMethods
{
    public const COUNTS_AS = ['card_recorded' => 'Card payment', 'bank_transfer_recorded' => 'Bank transfer'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_payment_methods') && RaShopFeatures::allows($shop, 'invoice-tools');
    }

    public static function all(int $shop, bool $activeOnly = true): Collection
    {
        return DB::table('ra_payment_methods')->where('ra_shop_id', $shop)->when($activeOnly, fn ($q) => $q->where('active', true))->orderBy('name')->get();
    }

    /** Till options: 'm5' => name. */
    public static function options(int $shop): array
    {
        return self::enabled($shop) ? self::all($shop)->mapWithKeys(fn ($m) => ['m'.$m->id => $m->name])->all() : [];
    }

    public static function find(int $shop, string $value): ?object
    {
        return preg_match('/^m(\d{1,18})$/', $value, $m) && self::enabled($shop) ? DB::table('ra_payment_methods')->where('ra_shop_id', $shop)->where('active', true)->where('id', (int) $m[1])->first() : null;
    }

    public static function label(int $shop, int $payment, string $label, ?int $method = null): void
    {
        DB::table('ra_payment_labels')->insert(['ra_payment_id' => $payment, 'ra_shop_id' => $shop, 'ra_payment_method_id' => $method, 'label' => $label, 'created_at' => now()]);
    }

    /** payment id => name, for one sale. */
    public static function forSale(int $sale): array
    {
        if (!Schema::hasTable('ra_payment_labels')) return [];
        return DB::table('ra_payment_labels as l')->join('ra_payments as p', 'p.id', '=', 'l.ra_payment_id')->where('p.ra_sale_id', $sale)->pluck('l.label', 'l.ra_payment_id')->all();
    }
}
