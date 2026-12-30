<?php

namespace App\Support;

use App\Models\User;
use App\Services\RaStarterMenus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Owner, 22 Dec call: one button instead of Settings and Manage features. The "Plugins" page works like WordPress's Add Plugins:
 * one search over every feature switch, every app the shop can connect and every settings page. Shop owners only; other staff
 * can't switch features, so they keep the Settings list. RA_PLUGINS_PAGE=false brings the two old pages back.
 */
final class RaPlugins
{
    public static function on(?User $u): bool
    {
        return config('ra_starter_menus.plugins_page') && $u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id
            && empty($u->ra_support_grant_id) && Route::has('ra.features.shop')
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    /** Feature cards by group: a one-sentence summary, the rest of the wording, and what is stopping it working (if anything). */
    public static function features(array $states, array $connections): array
    {
        $out = [];
        $name = fn ($k) => RaShopFeatures::DEFINITIONS[$k]['name'];
        foreach (RaShopFeatures::GROUPS as $group => $keys) foreach ($keys as $key) {
            if (!($f = $states[$key] ?? null) || \App\Services\RaAppWeb::webOnly($f['name'].' '.$f['description'])) continue;
            [$short, $more] = array_pad(preg_split('/(?<=[.])\s+/', $f['description'], 2), 2, '');
            $off = array_map($name, array_filter(RaShopFeatures::DEPENDS[$key] ?? [], fn ($d) => !($states[$d]['enabled'] ?? false)));
            $paused = $f['entitled'] && $f['preferred'] && !$f['enabled'];
            $note = !$f['entitled'] ? 'Not in your plan.' : ($paused ? 'Paused until '.implode(' and ', $off).' is on.' : (!$f['preferred'] && $off ? 'Also needs '.implode(' and ', $off).'.' : null));
            if (in_array($key, RaShopFeatures::WIND_DOWN, true)) $more = trim($more.' When off, no new jobs can start; existing jobs can still be finished.');
            $route = RaShopFeatures::SETTINGS[$key] ?? null;
            $out[$group][] = ['key' => $key, 'name' => $f['name'], 'short' => $short, 'more' => $more, 'note' => $note, 'entitled' => $f['entitled'],
                'preferred' => $f['preferred'], 'status' => $f['enabled'] ? 'on' : 'off', 'connection' => $connections[$key] ?? null,
                'settings' => $f['enabled'] && $route && Route::has($route) ? route($route) : null];
        }
        return $out;
    }

    /** Settings pages, without links back to this page. */
    public static function pages(User $u): array
    {
        $skip = array_map(fn ($url) => rtrim((string) parse_url($url, PHP_URL_PATH), '/'), [route('ra.features.shop'), route('ra.starter.section', 'settings')]);
        $pages = array_values(array_filter(RaStarterMenus::section($u, 'settings'), fn ($l) => !in_array($l['path'], $skip, true)));
        // Collection, on-site and postal services were listed on the old Manage features page; they are set up here.
        if (Route::has('ra.website.settings.services') && RaShopFeatures::allows((int) $u->ra_shop_id, 'retail-website'))
            $pages[] = ['group' => 'Delivery', 'text' => 'Services & charges (collection, on-site, postal)', 'href' => $url = route('ra.website.settings.services'), 'path' => (string) parse_url($url, PHP_URL_PATH)];
        if (\App\Services\RaShopLayouts::canChoose($u))
            $pages[] = ['group' => 'Look and menu', 'text' => 'POS layout (menu and screen style)', 'href' => $url = route('ra.layouts'), 'path' => (string) parse_url($url, PHP_URL_PATH)];
        return $pages;
    }
}
