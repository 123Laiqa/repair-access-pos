<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaPlugins;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS layouts (owner, 22 Dec call). A layout is a menu order, extra menu buttons and the features it uses; features stay
 * ordinary plugins. Each layout keeps the shop's own menu changes, so switching back brings them back. Changing layout
 * never switches a feature off and never touches stock, prices or sales.
 */
final class RaShopLayouts
{
    public static function enabled(): bool
    {
        return (bool) config('ra_layouts.themes') && RaStarterMenus::available() && RaMenuPrefs::enabled() && Schema::hasTable('ra_shop_layouts');
    }

    public static function canChoose(?User $u): bool
    {
        return self::enabled() && RaPlugins::on($u);
    }

    private static function row(int $shop): ?object
    {
        return self::enabled() ? DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->first() : null;
    }

    /** The layout this shop has saved. */
    public static function saved(int $shop): string
    {
        $key = self::row($shop)->layout ?? null;
        return isset(config('ra_layouts.list')[$key]) ? $key : 'standard';
    }

    /** The layout on this person's screen: the one the owner is trying out, or the shop's own. */
    public static function key(int $shop): string
    {
        return self::trying($shop) ?? self::saved($shop);
    }

    /** A layout the owner is trying: only on their own screen, only until they stop, and never saved to the shop. */
    public static function trying(int $shop): ?string
    {
        $r = request();
        $t = $r->hasSession() ? $r->session()->get('ra_layout_try') : null;
        $u = $t ? $r->user() : null;
        return $u && ($t['user'] ?? 0) === (int) $u->id && ($t['shop'] ?? 0) === $shop && (int) $u->ra_shop_id === $shop
            && isset(config('ra_layouts.list')[$t['key'] ?? '']) && self::canChoose($u) ? $t['key'] : null;
    }

    /** 2 for the redrawn layouts, 1 for a shop that chose its layout before them and has not moved over. */
    public static function edition(int $shop): int
    {
        if (self::trying($shop)) return 2;
        $row = self::row($shop);
        return $row && (int) ($row->edition ?? 1) === 1 && !isset(config('ra_layouts2.new')[$row->layout]) ? 1 : 2;
    }

    public static function current(int $shop): array
    {
        $key = self::key($shop);
        $own = $key === 'standard' || self::trying($shop) ? null : json_decode((string) (self::row($shop)->custom ?? ''), true);
        // A shop moving over can keep its old button order and basket side on top of one of our layouts.
        return array_merge(self::def($key, self::edition($shop)), $own ? array_intersect_key($own, ['menu' => 1, 'basket_left' => 1, 'big_tiles' => 1]) : []);
    }

    /** One layout with every placement filled in. */
    public static function def(string $key, int $edition = 2): array
    {
        $two = $edition === 2 ? config("ra_layouts2.list.$key") : null;
        return ($two ? ['two' => true, 'key' => $key] + $two + config('ra_layouts2.places') : ['two' => false, 'key' => $key])
            + config("ra_layouts.list.$key") + config('ra_layouts.places') + ['features' => [], 'big_tiles' => false, 'basket_left' => false, 'pay_step' => false, 'work_tabs' => false];
    }

    /** A second edition layout in the words the till page already uses, plus what its script needs. */
    public static function till(array $l): array
    {
        $u = auth()->user();
        $looks = \App\Support\RaLayoutLook::class;
        return array_merge($l, [
            'categories' => $l['groups'] === 'none' || $l['sale'] !== 'tiles' ? 'none' : 'two',
            'products' => $l['sale'] !== 'tiles' ? 'search' : ($l['tile'] === 'list' ? 'list' : 'tiles'),
            'pay_step' => ['now' => false, 'save' => 'save', 'bar' => 'bar'][$l['pay']] ?? true,
            'actions' => in_array($l['at'], ['bottom', 'side'], true) && $l['acts'] ? $l['at'] : 'none',
            'keypad' => in_array('pad', $l['tabs'], true) ? 'none' : $l['pad'], 'big_tiles' => false,
            'js' => ['sale' => $l['sale'], 'groups' => $l['groups'], 'tile' => $l['tile'], 'tabs' => $l['tabs'], 'pay' => $l['pay'], 'hues' => $looks::tiles($l['look']),
                'popular' => $l['sale'] === 'tiles' ? RaLayoutPages::popular((int) $u->ra_shop_id, \App\Support\RaActiveBranch::allowed($u)->pluck('id')->all()) : []],
        ]);
    }

    /** The layout this person's shop works in; the standard one for anyone without a shop or with layouts switched off. */
    public static function for(?User $u): array
    {
        return $u && $u->ra_shop_id && RaStarterMenus::active($u) ? self::current((int) $u->ra_shop_id) : self::def('standard');
    }

    /** The page people land on after signing in, if this person may open it. */
    public static function startPage(User $u): ?string
    {
        $start = self::for($u)['start'];
        foreach ($start === 'overview' ? [] : RaStarterMenus::topItems($u) as $i) if ($i['key'] === $start) return $i['href'];
        return null;
    }

    /** Features this layout would switch on: in the shop's plan and off now. key => name */
    public static function toSwitchOn(int $shop, string $layout): array
    {
        $states = RaShopFeatures::states($shop);
        $out = [];
        foreach (self::def($layout)['features'] as $f) if (($states[$f]['entitled'] ?? false) && !$states[$f]['preferred']) $out[$f] = $states[$f]['name'];
        return $out;
    }

    /** @param list<string> $features the ones the owner left ticked */
    public static function choose(User $u, string $layout, array $features): void
    {
        $shop = (int) $u->ra_shop_id;
        DB::transaction(function () use ($u, $shop, $layout, $features) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $on = array_intersect($features, array_keys(self::toSwitchOn($shop, $layout)));
            if ($on) app(RaFeaturePreferences::class)->apply($shop, (int) $u->id, array_fill_keys($on, true), null, ['layout' => $layout]);
            $from = self::saved($shop);
            session()->forget('ra_layout_try');
            if (RaStarterMenus::style($shop) === 'full') RaStarterMenus::setStyle($shop, true);
            if (DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->value('custom')) DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->update(['custom' => null]);
            if ($from !== $layout) {
                $menus = json_decode((string) DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->value('menus'), true) ?: [];
                $menus[$from] = RaMenuPrefs::get($shop);
                $mine = $menus[$layout] ?? ['order' => [], 'hidden' => []];
                RaMenuPrefs::put($shop, (int) $u->id, ['menu_order' => $mine['order'], 'hidden' => $mine['hidden']]);
                $row = ['layout' => $layout, 'menus' => json_encode($menus), 'updated_by' => $u->id, 'updated_at' => now()];
                DB::table('ra_shop_layouts')->updateOrInsert(['ra_shop_id' => $shop], $row + (DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->exists() ? [] : ['created_at' => now()]));
            }
            if (Schema::hasColumn('ra_shop_layouts', 'edition')) DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->update(['edition' => 2]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $u->id, 'action' => 'layout.changed',
                'details' => json_encode(['from' => $from, 'to' => $layout, 'switched_on' => array_values($on)]), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    /** Menu button names for a layout, as this person would see them. */
    public static function menuNames(User $u, string|array $layout): array
    {
        return self::namesFor(is_array($layout) ? $layout : self::def($layout), self::everyItem($u));
    }

    /** Every button any layout could show this person. Worked out once, then used for each layout on the page. */
    public static function everyItem(User $u): array
    {
        return RaStarterMenus::topItems($u, true, ['menu' => array_keys(config('ra_layouts.pages'))]);
    }

    public static function namesFor(array $def, array $items): array
    {
        $items = array_filter($items, fn ($i) => !str_starts_with($i['key'], 'page-') || in_array($i['key'], $def['menu'], true));
        return array_column(self::sort(array_values($items), $def), 'label', 'key');
    }

    /** The layout's own button order; the other buttons follow in their usual order. */
    public static function sort(array $items, array $layout): array
    {
        $rank = array_flip($layout['menu']);
        if (!$rank) return $items;
        $pos = array_flip(array_column($items, 'key'));
        usort($items, fn ($a, $b) => [$rank[$a['key']] ?? 1000, $pos[$a['key']]] <=> [$rank[$b['key']] ?? 1000, $pos[$b['key']]]);
        return $items;
    }
}
