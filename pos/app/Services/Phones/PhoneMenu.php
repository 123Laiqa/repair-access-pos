<?php

namespace App\Services\Phones;

use App\Services\{RaHelpGuides, RaSearchIndex, RaShopLayouts};
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\Route;

/** The left menu for phone traders: everything about phones, accounts and repairs in one list. The usual menu stays below it. */
final class PhoneMenu
{
    /** group => [title, icon, [heading or [words, route, params, tick, owner only]]] */
    private const MENU = [
        'home' => ['Dashboard', 'M4 13h7V4H4zM13 20h7v-9h-7zM4 20h7v-4H4zM13 8h7V4h-7z', [['Dashboard', 'ra.phones.home']]],
        'stock' => ['Stock', 'M4 8l8-4 8 4-8 4zM4 8v8l8 4 8-4V8M12 12v8', ['Phones by IMEI', ['Ready to sell', 'ra.phones', ['place' => 'in_stock']], ['In QC', 'ra.phones', ['place' => 'qc']], ['With a technician', 'ra.phones', ['place' => 'technician']], ['Unprocessed', 'ra.phones', ['place' => 'unprocessed']], ['Everything here', 'ra.phones'], ['Stock list', 'ra.phones.tree'],
            'Other stock', ['Inventory', 'ra.inventory'], ['By supplier', 'ra.phones.other'], ['Damaged stock', 'ra.damaged-stock.index']]],
        'costs' => ['Prices and costs', 'M4 12l8-8h7v7l-8 8zM15.5 8.5h.01', [['Phone prices', 'ra.phones.rates', [], 'prices'], ['Other prices', 'ra.price-grid'], ['Add many costs or info', 'ra.phones.costs'], ['Phones with extra costs', 'ra.phones.costs', ['list' => 1]]]],
        'trade' => ['Trade price list', 'M6 3h12v18H6zM9 8h6M9 12h6M9 16h3', [['Phones', 'ra.phones.tree', ['price' => 'own']], ['Other items', 'ra.price-lists.trade']]],
        'alert' => ['Low stock', 'M12 4l9 16H3zM12 10v4M12 17h.01', [['Phones', 'ra.phones.levels', ['show' => 'low']], ['Other items', 'ra.buying.low'], ['Stock against orders', 'ra.phones.levels'], ['Sold against stock', 'ra.phones.reorder']]],
        'accounts' => ['Accounts', 'M16 7a4 4 0 0 0-7 3c0 4 1 6-2 9h10M6 13h7', [['New account', 'ra.accounts.new', [], 'accounts'], ['All accounts', 'ra.accounts', [], 'accounts'], ['Ledger', 'ra.accounts.ledger', [], 'accounts'], ['Import', 'ra.accounts.import', [], 'accounts', 1], 'Money', ['Receive a payment', 'ra.accounts.pay', ['way' => 'in'], 'accounts'], ['Make a payment', 'ra.accounts.pay', ['way' => 'out'], 'accounts'], ['Journal', 'ra.accounts.pay', ['way' => 'journal'], 'accounts', 1],
            'Reports', ['Money in and out', 'ra.accounts.dashboard', [], 'accounts'], ['Activity', 'ra.phones.activity', [], 'reports'], ['Monthly costs', 'ra.accounts.monthly', [], 'accounts'], ['Customers to visit', 'ra.accounts.visits', [], 'accounts'], ['End of day', 'ra.phones.day'], ['Till', 'ra.financial'], ['They owe you', 'ra.accounts', ['show' => 'owe_us'], 'accounts'], ['You owe', 'ra.accounts', ['show' => 'we_owe'], 'accounts'], ['Best customers', 'ra.phones.activity', ['form' => 'customers'], 'reports'], ['Profit and loss', 'ra.accounts.profit', [], 'accounts', 1], ['Shop reports', 'ra.reports', [], 'reports'], ['Trial balance', 'ra.accounts.trial', [], 'accounts', 1]]],
        'places' => ['Branches', 'M12 21s7-6.5 7-12a7 7 0 0 0-14 0c0 5.500 7 12 7 12zM12 11.500a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5', [['Branches', 'ra.branches']]],
        'items' => ['Items', 'M7 3h10v18H7zM11 18h2', [['All IMEIs', 'ra.phones.items'], ['Other items', 'ra.products'], 'Names', ['Makes', 'ra.phones.names', ['of' => 'make']], ['Models', 'ra.phones.names', ['of' => 'model']], ['Grades', 'ra.phones.names', ['of' => 'grade']], ['Places', 'ra.phones.names', ['of' => 'place']]]],
        'buying' => ['Buying', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4M17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4', ['Orders to suppliers', ['Orders', 'ra.phones.purchases'], ['New order', 'ra.po.index'], ['Reorder', 'ra.phones.reorder'], 'Deliveries', ['Add a delivery', 'ra.phones.add'], ['Open deliveries', 'ra.phones.deliveries', ['state' => 'open']], ['Finished deliveries', 'ra.phones.deliveries', ['state' => 'finished']], 'Returns', ['Return to supplier', 'ra.phones.return', ['kind' => 'supplier'], 'returns'], ['Returns sent', 'ra.phones.returns', ['kind' => 'supplier']]]],
        'sales' => ['Sales', 'M4 5h2l2 10h9l2-7H7M9 20h.01M16 20h.01', [['Till', 'ra.checkout'], ['Bulk sale', 'ra.phones.sale'], ['Draft sales', 'ra.phones.drafts'], ['Sales list', 'ra.accounts.sales'], 'Customer orders', ['New order', 'ra.phones.order.new'], ['To send', 'ra.phones.orders', ['state' => 'open']], ['Finished', 'ra.phones.orders', ['state' => 'done']], ['B2B website', 'ra.phones.trade-website'], 'Customer returns', ['Take returns', 'ra.phones.return', ['kind' => 'customer'], 'returns'], ['Returns taken', 'ra.phones.returns', ['kind' => 'customer']], 'Trade-ins', ['New trade-in', 'ra.phones.tradein'], ['Finished trade-ins', 'ra.phones.tradeins'], ['Buy from a person', 'ra.sell.index']]],
        'repairs' => ['Shop repairs', 'M14 6a4 4 0 0 0 4 5l-8 8-3-3 8-8a4 4 0 0 1-1-2z', [['Book in', 'ra.phones.repairs.new'], ['Book from price list', 'ra.fast_repair'], ['Repairs pending', 'ra.phones.repairs', ['show' => 'pending']], ['All repairs', 'ra.phones.repairs', ['show' => 'all']], ['By customer', 'ra.phones.repairs.customers'], ['Repair board', 'ra.repair_board'], 'Scan', ['Open a repair', 'ra.phones.repairs.scan'], ['Hand over', 'ra.phones.repairs.handover'], 'Reports', ['Handed over', 'ra.phones.repairs.report', ['kind' => 'handed'], 'reports'], ['Day by day', 'ra.phones.repairs.report', ['kind' => 'days'], 'reports'], ['Customers', 'ra.phones.repairs.report', ['kind' => 'customers'], 'reports'], ['Technicians', 'ra.phones.repairs.report', ['kind' => 'people'], 'reports']]],
        'moves' => ['Move phones', 'M4 8h13l-3-3M20 16H7l3 3', [['Move, with cost or info', 'ra.phones.move'], ['Move log', 'ra.phones.moves'], ['Moves by technician', 'ra.phones.moves', ['view' => 'tech']], ['IMEI history', 'ra.phones.find']]],
        'people' => ['Staff', 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 7M18 14a7 7 0 0 1 4 7', [['Staff', 'ra.staff'], ['User activity', 'ra.phones.people'], ['Invoices sent', 'ra.accounts.sent']]],
        'more' => ['Ask, help and settings', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2', [['Ask about sales', 'ra.phones.ask', [], 'reports'], ['Stock checks', 'ra.phones.checks', [], 'checks'], ['What is new', 'ra.phones.news'], ['Help', 'ra.help'], ['Phone settings', 'ra.phones.settings', [], null, 1], ['Invoice wording', 'ra.accounts.wording', [], 'accounts']]],
    ];
    public const QUICK = [
        ['New sale', 'ra.phones.sale', [], 'M4 5h2l2 10h9l2-7H7M9 20h.01M16 20h.01'], ['Take returns', 'ra.phones.return', ['kind' => 'customer'], 'M9 7 4 12l5 5M4 12h10a5 5 0 0 1 5 5v1'], ['Trade-in', 'ra.phones.tradein', [], 'M7 3h10v18H7zM12 7v6M9.500 11l2.500 2.500 2.500-2.500'],
        ['New repair', 'ra.phones.repairs.new', [], 'M14 6a4 4 0 0 0 4 5l-8 8-3-3 8-8a4 4 0 0 1-1-2z'], ['Receive a payment', 'ra.accounts.pay', ['way' => 'in'], 'M16 7a4 4 0 0 0-7 3c0 4 1 6-2 9h10M6 13h7'],
    ];

    /** Pages whose own switch isn't in the page list. */
    private static function open(string $route, object $u): bool
    {
        return match ($route) {
            'ra.phones.trade-website' => \App\Services\TradeSite\TradeSite::forStock((int) $u->ra_shop_id) !== null,
            'ra.price-grid' => \App\Http\Controllers\RaPriceGridController::allowed($u),
            'ra.help' => RaHelpGuides::available() && RaHelpGuides::canRead($u),
            'ra.phones.levels', 'ra.phones.other', 'ra.phones.people', 'ra.phones.news' => PhoneNames::on(),
            default => true,
        };
    }

    /** A filtered view must keep the original page gate as well as the phone menu gate. */
    public static function otherAllowed(object $user, string $view, array $features): bool
    {
        $route = $view === 'rates' ? 'ra.price-grid' : 'ra.inventory';
        return OldWords::for($user) && in_array($user->ra_role, ['owner', 'manager'], true)
            && self::open($route, $user) && RaSearchIndex::may($route, $user, $features);
    }

    /** This person's screen shows the trader menu. A layout the owner is trying out always wins. */
    public static function on(?object $u): bool
    {
        if (!PhoneTrade::for($u)) return false;
        $shop = (int) $u->ra_shop_id;
        return PhoneRules::on() && PhoneRules::shop($shop)['menu'] === 'trade' && !RaShopLayouts::trying($shop);
    }

    /** The groups this person may open, with the page they are on marked. */
    public static function groups(object $u): array
    {
        $r = request();
        $now = $r->query() + ($r->route()?->parameters() ?? []);
        $best = null;
        $features = RaShopFeatures::states((int) $u->ra_shop_id);
        $out = [];
        foreach (OldWords::menu($u, self::MENU) as $key => [$title, $icon, $items]) {
            $in = [];
            foreach ($items as $i) {
                if (is_string($i)) { $in[] = ['head' => $i]; continue; }
                [$words, $route, $params, $tick, $owner] = $i + [2 => [], 3 => null, 4 => 0];
                if ($route === 'ra.phones.other' && isset($params['view']) && !self::otherAllowed($u, $params['view'], $features)) continue;
                if ($route === 'ra.phones.other' && isset($params['catalogue']) && !RaSearchIndex::may('ra.products', $u, $features)) continue;
                if (!Route::has($route) || !self::open($route, $u) || (!preg_match('/^ra\.(phones|accounts)/', $route) && !RaSearchIndex::may($route, $u, $features)) || ($owner && $u->ra_role !== 'owner') || (($tick ??= PhoneRules::tick($route)) && !PhoneRules::may($u, $tick))) continue;
                $in[] = ['words' => $words, 'url' => route($route, $params).($route === 'ra.staff' && isset($params['create']) ? '#create-staff' : ''), 'on' => false];
                if ($r->routeIs($route) && !array_diff_assoc(array_map('strval', $params), array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $now)) && (!$best || count($params) > $best[2])) $best = [$key, count($in) - 1, count($params)];
            }
            // A heading with nothing under it goes.
            $out[$key] = ['title' => $title, 'icon' => $icon, 'items' => $in, 'open' => false];
        }
        if ($best) { $out[$best[0]]['items'][$best[1]]['on'] = true; $out[$best[0]]['open'] = true; }
        else foreach (['ra.phones.deliver' => 'buying', 'ra.phones.returns' => 'sales', 'ra.phones.costs' => 'costs', 'ra.phones.names' => 'items', 'ra.phones.draft' => 'sales', 'ra.phones.orders' => 'sales', 'ra.phones.order.' => 'sales', 'ra.phones.check' => 'buying', 'ra.phones.returned' => 'sales', 'ra.phones.correct' => 'sales', 'ra.accounts.' => 'accounts', 'ra.po.' => 'buying', 'ra.sales.' => 'sales', 'ra.repairs' => 'repairs', 'ra.phones.repairs' => 'repairs'] as $name => $key) if (str_starts_with((string) $r->route()?->getName(), $name)) { $out[$key]['open'] = true; break; }
        return array_filter(array_map(function ($g) {
            $keep = [];
            foreach ($g['items'] as $n => $i) if (!isset($i['head']) || (isset($g['items'][$n + 1]) && !isset($g['items'][$n + 1]['head']))) $keep[] = $i;
            return ['items' => $keep] + $g;
        }, $out), fn ($g) => $g['items']);
    }
}
