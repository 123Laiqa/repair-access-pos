<?php

namespace App\Services;

use App\Models\RaShop;
use App\Models\User;
use App\Support\RaRoleSidebarFilter;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Starter menus for new shops (17 Dec brief, item 3).
 * A short flat sidebar: Retail gets Overview, Checkout, Repairs, Stock, Website Management, Marketing, Settings;
 * Trade gets Overview, Trade Orders, Stock, Website Management, Marketing, Settings. Mailbox (when Business Email is on)
 * comes last but one. The owner's last button is Plugins (features, apps and settings pages in one); other staff see Settings.
 * Stock, Trade Orders, Marketing and Settings open full-page lists built from the same full sidebar,
 * after the same role filter, so nobody sees a page they couldn't open before and no page is lost.
 */
class RaStarterMenus
{
    public const STYLES = ['starter_retail', 'starter_trade', 'starter_both'];

    /** Path prefixes that each section page lists. Settings lists everything else. */
    public const SECTIONS = [
        'stock' => ['title' => 'Stock', 'intro' => 'Products, stock levels and stock requests.',
            'paths' => ['/pos/products', '/pos/phones', '/pos/accounts', '/pos/inventory', '/pos/stock', '/pos/stock-tools', '/pos/stocktake', '/pos/damaged-stock', '/pos/stock-requests', '/pos/stock-drafts', '/pos/stock-files']],
        'trade' => ['title' => 'Trade Orders', 'intro' => 'Orders and jobs from the businesses you trade with.',
            'paths' => ['/pos/trade', '/pos/invited-shops', '/pos/trade-buying', '/pos/trade-supplier', '/pos/trade-website', '/pos/supplier-alerts', '/pos/wholesale']],
        'marketing' => ['title' => 'Marketing', 'intro' => 'Promotions, reviews and ways to reach customers.',
            'paths' => ['/pos/marketing', '/pos/discounts', '/pos/aftercare/reviews', '/pos/daily-tips', '/pos/academy', '/pos/trade-signups', '/pos/growth', '/pos/newsletter', '/pos/seo', '/pos/gbp']],
        // Owner, 19 Dec call: Catalogue management lives inside Stock (buttons at the top of the Stock page), not in the
        // sidebar or Settings. It has no sidebar item or section page of its own; its back link goes to Stock.
        'catalogue' => ['title' => 'Catalogue management', 'intro' => 'Device types, brands, models, repair services and buy/sell prices.',
            'paths' => ['/pos/catalog-manager'], 'parent' => 'stock'],
        'settings' => ['title' => 'Settings', 'intro' => 'Every other page you can open, in one searchable list.', 'paths' => []],
    ];

    /** Addresses a section covers. Stock controls (counts and transfers) sit under Stock with simpler screens on. */
    public static function paths(string $section): array
    {
        return array_merge(self::SECTIONS[$section]['paths'], $section === 'stock' && \App\Support\RaSimpler::on() ? ['/pos/stock-controls'] : []);
    }

    public static function available(): bool
    {
        return (bool) config('ra_starter_menus.enabled') && Schema::hasColumn('ra_shops', 'menu_style');
    }

    public static function style(int $shop): ?string
    {
        return Schema::hasColumn('ra_shops', 'menu_style') ? DB::table('ra_shops')->where('id', $shop)->value('menu_style') : null;
    }

    public static function active(?User $u): bool
    {
        if (!$u || !$u->ra_shop_id || $u->ra_role === 'super_admin' || !self::available()) return false;
        $style = self::style((int) $u->ra_shop_id);
        if ($style === null && config('ra_starter_menus.auto_assign', true)) $style = self::adopt((int) $u->ra_shop_id);
        return in_array($style, self::STYLES, true);
    }

    /**
     * A shop still on the old full sidebar because it never had a style picks up the new menu (with Edit menu) on its
     * next page load. Recorded like a ra:menus convert, so `ra:menus --revert` style undo still applies. A shop whose
     * owner chose the full menu ('full') keeps it.
     */
    private static function adopt(int $shop): ?string
    {
        $mode = Schema::hasColumn('ra_shops', 'business_mode') ? (DB::table('ra_shops')->where('id', $shop)->value('business_mode') ?: 'retail') : 'retail';
        $to = ['trade' => 'starter_trade', 'both' => 'starter_both'][$mode] ?? 'starter_retail';
        if (DB::table('ra_shops')->where('id', $shop)->whereNull('menu_style')->update(['menu_style' => $to]) && Schema::hasTable('ra_menu_style_changes')) {
            DB::table('ra_menu_style_changes')->insert(['batch' => 'auto-'.$shop, 'ra_shop_id' => $shop, 'from_style' => null, 'to_style' => $to,
                'action' => 'convert', 'actor' => 'auto: first page load', 'changed_at' => now()]);
        }
        return self::style($shop);
    }

    /** New shops only, and only while the switch is on. Never touches a shop that already has a style. */
    public static function assign(RaShop $shop): void
    {
        if (!self::available()) return;
        $mode = Schema::hasColumn('ra_shops', 'business_mode') ? ($shop->business_mode ?: 'retail') : 'retail';
        DB::table('ra_shops')->where('id', $shop->id)->whereNull('menu_style')
            ->update(['menu_style' => ['trade' => 'starter_trade', 'both' => 'starter_both'][$mode] ?? 'starter_retail']);
    }

    /** Owner switches between the starter menu and the full menu; only shops that were given a starter menu. */
    public static function setStyle(int $shop, bool $starter): void
    {
        $current = self::style($shop);
        abort_unless($current !== null, 404);
        $mode = DB::table('ra_shops')->where('id', $shop)->value('business_mode') ?: 'retail';
        DB::table('ra_shops')->where('id', $shop)->update(['menu_style' => $starter
            ? (['trade' => 'starter_trade', 'both' => 'starter_both'][$mode] ?? 'starter_retail') : 'full']);
    }

    /**
     * Every link the full sidebar shows this person, in order, after the role filter.
     * @return list<array{group: string, text: string, href: string, path: string}>
     */
    public static function links(User $u): array
    {
        $html = RaRoleSidebarFilter::render(view('ra.partials.full_nav')->render(), $u);
        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->loadHTML('<?xml encoding="UTF-8"><div id="r">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            $out = []; $seen = []; $group = 'Workspace';
            foreach ((new DOMXPath($dom))->query('//div[@id="r"]//*[self::a or self::div]') as $n) {
                /** @var DOMElement $n */
                if ($n->tagName === 'div' && str_contains(' '.$n->getAttribute('class').' ', ' nav-label ')) { $group = trim($n->textContent); continue; }
                if ($n->tagName !== 'a' || !$n->getAttribute('href')) continue;
                $href = $n->getAttribute('href');
                $path = rtrim((string) parse_url($href, PHP_URL_PATH), '/') ?: '/';
                if (isset($seen[$path])) continue;
                $seen[$path] = true;
                $icon = $n->getElementsByTagName('span')->item(0);
                if ($icon) $icon->parentNode->removeChild($icon); // only the icon itself: "G" must not vanish from "Connect with Google"
                $text = trim(preg_replace('/\s+/', ' ', $n->textContent));
                if ($text === '') continue;
                $out[] = ['group' => $group === '' ? 'Workspace' : $group, 'text' => $text, 'href' => $href, 'path' => $path];
            }
            return $out;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    /**
     * Where the back link on a page goes (owner, 19 Dec call: "back button on every sub-page"): the nearest page above it in
     * the same section (Bulk edit -> Products, a catalogue page -> Catalogue management), else the section's parent page
     * (Catalogue management -> Stock), else the section page itself. Null when the page is a top sidebar item.
     * @return array{text: string, href: string}|null
     */
    public static function backFor(User $u, string $path, ?string $section, array $tabs): ?array
    {
        $best = null;
        foreach ($tabs as $t) if ($t['path'] !== $path && $t['path'] !== '/pos' && self::under($path, [$t['path']]) && (!$best || strlen($t['path']) > strlen($best['path']))) $best = $t;
        if ($best) return ['text' => $best['text'], 'href' => $best['href']];
        if ($section === null) return null;
        $target = self::SECTIONS[$section]['parent'] ?? $section;
        if ($target === 'settings' && \App\Support\RaPlugins::on($u)) return ['text' => 'Plugins', 'href' => route('ra.features.shop', ['tab' => 'pages'])];
        return Route::has('ra.starter.section') ? ['text' => self::SECTIONS[$target]['title'], 'href' => route('ra.starter.section', ['section' => $target])] : null;
    }

    public static function under(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $p) if ($path === $p || str_starts_with($path, $p.'/')) return true;
        return false;
    }

    /** Links for one section page. Settings gets whatever no other starter item covers. */
    public static function section(User $u, string $section): array
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);
        $links = self::links($u);
        if ($section !== 'settings') return array_values(array_filter($links, fn ($l) => self::under($l['path'], self::paths($section))));
        $taken = array_merge(...array_map(self::paths(...), array_keys(array_diff_key(self::SECTIONS, ['settings' => 1]))));
        $top = array_filter(array_map(fn ($i) => str_starts_with($i['key'], 'page-') ? null : $i['path'], self::topItems($u, false)));
        return array_values(array_filter($links, fn ($l) => !self::under($l['path'], $taken) && !in_array($l['path'], $top, true)));
    }

    /**
     * The starter sidebar items this person can use.
     * @return list<array{key: string, label: string, icon: string, href: string, path: string, active: string}>
     */
    public static function topItems(User $u, bool $checkSections = true, ?array $layout = null): array
    {
        $style = self::style((int) $u->ra_shop_id);
        $retail = $style !== 'starter_trade';
        $trade = $style !== 'starter_retail';
        $route = fn (string $name, array $p = []) => Route::has($name) ? route($name, $p) : null;
        $items = [['overview', 'Overview', '◫', $route('ra.pos'), 'ra.pos']];
        if ($retail) {
            $items[] = ['checkout', 'Checkout', '£', $route('ra.checkout'), 'ra.checkout*'];
            $items[] = ['repairs', 'Repairs', '◇', $route('ra.repairs'), 'ra.repairs*'];
        }
        if ($trade) $items[] = ['trade', 'Trade Orders', '⇄', $route('ra.starter.section', ['section' => 'trade']), 'ra.starter.section'];
        $items[] = ['stock', 'Stock', '▣', $route('ra.starter.section', ['section' => 'stock']), 'ra.starter.section'];
        if ($u->ra_role === 'owner') $items[] = ['website', 'Website Management', '⌘', $route('ra.website.hub'), 'ra.website.hub'];
        $items[] = Marketing\Screens\Screens::for($u) ? ['marketing', 'Marketing', '✺', $route('ra.marketing.screens'), 'ra.marketing.*'] : ['marketing', 'Marketing', '✺', $route('ra.starter.section', ['section' => 'marketing']), 'ra.starter.section'];
        // Owner, 18 Dec 2026: Mailbox and Manage features as their own sidebar buttons.
        if (\App\Services\RaBusinessEmail::enabled() && app(\App\Services\RaBusinessEmail::class)->hasAny($u)) {
            $items[] = ['mailbox', 'Mailbox', '✉', $route('ra.email.index'), 'ra.email.*'];
        }
        if (\App\Services\WhatsApp\RaWhatsAppNumbers::enabled() && in_array($u->ra_role, ['owner', 'manager', 'cashier'], true)) {
            $items[] = ['whatsapp', 'WhatsApp', '✆', $route('ra.whatsapp'), 'ra.whatsapp*'];
        }
        if (\App\Services\WhatsApp\RaWhatsAppPromos::enabled() && in_array($u->ra_role, ['owner', 'manager'], true)) {
            $items[] = ['whatsapp-offers', 'WhatsApp offers', '★', $route('ra.whatsapp.promos'), 'ra.whatsapp.promos*'];
        }
        // Owner, 18 Dec 2026: SPT Manchester's app admin as an "Old dashboard" button (allowlisted shops only).
        if (in_array($u->ra_role, ['owner', 'manager'], true) && \App\Services\Spt\RaSptDashboard::opens((int) $u->ra_shop_id)) {
            $items[] = ['app-dashboard', 'Old dashboard', '▣', $route('ra.spt'), 'ra.spt*'];
        }
        if (\App\Http\Controllers\RaPriceGridController::allowed($u)) $items[] = ['price-grid', 'Price grid', '▦', $route('ra.price-grid'), 'ra.price-grid*'];
        $plugins = \App\Support\RaPlugins::on($u);
        if ($plugins) $items[] = ['features', 'Plugins', '⚙', $route('ra.features.shop'), 'ra.features.*'];
        elseif ($u->ra_role === 'owner' && empty($u->ra_support_grant_id)) $items[] = ['features', 'Manage features', '☰', $route('ra.features.shop'), 'ra.features.*'];
        elseif (RaPluginCards::on($u)) $items[] = ['features', 'Plugins', '⊞', $route('ra.features.shop'), 'ra.features.*'];
        if (!$plugins) $items[] = ['settings', 'Settings', '⚙', $route('ra.starter.section', ['section' => 'settings']), 'ra.starter.section'];

        $out = [];
        foreach ($items as [$key, $label, $icon, $href, $active]) {
            if (!$href) continue;
            $path = rtrim((string) parse_url($href, PHP_URL_PATH), '/') ?: '/';
            // Direct pages go through the same role filter as the full sidebar.
            if (!in_array($key, ['trade', 'stock', 'marketing', 'settings'], true)
                && trim(RaRoleSidebarFilter::render('<a class="nav-link" href="'.e($href).'">x</a>', $u)) === '') continue;
            $out[] = compact('key', 'label', 'icon', 'href', 'path', 'active');
        }
        // Buttons the shop's layout adds. They come from the full sidebar's own links, so role and feature rules still apply.
        $pages = !RaShopLayouts::enabled() ? [] : array_intersect(($layout ?? RaShopLayouts::current((int) $u->ra_shop_id))['menu'], array_keys(config('ra_layouts.pages')));
        $links = $checkSections || $pages ? self::links($u) : [];
        foreach ($pages as $key) {
            [$label, $icon, $path] = config("ra_layouts.pages.$key");
            foreach ($links as $l) if ($l['path'] === $path) $out[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'href' => $l['href'], 'path' => $path, 'active' => ''];
        }
        if ($checkSections) {
            $out = array_values(array_filter($out, function ($i) use ($u, $links) {
                if (!in_array($i['key'], ['trade', 'stock', 'marketing'], true)) return true;
                foreach ($links as $l) if (self::under($l['path'], self::paths($i['key']))) return true;
                return false; // hide an empty section, such as Trade Orders with trade switched off
            }));
        }
        return $out;
    }
}
