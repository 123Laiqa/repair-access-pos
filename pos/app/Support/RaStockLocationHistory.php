<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Location labels for ledger and receipt reads. Operational permissions use RaBranch. */
final class RaStockLocationHistory
{
    public static function forShop(int $shopId): Builder
    {
        if (Schema::hasTable('ra_stock_locations')) {
            return DB::table('ra_stock_locations')->where('ra_shop_id', $shopId)
                ->select('id', 'ra_shop_id', 'name', 'retired_at');
        }

        return DB::table('ra_branches')->where('ra_shop_id', $shopId)
            ->select('id', 'ra_shop_id', 'name')->selectRaw('NULL AS retired_at');
    }
}
