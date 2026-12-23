<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Trade POS: named customer price lists at the counter.
 *
 * Which list applies to a counter sale, in order:
 *  1. a one-sale override chosen by an owner or manager;
 *  2. the list saved on the customer;
 *     or, when the customer has none, their customer group's list;
 *  3. the shop's counter default (also used for walk-ins);
 *  4. otherwise the product's retail price, exactly as before.
 * A list price is the product's own price on the list when one is set, else the list's basis price
 * (retail, trade, website or app; a missing price falls back to retail) adjusted by the list's percentage.
 * The price charged is stored on the invoice line, and the list name on the sale, so later list changes never alter it.
 */
final class RaPriceLists
{
    public const BASES = ['retail' => 'Retail price', 'trade' => 'Trade price', 'web' => 'Website price', 'app' => 'App price'];
    public const ROUNDING = ['none' => 'No rounding', 'pound' => 'Nearest £1', '99' => 'Ends in .99'];
    public const MANAGERS = ['owner', 'manager'];

    public static function available(): bool
    {
        return Schema::hasTable('ra_price_lists');
    }

    public static function lists(int $shop, bool $activeOnly = true)
    {
        if (!self::available()) return collect();
        $q = DB::table('ra_price_lists')->where('ra_shop_id', $shop);
        if ($activeOnly) $q->where('active', true);
        return $q->orderBy('name')->get();
    }

    public static function find(int $shop, ?int $id, bool $activeOnly = true): ?object
    {
        if (!$id || !self::available()) return null;
        $q = DB::table('ra_price_lists')->where('ra_shop_id', $shop)->where('id', $id);
        if ($activeOnly) $q->where('active', true);
        return $q->first();
    }

    public static function counterDefault(int $shop): ?object
    {
        if (!self::available()) return null;
        $id = DB::table('ra_shop_trade_settings')->where('ra_shop_id', $shop)->value('counter_price_list_id');
        return self::find($shop, $id ? (int) $id : null);
    }

    /**
     * The list for a counter sale: ['list' => ?object, 'source' => customer|override|counter_default|null].
     * An override must be an active list of this shop; the caller checks the user may override.
     */
    public static function resolve(int $shop, ?int $customerId, ?int $overrideId = null): array
    {
        if (!self::available()) return ['list' => null, 'source' => null];
        if ($overrideId) {
            $list = self::find($shop, $overrideId);
            if (!$list) throw ValidationException::withMessages(['price_list_id' => 'Choose an active price list of this shop.']);
            return ['list' => $list, 'source' => 'override'];
        }
        if ($customerId) {
            $id = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customerId)->value('price_list_id');
            $list = self::find($shop, $id ? (int) $id : null);
            if ($list) return ['list' => $list, 'source' => 'customer'];
            $list = self::find($shop, (int) (\App\Services\Customers\RaCustomerGroups::of($shop, $customerId)->price_list_id ?? 0) ?: null);
            if ($list) return ['list' => $list, 'source' => 'group'];
        }
        $default = self::counterDefault($shop);
        return $default ? ['list' => $default, 'source' => 'counter_default'] : ['list' => null, 'source' => null];
    }

    private static function basePrice(object $p, string $basis): int
    {
        $value = match ($basis) {
            'trade' => $p->trade_price_pence ?? null,
            'web' => $p->website_price_pence ?? null,
            'app' => $p->app_price_pence ?? $p->website_price_pence ?? null,
            default => null,
        };
        return (int) ($value ?? $p->price_pence);
    }

    /** product id => unit price in pence under the list (retail price when no list). */
    public static function prices(int $shop, ?object $list, iterable $products): array
    {
        $products = collect($products)->keyBy('id');
        if (!$list) return $products->map(fn ($p) => (int) $p->price_pence)->all();
        $own = DB::table('ra_price_list_items')->where('price_list_id', $list->id)->where('ra_shop_id', $shop)
            ->whereIn('ra_product_id', $products->keys())->pluck('price_pence', 'ra_product_id');
        // A customer group can take a different percentage off each product category.
        $by = json_decode((string) ($list->by_category ?? ''), true) ?: [];
        return $products->map(function ($p) use ($list, $own, $by) {
            if ($own->has($p->id)) return (int) $own->get($p->id);
            $base = self::basePrice($p, (string) $list->basis);
            $bps = (int) ($by[mb_strtolower(trim((string) ($p->category ?? '')))] ?? $list->adjust_bps);
            if ($bps === 0) return $base;
            return RaBulkPricing::round((int) round($base * (10000 + $bps) / 10000), (string) $list->rounding);
        })->all();
    }

    public static function validateList(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) throw ValidationException::withMessages(['name' => 'Enter a list name (up to 80 characters).']);
        $basis = $input['basis'] ?? 'retail';
        if (!isset(self::BASES[$basis])) throw ValidationException::withMessages(['basis' => 'Choose which price the list starts from.']);
        $percent = $input['percent'] ?? 0;
        if ($percent === null || $percent === '') $percent = 0;
        if (!is_numeric($percent) || (float) $percent < -90 || (float) $percent > 500) throw ValidationException::withMessages(['percent' => 'Enter a percentage between -90 and 500.']);
        $rounding = $input['rounding'] ?? 'none';
        if (!isset(self::ROUNDING[$rounding])) $rounding = 'none';
        return ['name' => $name, 'basis' => $basis, 'adjust_bps' => (int) round((float) $percent * 100), 'rounding' => $rounding];
    }
}
