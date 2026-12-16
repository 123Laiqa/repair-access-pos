<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Competitor gaps batch 6: multibuy offers that apply by themselves at the till.
 * "free": buy X get Y free; in each group of X+Y units the cheapest Y are free.
 * "bundle": X for a set price; the dearest units in the cart are grouped first, so the customer saves the most.
 * Like price lists and discounts, the saving lowers in-memory unit prices before VAT, so VAT, refunds,
 * loyalty and commission follow what was paid. Unit prices are rounded down, so the customer never pays more
 * than the offer says (they may save up to a penny per unit more).
 */
class RaMultibuy
{
    public const MAX_UNITS = 500;

    public static function available(): bool
    {
        return (bool) config('ra_till_discounts.multibuy_enabled') && Schema::hasTable('ra_multibuy_offers');
    }

    public static function live(int $shop): Collection
    {
        if (!self::available()) return collect();
        $today = now('Europe/London')->toDateString();
        return DB::table('ra_multibuy_offers')->where('ra_shop_id', $shop)->where('active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->orderBy('id')->get();
    }

    public static function describe(object $o): string
    {
        $on = $o->ra_product_id ? (DB::table('ra_products')->where('id', $o->ra_product_id)->value('name') ?: 'one product') : ($o->category ?: 'anything');
        return $o->kind === 'free'
            ? "Buy {$o->buy_qty} get {$o->free_qty} free on {$on}"
            : "{$o->buy_qty} for £".number_format($o->bundle_pence / 100, 2)." on {$on}";
    }

    public static function save(int $shop, array $d, int $user): int
    {
        $kind = $d['kind'];
        $buy = (int) $d['buy_qty'];
        $free = $kind === 'free' ? (int) ($d['free_qty'] ?? 0) : 0;
        $bundle = $kind === 'bundle' ? (int) round(((float) ($d['bundle_price'] ?? 0)) * 100) : 0;
        if ($kind === 'free' && $free < 1) throw ValidationException::withMessages(['free_qty' => 'Say how many are free.']);
        if ($kind === 'bundle' && ($buy < 2 || $bundle < 1)) throw ValidationException::withMessages(['bundle_price' => 'A bundle needs at least 2 items and a price.']);
        $product = !empty($d['product_sku']) ? DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', trim($d['product_sku']))->value('id') : null;
        if (!empty($d['product_sku']) && !$product) throw ValidationException::withMessages(['product_sku' => 'No product has that SKU.']);
        $id = DB::table('ra_multibuy_offers')->insertGetId(['ra_shop_id' => $shop, 'name' => trim($d['name']), 'kind' => $kind, 'buy_qty' => $buy, 'free_qty' => $free,
            'bundle_pence' => $bundle, 'ra_product_id' => $product, 'category' => $product ? null : (trim((string) ($d['category'] ?? '')) ?: null),
            'starts_on' => $d['starts_on'] ?? null, 'ends_on' => $d['ends_on'] ?? null, 'stack_with_codes' => (bool) ($d['stack_with_codes'] ?? false),
            'active' => true, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => 'discounts.multibuy_created',
            'details' => json_encode(['offer_id' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    public static function toggle(int $shop, int $id, int $user): void
    {
        $o = DB::table('ra_multibuy_offers')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($o, 404);
        DB::table('ra_multibuy_offers')->where('id', $id)->update(['active' => !$o->active, 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => 'discounts.multibuy_'.($o->active ? 'paused' : 'resumed'),
            'details' => json_encode(['offer_id' => $id]), 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function matches(object $offer, object $product): bool
    {
        if ($offer->ra_product_id) return (int) $offer->ra_product_id === (int) $product->id;
        if ($offer->category) return mb_strtolower(trim((string) $product->category)) === mb_strtolower(trim($offer->category));
        return true;
    }

    /**
     * Apply live offers to a new counter sale. Each product joins at most one offer (the oldest that matches).
     * Lowers $products' price_pence in memory and returns what to record once the sale exists.
     */
    public static function apply(int $shop, Collection $products, array $items): array
    {
        $offers = self::live($shop);
        if ($offers->isEmpty()) return [];
        if (DB::transactionLevel() < 1) throw new \LogicException('Multibuy offers must be applied inside the sale transaction.');
        $qty = [];
        foreach ($items as $i) $qty[(int) $i['product_id']] = ($qty[(int) $i['product_id']] ?? 0) + (int) $i['quantity'];
        $taken = [];
        $applied = [];
        foreach ($offers as $o) {
            $ids = [];
            foreach ($qty as $pid => $q) if (!isset($taken[$pid]) && isset($products[$pid]) && $q > 0 && self::matches($o, $products[$pid])) $ids[] = $pid;
            if (!$ids) continue;
            $units = [];
            foreach ($ids as $pid) for ($n = 0; $n < $qty[$pid] && count($units) <= self::MAX_UNITS; $n++) $units[] = (int) $products[$pid]->price_pence;
            if (count($units) > self::MAX_UNITS) continue;
            if ($o->kind === 'free') {
                $groups = intdiv(count($units), (int) $o->buy_qty + (int) $o->free_qty);
                sort($units);
                $saving = array_sum(array_slice($units, 0, $groups * (int) $o->free_qty));
            } else {
                $groups = intdiv(count($units), (int) $o->buy_qty);
                rsort($units);
                $saving = array_sum(array_slice($units, 0, $groups * (int) $o->buy_qty)) - $groups * (int) $o->bundle_pence;
            }
            if ($groups < 1 || $saving <= 0) continue;
            // Share the saving across the products in proportion to what they cost in the cart.
            $base = 0;
            foreach ($ids as $pid) $base += (int) $products[$pid]->price_pence * $qty[$pid];
            $given = 0;
            foreach ($ids as $pid) {
                $share = intdiv($saving * (int) $products[$pid]->price_pence * $qty[$pid] + $base - 1, $base); // round up
                $perUnit = min((int) $products[$pid]->price_pence, intdiv($share + $qty[$pid] - 1, $qty[$pid]));
                $products[$pid]->price_pence = (int) $products[$pid]->price_pence - $perUnit;
                $given += $perUnit * $qty[$pid];
                $taken[$pid] = true;
            }
            $applied[] = ['offer' => $o, 'groups' => $groups, 'discount_pence' => $given];
        }
        return $applied;
    }

    public static function blocksCodes(array $applied): ?string
    {
        foreach ($applied as $a) if (!$a['offer']->stack_with_codes) return $a['offer']->name;
        return null;
    }

    public static function record(int $shop, int $saleId, array $applied, int $userId): void
    {
        foreach ($applied as $a) {
            DB::table('ra_sale_multibuys')->insert(['ra_shop_id' => $shop, 'ra_sale_id' => $saleId, 'ra_multibuy_offer_id' => (int) $a['offer']->id,
                'name' => $a['offer']->name, 'groups' => $a['groups'], 'discount_pence' => $a['discount_pence'], 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($applied) DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $userId, 'action' => 'sale.multibuy',
            'details' => json_encode(['sale_id' => $saleId, 'offers' => array_map(fn ($a) => ['id' => (int) $a['offer']->id, 'saved' => $a['discount_pence']], $applied)]),
            'created_at' => now(), 'updated_at' => now()]);
    }

    public static function forSale(int $saleId): Collection
    {
        return Schema::hasTable('ra_sale_multibuys') ? DB::table('ra_sale_multibuys')->where('ra_sale_id', $saleId)->get() : collect();
    }
}
