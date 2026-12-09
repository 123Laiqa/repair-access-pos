<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Units held at a sending branch for approved stock requests (Q-STK-3). Every place that asks
 * "how much can I still sell or remove here" subtracts these alongside online-order reservations.
 * A hold past its expiry no longer counts; `ra:stock-holds:expire` then records the release.
 */
final class RaStockRequestHolds
{
    private static function ready(): bool
    {
        return Schema::hasTable('ra_stock_request_holds');
    }

    public static function active()
    {
        return DB::table('ra_stock_request_holds')->where('status', 'held')->where('expires_at', '>', now());
    }

    public static function held(int $shop, int $branch, int $product, ?int $exceptRequest = null, bool $lock = false): int
    {
        if (!self::ready()) return 0;
        $q = self::active()->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $product)
            ->when($exceptRequest, fn ($w) => $w->where('ra_stock_request_id', '!=', $exceptRequest));
        if ($lock) $q->lockForUpdate();

        return (int) $q->sum('quantity');
    }

    /** @return array<string,int> keyed "product:branch" */
    public static function byProductBranch(int $shop, array $branches, array $products): array
    {
        if (!self::ready() || !$branches || !$products) return [];
        return self::active()->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('ra_product_id', $products)
            ->groupBy('ra_product_id', 'ra_branch_id')->selectRaw('ra_product_id, ra_branch_id, SUM(quantity) AS held')->get()
            ->mapWithKeys(fn ($r) => [$r->ra_product_id . ':' . $r->ra_branch_id => (int) $r->held])->all();
    }

    /** Subquery for a per-row "held" column, correlated to an `ra_stocks` alias. */
    public static function subquery(string $alias = 's'): \Closure
    {
        return function ($q) use ($alias) {
            $q->from('ra_stock_request_holds as h')->whereColumn('h.ra_shop_id', "$alias.ra_shop_id")->whereColumn('h.ra_branch_id', "$alias.ra_branch_id")
                ->whereColumn('h.ra_product_id', "$alias.ra_product_id")->where('h.status', 'held')->where('h.expires_at', '>', now())
                ->selectRaw('COALESCE(SUM(h.quantity), 0)');
        };
    }
}
