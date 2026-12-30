<?php
namespace App\Services;

use App\Services\AgentPro\EvaVoice;
use App\Services\RepairPrices\RaRepairPriceSheet;
use App\Support\RaDedicatedStorefront;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Screen protector and cover offered with a repair. A model can have its own regular price (customers pay half of it).
 * With RA_REPAIR_EXTRAS_SHOPS, on the shop's test websites, every other phone and tablet gets the shop-wide prices,
 * charged exactly as saved, and a lower price for the two together.
 */
final class RepairBookingOffers
{
    public const NAMES = ['protector' => 'Screen protector', 'cover' => 'Phone cover'];

    /** The shop-wide prices are switched on for this shop. */
    public static function on(int $shop): bool
    {
        return EvaVoice::named((string) config('ra_repair_extras.shops'), $shop);
    }

    /** The shop's own prices, or the starting ones. Null means that item (or the lower price for both) is not offered. */
    public static function prices(int $shop, bool $lock = false): array
    {
        $row = DB::table('ra_repair_booking_prices')->where('ra_shop_id', $shop)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $prices = [];
        foreach (['protector', 'cover', 'both'] as $id) {
            $pence = $row ? $row->{$id.'_pence'} : config('ra_repair_extras.'.$id.'_pence');
            $prices[$id] = $pence === null ? null : (int) $pence;
        }
        return $prices;
    }

    /** The prices for the website being served, or null when only prices set for one model count. */
    public static function websitePrices(int $shop, bool $lock = false): ?array
    {
        return self::on($shop) && RaDedicatedStorefront::testAddress() ? self::prices($shop, $lock) : null;
    }

    /** "phone", "tablet" or "iPad"; null for anything else a shop repairs. */
    public static function device(?string $type, string $model): ?string
    {
        $text = $type.' '.$model;
        $kind = RaRepairPriceSheet::type((string) $type, $model);
        if ($kind === 'tablet') return stripos($text, 'ipad') !== false ? 'iPad' : 'tablet';
        return $kind === 'phone' && !preg_match('/head(phone|set)|ear(phone|bud|pod)|airpod|ipod|speaker|gaming|\bgames?\b|\bswitch\b|controller|drone|scooter|printer|kindle|e-?reader|\bcameras?\b|\btvs?\b|television/i', $text)
            ? 'phone' : null;
    }

    public static function names(?string $device): array
    {
        return array_merge(self::NAMES, ['cover' => ($device === 'iPad' ? 'iPad' : ucfirst($device ?? 'phone')).' cover']);
    }

    /** How one item is set for one model: "own" price, "off", or "shop" when the shop never set it there. */
    public static function mode(?object $row, string $id): string
    {
        if (($row->{$id.'_pence'} ?? null) === null) return 'shop';
        return $row->{$id.'_enabled'} ? 'own' : 'off';
    }

    public static function forRow(?object $row, ?array $prices = null, ?string $device = null): array
    {
        $names = $prices === null ? self::NAMES : self::names($device);
        $offers = [];
        foreach (array_keys(self::NAMES) as $id) {
            $mode = self::mode($row, $id);
            if ($mode === 'own') {
                $regular = (int) $row->{$id.'_pence'};
                $offers[$id] = ['id' => $id, 'name' => $names[$id], 'regular_pence' => $regular, 'price_pence' => intdiv($regular + 1, 2)];
            } elseif ($mode === 'shop' && $device !== null && ($prices[$id] ?? null) !== null) {
                $offers[$id] = ['id' => $id, 'name' => $names[$id], 'regular_pence' => $prices[$id], 'price_pence' => $prices[$id]];
            }
        }
        return $offers;
    }

    /** The two together at the lower price. Only when both are at the shop-wide price: a model's own price is left alone. */
    public static function both(?object $row, ?array $prices, ?string $device): ?array
    {
        if ($device === null || !isset($prices['protector'], $prices['cover'], $prices['both'])
            || self::mode($row, 'protector') !== 'shop' || self::mode($row, 'cover') !== 'shop') return null;
        $apart = $prices['protector'] + $prices['cover'];
        return ['id' => 'both', 'name' => 'Screen protector and '.$device.' cover',
            'regular_pence' => $apart, 'price_pence' => min($apart, $prices['both'])];
    }

    /** What the website is told about one repair model. */
    public static function forWebsite(?object $row, ?array $prices, ?string $type, string $model): array
    {
        $device = $prices === null ? null : self::device($type, $model);
        $out = ['repairOffers' => array_values(self::forRow($row, $prices, $device))];
        if ($device !== null) $out['repairOffersFor'] = $device;
        if ($both = self::both($row, $prices, $device)) $out['repairOffersBoth'] = $both;
        return $out;
    }

    /** The lines to charge for what the customer chose. The two together are one line at the lower price. */
    public static function selected(int $shop, int $model, array $ids, ?string $type = null, string $name = ''): array
    {
        if (!$ids) return [];
        $row = DB::table('ra_repair_booking_offers')->where(['ra_shop_id'=>$shop,'device_id'=>$model])->lockForUpdate()->first();
        $prices = self::websitePrices($shop, true);
        $device = $prices === null ? null : self::device($type, $name);
        $offers = self::forRow($row, $prices, $device);
        $selected = [];
        foreach ($ids as $id) {
            if (!isset($offers[$id])) throw ValidationException::withMessages(['addons'=>'An offer has changed. Refresh the booking to see current options.']);
            $selected[$id] = $offers[$id];
        }
        $both = count($selected) === 2 ? self::both($row, $prices, $device) : null;
        return $both ? [$both] : array_values($selected);
    }
}
