<?php

namespace App\Services\AgentPro;

use App\Http\Controllers\RaPhoneGridController;
use App\Services\Phones\{GridPhones, PhoneMenu, PhoneRules};
use Illuminate\Support\Facades\{DB, Route};

/**
 * Eva on the phone trader menu (owner, 30 Dec 2026): its words and which page is for what, only where the switch names the shop. Her saves
 * of stock and prices there are a switch of their own, off until she passes her test (resources/eva/exams/phone-trader.json).
 */
final class EvaPhones
{
    private const FIND = ['Accounts' => 'q', 'Phone prices' => 'q', 'Inventory' => 'q', 'Products' => 'q', 'Phones by IMEI' => 'f[model]', 'All IMEIs' => 'f[model]'];

    /** Does she know the menu here? */
    public static function knows(object $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager'], true) && EvaVoice::named((string) config('ra_phone_layout.eva'), (int) $u->ra_shop_id) && PhoneMenu::on($u);
    }

    public static function saves(object $u): bool
    {
        return EvaVoice::named((string) config('ra_phone_layout.eva_changes'), (int) $u->ra_shop_id);
    }

    /** Addresses the person saves themselves here. @return list<string> */
    public static function waits(?object $u): array
    {
        return $u && PhoneMenu::on($u) && !self::saves($u) ? config('ra_phone_layout.eva_waits') : [];
    }

    /** Pages of this menu under names that say which is which, and the search each one has. @return array<string, array> */
    public static function pages(object $u): array
    {
        if (!self::knows($u)) return [];
        $out = []; $menu = [];
        foreach (PhoneMenu::groups($u) as $g) foreach ($g['items'] as $i) if (isset($i['url'])) $menu[$i['url']] = true;
        $add = function (string $name, string $route, array $p = [], bool $ok = false) use (&$out, $menu) {
            if (!Route::has($route) || !($ok || isset($menu[route($route, $p)]))) return;
            $out[$name] = ['url' => $at = route($route, $p, false)] + (isset(self::FIND[$name]) ? ['find' => $at.'?'.rawurlencode(self::FIND[$name]).'='] : []);
        };
        foreach (['Phones by IMEI' => 'ra.phones', 'All IMEIs' => 'ra.phones.items', 'Inventory' => 'ra.inventory', 'Products' => 'ra.products', 'Phone prices' => 'ra.phones.rates', 'Accounts' => 'ra.accounts'] as $name => $route) $add($name, $route);
        $add('Phone price list', 'ra.phones.tree', ['price' => 'own']);
        $add('Other prices', 'ra.price-grid');
        if (isset($out['Other prices'])) $out['Other prices']['find'] = $out['Other prices']['url'].'?q=';
        foreach (['Take customer returns' => 'customer', 'Return phones to supplier' => 'supplier'] as $name => $kind) $add($name, 'ra.phones.return', ['kind' => $kind]);
        foreach (['Receive a payment' => 'in', 'Make a payment' => 'out'] as $name => $way) $add($name, 'ra.accounts.pay', ['way' => $way]);
        $add('New account', 'ra.accounts.new');
        $add('Shop repairs', 'ra.phones.repairs', ['show' => 'all']);
        $add('Low stock: phones', 'ra.phones.levels', ['show' => 'low']);
        $add('Low stock: other items', 'ra.buying.low');
        if (self::grid($u) && PhoneRules::may($u, 'prices') && ($grid = RaPhoneGridController::gridUrl($u))) {
            $at = parse_url($grid, PHP_URL_PATH).(($q = parse_url($grid, PHP_URL_QUERY)) ? "?$q" : '');
            $out['Price grid'] = ['url' => $at, 'find' => $at.($q ? '&' : '?').'q='];
        }
        $add('Phones and the price grid', 'ra.phones.grid', [], GridPhones::for($u));
        return $out;
    }

    /** Has this shop any models on a price grid? Without them the grid is an empty page, and Phone prices is the one place for a phone's price. */
    public static function grid(object $u): bool
    {
        return DB::table('ra_catalog_devices')->where('ra_shop_id', (int) $u->ra_shop_id)->where('active', 1)->exists();
    }

    public static function guide(object $u): string
    {
        $read = fn (string $f) => "\n\n".trim((string) file_get_contents(resource_path("eva/shops/$f.md")));
        return (self::knows($u) ? $read('phone-trader').(self::grid($u) ? '' : $read('phone-trader-no-grid')) : '').(self::waits($u) ? $read('phone-trader-asks') : '');
    }

    /** The search box of open_page works on these pages too. */
    public static function tools(object $u, array $tools): array
    {
        if (!self::knows($u)) return $tools;
        foreach ($tools as &$t) if ($t['name'] === 'open_page') $t['parameters']['properties']['search']['description'] = 'Only for price pages, Phones by IMEI, Phone prices, Inventory, Products and Accounts: the model, item or account name to find, such as iPhone 14.';
        return $tools;
    }
}
