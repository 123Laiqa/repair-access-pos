<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RepairBookingOffers
{
    public const NAMES = ['protector' => 'Screen protector', 'cover' => 'Phone cover'];

    public static function forRow(?object $row): array
    {
        $offers = [];
        foreach (self::NAMES as $id => $name) {
            $regular = $row->{$id.'_pence'} ?? null;
            if ($regular === null || !$row->{$id.'_enabled'}) continue;
            $offers[$id] = ['id' => $id, 'name' => $name, 'regular_pence' => (int)$regular,
                'price_pence' => intdiv((int)$regular + 1, 2)];
        }
        return $offers;
    }

    public static function selected(int $shop, int $model, array $ids): array
    {
        if (!$ids) return [];
        $row = DB::table('ra_repair_booking_offers')->where(['ra_shop_id'=>$shop,'device_id'=>$model])->lockForUpdate()->first();
        $offers = self::forRow($row);
        $selected = [];
        foreach ($ids as $id) {
            if (!isset($offers[$id])) throw ValidationException::withMessages(['addons'=>'An offer has changed. Refresh the booking to see current options.']);
            $selected[] = $offers[$id];
        }
        return $selected;
    }
}
