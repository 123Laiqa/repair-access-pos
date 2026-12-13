<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Trade POS product lines: parts, accessories and devices, each with its own owner switch.
 *
 * One shared catalogue and stock count per shop. A switch only stops NEW sales and new bulk stock for its
 * line; stock, prices, invoices, open orders, returns and repairs are untouched. Products with no line
 * (for example a repair service or an unclassified item) are never blocked, so the counter keeps working.
 */
final class RaTradeLines
{
    public const LINES = ['part' => 'sell-parts', 'accessory' => 'sell-accessories', 'device' => 'sell-devices'];
    public const NAMES = ['part' => 'Parts', 'accessory' => 'Accessories', 'device' => 'Device'];

    /**
     * Trader presets. Each only sets the three sales switches (the owner can change any of them afterwards);
     * repairs, trade repairs and everything else are left as they are.
     */
    public const PRESETS = [
        'parts_accessories' => ['name' => 'Parts and accessories first', 'example' => 'a parts and accessories supplier',
            'order' => ['part', 'accessory', 'device'], 'switches' => ['sell-parts' => true, 'sell-accessories' => true, 'sell-devices' => false]],
        'devices_accessories' => ['name' => 'Devices and accessories first', 'example' => 'a phone and device shop',
            'order' => ['device', 'accessory', 'part'], 'switches' => ['sell-devices' => true, 'sell-accessories' => true, 'sell-parts' => false]],
    ];

    /** Line of one product row (needs serialized, category, product_line; channel from catalogue details when known). */
    public static function lineOf(object $p, ?string $channel = null): ?string
    {
        $set = $p->product_line ?? null;
        if (is_string($set) && isset(self::LINES[$set])) return $set;
        if ((bool) ($p->serialized ?? false)) return 'device';
        if ($channel === 'accessories') return 'accessory';
        if ($channel === 'buy') return 'device';
        $category = strtolower(trim((string) ($p->category ?? '')));
        if ($category !== '' && preg_match('/^(parts?|spare parts?|repair parts?)\b/', $category)) return 'part';
        if ($category !== '' && preg_match('/^accessor(y|ies)\b/', $category)) return 'accessory';
        return null;
    }

    /** product id => line (or null) for products of one shop. */
    public static function linesFor(int $shop, iterable $products): array
    {
        $list = collect($products)->keyBy('id');
        if ($list->isEmpty()) return [];
        $channels = Schema::hasTable('ra_catalog_product_details')
            ? DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->whereIn('product_id', $list->keys())->pluck('channel', 'product_id')
            : collect();
        return $list->map(fn ($p) => self::lineOf($p, $channels->get($p->id)))->all();
    }

    /** Lines the shop currently sells: ['part' => true, ...]. */
    public static function enabled(int $shop): array
    {
        $states = RaShopFeatures::states($shop);
        return array_map(fn ($f) => (bool) ($states[$f]['enabled'] ?? false), self::LINES);
    }

    /** Refuse new sales or bulk stock of products whose line is switched off. */
    public static function assertAllowed(int $shop, iterable $products, string $field = 'items', string $what = 'sales'): void
    {
        $enabled = self::enabled($shop);
        $blocked = [];
        foreach (self::linesFor($shop, $products) as $id => $line) {
            if ($line !== null && !$enabled[$line]) $blocked[$line][] = collect($products)->firstWhere('id', $id)->name ?? ('#'.$id);
        }
        if (!$blocked) return;
        $parts = [];
        foreach ($blocked as $line => $names) {
            $parts[] = self::NAMES[$line].' '.$what.' are switched off in Manage Features ('.implode(', ', array_slice($names, 0, 3)).(count($names) > 3 ? ' and '.(count($names) - 3).' more' : '').')';
        }
        throw ValidationException::withMessages([$field => implode('. ', $parts).'.']);
    }

    public static function preset(int $shop): ?string
    {
        if (!Schema::hasTable('ra_shop_trade_settings')) return null;
        $p = DB::table('ra_shop_trade_settings')->where('ra_shop_id', $shop)->value('preset');
        return isset(self::PRESETS[$p]) ? $p : null;
    }

    /** Lines in the order the shop's preset shows them. */
    public static function order(int $shop): array
    {
        return self::PRESETS[self::preset($shop)]['order'] ?? ['part', 'accessory', 'device'];
    }

    public static function applyPreset(int $shop, string $preset, int $actor): void
    {
        $def = self::PRESETS[$preset] ?? throw ValidationException::withMessages(['preset' => 'Choose a setup.']);
        DB::transaction(function () use ($shop, $preset, $def, $actor) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $states = RaShopFeatures::states($shop);
            $set = [];
            foreach ($def['switches'] as $feature => $on) {
                if ($on && !($states[$feature]['entitled'] ?? false)) continue; // never switch on outside the plan
                DB::table('ra_feature_preferences')->upsert([['ra_shop_id' => $shop, 'feature' => $feature, 'enabled' => $on]], ['ra_shop_id', 'feature'], ['enabled']);
                $set[$feature] = $on;
            }
            DB::table('ra_shop_trade_settings')->upsert([['ra_shop_id' => $shop, 'preset' => $preset, 'updated_by' => $actor, 'created_at' => now(), 'updated_at' => now()]],
                ['ra_shop_id'], ['preset', 'updated_by', 'updated_at']);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'feature.trade_preset_applied',
                'details' => json_encode(['preset' => $preset, 'switches' => $set]), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }
}
