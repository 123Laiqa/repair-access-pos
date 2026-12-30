<?php

namespace App\Services\Phones;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The till charges the price beside the IMEI, as a bulk sale, the trade price list and the trade website already do (owner, 30 Dec 2026).
 * A phone without a price of its own keeps the product's price or the customer's price list. Only while GridPhones is on for the shop.
 */
final class PhoneTill
{
    /** Added to a line's number while offers and discounts are worked out, so that two phones of one kind can have two prices. */
    private const LINE = 4000000000;

    /** @return array<int|string, int> line => the phone's own price, for lines with an IMEI that has one */
    public static function own(int $shop, array $items): array
    {
        $want = [];
        foreach ($items as $n => $i) if ((int) ($i['product_id'] ?? 0) > 0 && ($s = trim((string) ($i['serial'] ?? ''))) !== '') $want[$n] = [(int) $i['product_id'], mb_strtoupper($s)];
        if (!$want || !GridPhones::on($shop)) return [];
        $has = self::prices($shop, array_map(fn ($i) => trim((string) ($i['serial'] ?? '')), $items));
        $out = [];
        foreach ($want as $n => [$product, $serial]) if (($has[$serial]['i'] ?? 0) === $product) $out[$n] = $has[$serial]['p'];
        return $out;
    }

    /** @return array<string, array{i: int, p: int}> IMEI => its product and its own price */
    public static function prices(int $shop, array $serials, ?int $branch = null): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_filter($serials, fn ($s) => $s !== ''))), 500) as $some)
            foreach (DB::table('ra_serial_units as u')->join('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->where('u.ra_shop_id', $shop)->when($branch, fn ($q) => $q->where('u.ra_branch_id', $branch))->whereIn('u.serial', $some)->whereNotNull('i.sale_pence')->get(['u.serial', 'u.ra_product_id', 'i.sale_pence']) as $u)
                $out[mb_strtoupper(trim($u->serial))] = ['i' => (int) $u->ra_product_id, 'p' => (int) $u->sale_pence];
        return $out;
    }

    /**
     * Each of those lines gets a copy of its product with its own price, so offers and discounts work on what the phone costs.
     * @return array{0: array, 1: Collection} the lines and products to work offers and discounts out on
     */
    public static function split(array $items, Collection $products, array $own): array
    {
        $all = collect($products->all());
        foreach (array_keys($own) as $at => $n) {
            $p = clone $products[(int) $items[$n]['product_id']];
            $p->price_pence = $own[$n];
            $all->put($items[$n]['product_id'] = self::LINE + $at, $p);
        }
        return [$items, $all];
    }

    /** What each of those lines costs once offers and discounts are taken off. */
    public static function after(array $own, Collection $all): array
    {
        foreach (array_keys($own) as $at => $n) $own[$n] = (int) $all[self::LINE + $at]->price_pence;
        return $own;
    }
}
