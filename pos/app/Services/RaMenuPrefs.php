<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shop owner's own sidebar: button order and buttons switched off (owner, 18 Dec 2026).
 * A button that belongs to a shop feature switches that feature off (back on from Manage features);
 * any other button is only hidden from the menu (shown again from Manage features). Overview,
 * Manage features and Settings can't be switched off, so nobody locks themselves out.
 */
class RaMenuPrefs
{
    public const FEATURE = ['checkout' => 'retail-checkout', 'repairs' => 'retail-repairs', 'stock' => 'retail-stock', 'website' => 'retail-website'];
    public const FIXED = ['overview', 'features', 'settings'];

    public static function enabled(): bool
    {
        return (bool) config('ra_starter_menus.edit_enabled') && Schema::hasTable('ra_shop_menu_prefs');
    }

    public static function canEdit(?User $u): bool
    {
        return $u && self::enabled() && $u->ra_role === 'owner' && $u->ra_status === 'active' && empty($u->ra_support_grant_id) && RaStarterMenus::active($u);
    }

    /** @return array{order: list<string>, hidden: list<string>} */
    public static function get(int $shop): array
    {
        $row = self::enabled() ? DB::table('ra_shop_menu_prefs')->where('ra_shop_id', $shop)->first() : null;
        $list = fn ($v) => array_values(array_filter((array) json_decode((string) $v, true), 'is_string'));
        return ['order' => $row ? $list($row->menu_order) : [], 'hidden' => $row ? $list($row->hidden) : []];
    }

    public static function put(int $shop, ?int $user, array $values): void
    {
        $now = now();
        $vals = array_map(fn ($v) => json_encode(array_values(array_unique($v))), $values) + ['updated_by' => $user, 'updated_at' => $now];
        DB::table('ra_shop_menu_prefs')->updateOrInsert(['ra_shop_id' => $shop], $vals + (DB::table('ra_shop_menu_prefs')->where('ra_shop_id', $shop)->exists() ? [] : ['created_at' => $now]));
    }

    /** The starter items in the owner's order, without hidden buttons. */
    public static function apply(User $u, array $items): array
    {
        if (!self::enabled() || !$u->ra_shop_id) return $items;
        $p = self::get((int) $u->ra_shop_id);
        $items = array_values(array_filter($items, fn ($i) => in_array($i['key'], self::FIXED, true) || !in_array($i['key'], $p['hidden'], true)));
        $items = RaShopLayouts::sort($items, RaShopLayouts::current((int) $u->ra_shop_id));
        if (!$p['order']) return $items;
        $rank = array_flip($p['order']);
        $pos = array_flip(array_column($items, 'key'));
        usort($items, fn ($a, $b) => [$rank[$a['key']] ?? 1000 + $pos[$a['key']], $pos[$a['key']]] <=> [$rank[$b['key']] ?? 1000 + $pos[$b['key']], $pos[$b['key']]]);
        return $items;
    }

    /** Buttons this shop has hidden, with names, for Manage features. */
    public static function hiddenFor(User $u): array
    {
        if (!self::enabled() || !$u->ra_shop_id) return [];
        $hidden = self::get((int) $u->ra_shop_id)['hidden'];
        if (!$hidden) return [];
        $names = collect(RaStarterMenus::topItems($u, false))->pluck('label', 'key')->all();
        $out = [];
        foreach ($hidden as $k) $out[$k] = $names[$k] ?? ucfirst(str_replace('-', ' ', $k));
        return $out;
    }

    public static function switchable(string $key): bool
    {
        return !in_array($key, self::FIXED, true);
    }

    public static function featureName(string $key): ?string
    {
        $f = self::FEATURE[$key] ?? null;
        return $f ? (RaShopFeatures::DEFINITIONS[$f]['name'] ?? null) : null;
    }
}
