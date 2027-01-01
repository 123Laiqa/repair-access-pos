<?php

namespace App\Services\AgentPro;

use App\Http\Controllers\RaPhoneGridController;
use App\Services\Phones\{GridPhones, OldWords, PhoneMenu, PhoneRules};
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

    /** Usual pages that do a job this menu has its own page for. They get a name that says so, because "Saved carts" was opened for a draft sale. */
    private const OTHER = ['Saved carts' => 'Till carts kept for later', 'Purchase orders' => 'Orders to suppliers', 'Purchase Orders' => 'Orders to suppliers', 'Repairs' => 'Usual repairs page',
        'Sell To Us' => 'Website Sell To Us prices', 'Sell to Us – Device Trade-in' => 'Website Sell To Us requests'];

    /** The page list as she gets it here. @param array<string, array> $pages */
    public static function named(object $u, array $pages): array
    {
        if (!self::knows($u)) return $pages;
        foreach (self::OTHER as $was => $name) if (isset($pages[$was])) { $pages[$name] ??= $pages[$was]; unset($pages[$was]); }
        if (isset($pages['Repair prices'])) unset($pages['Prices']); // its tabs are in the list by their own names
        if (!self::grid($u)) unset($pages['Price grid'], $pages['Buy prices']); // empty pages there
        // One page under two names that sound the same, such as Price Lists and Price lists: the capitals of the menu stay.
        ksort($pages); $seen = [];
        foreach ($pages as $name => $p) { $k = EvaExam::norm($name).' '.parse_url($p['url'], PHP_URL_PATH); if (isset($seen[$k])) unset($pages[$name]); $seen[$k] = 1; }
        return $pages;
    }

    /** Lines of the general guide that are wrong for a phone trader. Every one of them must still be in the guide: see the test. */
    public const SETTLE = [
        'Asked to do something, do it: open_page, fill, press.' => 'Asked to do something, first be sure which page of this shop\'s menu it belongs to, then do it: open_page, fill, press.',
        'Find it in Saved carts.' => 'Find it in Till carts kept for later.',
        '- Any device bought from a customer goes through Customer Buyback in the catalogue, never "Add stock".' => '- This shop buys phones from people every day. Open Trade-in for it, never "Add stock". Never say the shop doesn\'t buy phones.',
        '- Ordering: Purchase orders, or Low stock to order.' => '- Ordering: Orders to suppliers, or Low stock to order. What was ordered and has not come yet: Phone deliveries.',
        'buys from this shop, often parts or accessories, many at a time' => 'buys from this shop, often phones, many at a time',
    ];

    public static function settle(object $u, string $guide): string
    {
        return self::knows($u) ? strtr($guide, self::SETTLE) : $guide;
    }

    /** The last words of her instructions, where they count most. */
    public static function last(object $u): string
    {
        $read = fn (string $f) => trim((string) file_get_contents(resource_path("eva/shops/$f.md")));
        return self::knows($u) ? "\n\n".$read('phone-trader-last').(self::saves($u) ? "\n".$read('phone-trader-saves') : '') : '';
    }

    /**
     * The POS itself asks which price is meant, so it is not left to her memory: a page for the price of a phone opens only once she has said that
     * it is just to look, or which of the two places the person named.
     */
    public static function which(object $u): ?array
    {
        if (!self::knows($u)) return null;
        $p = EvaVoice::pages($u);
        return isset($p['Price grid'], $p['Phone prices']) ? ['pages' => ['Phone prices' => 'stock', 'Price grid' => 'grid', 'Buy prices' => 'grid'],
            'words' => 'grid|list|stock|all|every|now on|always|here|have|these|those|got|shop|shelf',
            'ask' => 'Nothing is open yet. There are two prices for a phone, and they have not said which. Ask: "On the price grid, or only the phones in stock now?" Wait for the answer. Then call open_page again with place, and place_words from their answer, in English. If they only want to see a price, call it again with place set to look.',
            'other' => 'Nothing is open yet. That page is not the place they named: the price grid is on Price grid, and phones in stock and the trade price are on Phone prices.'] : null;
    }

    /** What the browser answers in place of opening the page, or null to open it. The same check is in ra-eva-hands.js. */
    public static function hold(?array $which, array $a): ?string
    {
        $page = null; foreach ($which['pages'] ?? [] as $n => $x) if (EvaExam::norm($n) === EvaExam::norm($a['page'] ?? '')) $page = $x;
        $to = EvaExam::norm($a['place'] ?? '');
        if (!$page || $to === 'look') return null;
        if ($to === 'trade') return $page === 'stock' ? null : $which['other']; // the trade price is on Phone prices only
        if (!in_array($to, ['grid', 'stock'], true) || !preg_match('/\b('.$which['words'].')\b/u', EvaExam::norm($a['place_words'] ?? ''))) return $which['ask'];
        return $to === $page ? null : $which['other'];
    }

    /** Has this shop any models on a price grid? Without them the grid is an empty page, and Phone prices is the one place for a phone's price. */
    public static function grid(object $u): bool
    {
        return DB::table('ra_catalog_devices')->where('ra_shop_id', (int) $u->ra_shop_id)->where('active', 1)->exists();
    }

    public static function guide(object $u): string
    {
        $read = fn (string $f) => "\n\n".trim((string) file_get_contents(resource_path("eva/shops/$f.md")));
        return (self::knows($u) ? $read('phone-trader').(self::grid($u) ? '' : $read('phone-trader-no-grid')).self::oldWords($u) : '').(self::waits($u) ? $read('phone-trader-asks') : '');
    }

    /** Where the shop's screens use the words of its old POS: which of her page names each one is. Read from the same list as the menu. */
    private static function oldWords(object $u): string
    {
        if (!OldWords::for($u)) return '';
        $at = fn (string $url) => parse_url($url, PHP_URL_PATH).(($q = parse_url($url, PHP_URL_QUERY)) ? "?$q" : '');
        $pages = []; foreach (EvaVoice::pages($u) as $name => $p) $pages[$at($p['url'])] ??= $name;
        $out = [];
        foreach (OldWords::all()['menu'] as [$group, $items]) {
            $head = $group;
            foreach ($items as $i) {
                if (is_string($i)) { $head = "$group, $i"; continue; }
                if ($i[0] === null || !Route::has($i[1])) continue;
                // Filtered views share existing destinations in Eva's permitted page list.
                $related = $i[1] === 'ra.phones.other' ? (['stock' => 'ra.inventory', 'rates' => 'ra.price-grid'][$i[2]['view'] ?? ''] ?? null) : null;
                if ($related && !Route::has($related)) continue;
                $url = $at($related ? route($related) : route($i[1], $i[2] ?? [])); $name = $pages[$url] ?? $pages[strtok($url, '?')] ?? null;
                if ($name !== null && $name !== $i[0]) $out["$head: $i[0]"] = "- $head, \"$i[0]\": $name";
            }
        }
        return $out ? "\n\n# The words on this shop's screens\nThe menu and headings here use the words of the shop's old POS, and the staff use them too. On the left is the menu and what it says there, on the right your page name. In open_page use your page name; when you speak, use their word. A box or heading can have another name here too: use the one the page gives you.\n".implode("\n", $out) : '';
    }

    /** The search box of open_page works on these pages too. */
    public static function tools(object $u, array $tools): array
    {
        if (!self::knows($u)) return $tools;
        foreach ($tools as &$t) if ($t['name'] === 'open_page') {
            $t['description'] .= ' Call it before you say a page is open, and before you ask for details such as an IMEI, a customer or an amount.';
            $t['parameters']['properties']['search']['description'] = 'Only for price pages, Phones by IMEI, Phone prices, Inventory, Products and Accounts: the model, item or account name to find, such as iPhone 14.';
            if (self::which($u)) $t['parameters']['properties'] += [
                'place' => ['type' => 'STRING', 'description' => 'Always send it for Phone prices, Price grid and Buy prices. look: they only want to see a price. trade: they said trade price. grid or stock: another price is to change, and they said which of the two. Leave it out when they did not say which.'],
                'place_words' => ['type' => 'STRING', 'description' => 'With grid or stock: the words they used for the place, copied, such as on the grid, our list price, in stock or the ones we have here. In English if they spoke another language. Never words they did not say. Leave it out when they named no place.']];
        }
        return $tools;
    }
}
