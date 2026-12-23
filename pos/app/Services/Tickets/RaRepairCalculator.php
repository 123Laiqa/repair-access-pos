<?php

namespace App\Services\Tickets;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Works out a repair price from the part, the time and the shop's own rates. All amounts are pence. */
final class RaRepairCalculator
{
    public const ROUNDING = ['none' => 'No rounding', 'pound' => 'Up to the next £1', 'five' => 'Up to the next £5', '99' => 'Up to the next .99'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_repair_calculator_settings') && RaShopFeatures::allows($shop, 'repair-calculator');
    }

    public static function settings(int $shop): object
    {
        return DB::table('ra_repair_calculator_settings')->where('ra_shop_id', $shop)->first()
            ?? (object) ['hour_pence' => 3000, 'markup_bps' => 5000, 'least_pence' => 0, 'add_vat' => false, 'rounding' => 'none'];
    }

    /** $part: what the part costs the shop, before VAT if the shop claims VAT back. */
    public static function price(object $s, int $part, int $minutes): array
    {
        $parts = $part + (int) round($part * $s->markup_bps / 10000);
        $labour = (int) round($minutes * $s->hour_pence / 60);
        $net = max($parts + $labour, (int) $s->least_pence);
        $price = $s->add_vat ? (int) round($net * 1.2) : $net;
        $price = match ($s->rounding) {
            'pound' => (int) ceil($price / 100) * 100, 'five' => (int) ceil($price / 500) * 500,
            '99' => $price ? (int) ceil(($price + 1) / 100) * 100 - 1 : 0, default => $price,
        };
        $vat = $s->add_vat ? $price - (int) round($price / 1.2) : 0;
        $left = $price - $vat - $part;
        return ['price' => $price, 'vat' => $vat, 'parts' => $parts, 'labour' => $labour, 'left' => $left, 'margin' => $price - $vat > 0 ? round($left * 100 / ($price - $vat), 1) : 0, 'least' => $parts + $labour < (int) $s->least_pence];
    }
}
