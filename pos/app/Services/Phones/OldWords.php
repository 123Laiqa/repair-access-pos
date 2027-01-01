<?php

namespace App\Services\Phones;

use App\Services\AgentPro\EvaVoice;

/**
 * The words and the order of a phone trader's old POS (owner, 31 Dec 2026: "screen by screen matching, word by word matching, and the sequence
 * should also match"). Only words and order: the look, the checks and what each page does stay ours.
 *
 * Every word here was read from the old screens: the owner's list of exact words and order (31 Dec 2026) and the owner's capture of the lists
 * (24 Nov 2026), spelling and capitals as they are there. Nothing is made up: where neither holds a word, ours stays, and a column the old POS
 * doesn't have stays, after the old ones. docs/qa/2026-12-31-old-pos-match.md has the table, page by page.
 *
 * Switch: RA_PHONE_MATCH_SHOPS (config ra_phone_layout.match), off by default, and only ever for a shop with the phone trader screens.
 */
final class OldWords
{
    /**
     * The old left menu, top to bottom: group => [the old name, [a small grey heading, or [the old line, our page, its choice]]].
     * A line of ours in brackets-with-null is a page of ours standing where the old POS has one page for two of ours, and keeps our words.
     * An old line with no page of ours is not here (the table in docs/qa says which); a line of ours the old menu doesn't have comes
     * after the old ones, under "More".
     */
    private const OLD_MENU = [
        'home' => ['Dashboard', [['Dashboard', 'ra.phones.home']]],
        'stock' => ['Stock', [['IMEI Stock', 'ra.phones.tree'], ['IMEI QC Stock', 'ra.phones', ['place' => 'qc']], ['IMEI Repair Stock', 'ra.phones', ['place' => 'technician']], ['IMEI Unprocessed Stock', 'ra.phones', ['place' => 'unprocessed']],
            'Non IMEI', ['Non-IMEI Stock', 'ra.phones.other', ['view' => 'stock']], ['Non-IMEI Stock (list)', 'ra.phones.other'], ['Non-IMEI Broken Stock', 'ra.damaged-stock.index']]],
        'costs' => ['Rate & Costs', [['IMEI', 'ra.phones.rates'], ['Non-IMEI Items', 'ra.phones.other', ['view' => 'rates']], ['Add Bulk Extra Cost/Info', 'ra.phones.costs'], ['Items with Extra Costs', 'ra.phones.costs', ['list' => 1]]]],
        'trade' => ['Rate List B2B', [['B2B IMEI', 'ra.phones.tree', ['price' => 'own']], ['B2B Non-IMEI Items', 'ra.price-lists.trade']]],
        'alert' => ['Stock Alert', ['Set Min Quantity', ['IMEI', 'ra.phones.levels'], ['Non-IMEI Items', 'ra.buying.low'], ['Sold vs Stock', 'ra.phones.reorder', ['view' => 'comparison']]]],
        'accounts' => ['Accounts', [['Create', 'ra.accounts.new'], ['View', 'ra.accounts'], ['Import', 'ra.accounts.import'], ['Merge', 'ra.accounts', ['merge' => 1]],
            'Accounting', ['Receive Payment', 'ra.accounts.pay', ['way' => 'in']], ['Make Payment', 'ra.accounts.pay', ['way' => 'out']], ['Create JV', 'ra.accounts.pay', ['way' => 'journal']],
            'REPORTING', ['Dashboard', 'ra.accounts.dashboard'], ['Activity Report', 'ra.phones.activity'], ['Monthly Expenses', 'ra.accounts.monthly'], ['Customers to chase', 'ra.accounts.visits'], ['End of day', 'ra.phones.day'], ['Ledger', 'ra.accounts.ledger'],
            // Keep both single-direction shortcuts alongside the combined view.
            'Financial reporting', ['Debtors & Creditors', 'ra.accounts', ['show' => 'balances']], [null, 'ra.accounts', ['show' => 'owe_us']], [null, 'ra.accounts', ['show' => 'we_owe']], ['Profitable Customers', 'ra.phones.activity', ['form' => 'customers', 'ranking' => 1]], ['Profit & Loss', 'ra.accounts.profit'], ['Trial Balance', 'ra.accounts.trial']]],
        // The old "Locations" are the places a phone can be in, not branches.
        'places' => ['Locations', [['Create', 'ra.phones.names', ['of' => 'place', 'create' => 1]], ['View', 'ra.phones.names', ['of' => 'place']]]],
        'items' => ['Items', [['IMEI Items', 'ra.phones.items'], ['Non-IMEI Items', 'ra.phones.other', ['catalogue' => 1]], 'Manage', ['Manufacturers', 'ra.phones.names', ['of' => 'make']], ['Item Models', 'ra.phones.names', ['of' => 'model']], ['Item Gradings', 'ra.phones.names', ['of' => 'grade']]]],
        'buying' => ['Purchases', ['Purchase Order', ['Add New', 'ra.po.index'], ['List', 'ra.phones.purchases'], ['Reorder', 'ra.phones.reorder'], 'Parcel', ['Add New Parcel', 'ra.phones.add'], ['Import Parcel', 'ra.phones.add', ['import' => 1]],
            'Existing', ['View Inprocess', 'ra.phones.deliveries', ['state' => 'open']], ['View Processed', 'ra.phones.deliveries', ['state' => 'finished']],
            'Returns', ['Create Return', 'ra.phones.return', ['kind' => 'supplier', 'single' => 1]], ['Create Bulk Return', 'ra.phones.return', ['kind' => 'supplier']], ['View Returns', 'ra.phones.returns', ['kind' => 'supplier']]]],
        // "Create Sale" in this group is the one-by-one sale there, and our till here.
        'sales' => ['Sales', ['Sales', ['Create Sale', 'ra.checkout'], ['Create Bulk Sale', 'ra.phones.sale'], ['View Sales', 'ra.accounts.sales'],
            'Sale Orders', ['Create', 'ra.phones.order.new'], ['View Unprocessed', 'ra.phones.orders', ['state' => 'open']], ['View Processed', 'ra.phones.orders', ['state' => 'done']],
            'Returns', ['Create Return', 'ra.returns.index'], ['Create Bulk Return', 'ra.phones.return', ['kind' => 'customer']], ['View Returns', 'ra.phones.returns', ['kind' => 'customer']],
            'Trade-ins', ['Create Trade-in', 'ra.phones.tradein'], ['View Trade-ins', 'ra.phones.tradeins']]],
        'repairs' => ['Shop Repairs', [['New Shop Repair', 'ra.phones.repairs.new'], 'Items View', ['View Repairs Pending', 'ra.phones.repairs', ['show' => 'pending']], ['All Shop Repairs', 'ra.phones.repairs', ['show' => 'all']],
            'Customer View', ['Customer View', 'ra.phones.repairs.customers'],
            // Our report by technician is ours alone and goes under "More".
            'Reports', ['Handover Report', 'ra.phones.repairs.report', ['kind' => 'handed']], ['Repairs Summary Report', 'ra.phones.repairs.report', ['kind' => 'days']], ['Repairs by Client', 'ra.phones.repairs.report', ['kind' => 'customers']],
            'Scan', ['Scan to Add Repair', 'ra.phones.repairs.scan'], ['Scan to Hand Over', 'ra.phones.repairs.handover'], ['How-to guide', 'ra.phones.repairs.new', ['guide' => 1]]]],
        'moves' => ['Item Movement', ['REPAIRS', ['Phones with technicians', 'ra.phones.moves', ['view' => 'pending']], ['Returned by technicians', 'ra.phones.moves', ['view' => 'completed']], ['Repair Summary', 'ra.phones.moves', ['view' => 'tech']], 'MOVEMENT', ['Move Items / Extra Cost & Info', 'ra.phones.move'], ['Item Move Logs', 'ra.phones.moves'], ['Movement summary', 'ra.phones.moves', ['view' => 'place']], ['Movement Summary Table', 'ra.phones.moves', ['view' => 'model']]]],
        'people' => ['Users', [['Create', 'ra.staff', ['create' => 1]], ['View', 'ra.staff'], ['View Activity', 'ra.phones.people'], ['View Whatsapp Activity', 'ra.accounts.sent', ['channel' => 'whatsapp']]]],
        'ask' => ['AI Reporting', [['AI Reporting', 'ra.phones.ask']]],
        'settings' => ['Settings', [['Settings', 'ra.phones.settings']]],
        'guide' => ['User Guide', [['User Guide', 'ra.help']]],
    ];

    /**
     * A line of ours under "More" whose own name would not say what it is there. The old stock alert page opens on every model and has
     * this choice on the page; our menu keeps the short cut to it, under the old name of that choice.
     */
    private const MORE = ['ra.phones?place=in_stock' => 'Available IMEIs', 'ra.phones.levels?show=low' => 'Show Items Below Stock Minimum Level Only'];

    /** Our own drawings for the three lines the old menu has by themselves at the foot. */
    private const ICONS = ['ask' => 'M4 5h16v11H9l-5 4z', 'settings' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2', 'guide' => 'M6 3h12v18H6zM9 8h6M9 12h6M9 16h3'];

    /** Page => the title the old POS has over it. */
    private const TITLES = ['imei-items' => 'All IMEI Items', 'phone-prices' => 'Items Set Rate (IMEI)', 'phone-levels' => 'IMEI Set Minimum Stock Quantity Stock',
        'purchase-orders' => 'Purchase Orders', 'deliveries-open' => 'Parcels View (In-Process)', 'deliveries-finished' => 'Parcels View (Processed)',
        'phone-returns-supplier' => 'Purchase Returns', 'phone-returns-customer' => 'Sale Returns', 'sales' => 'Sales',
        'orders-open' => 'Sale Order Unprocessed', 'orders-done' => 'Sale Order Processed', 'trade-ins' => 'Trade-ins'];

    /** The five quick links above the menu: ours => the old words. The heading over them is "Quick Links". */
    private const QUICK = ['New sale' => 'Create Sale', 'Take returns' => 'Create Sales Return', 'Trade-in' => 'Trade-in', 'New repair' => 'New Shop Repair', 'Receive a payment' => 'Receive Payment'];

    /**
     * List => [our column => the old heading], in the old order. A list with ":" is one choice of that list.
     * A heading the old screen breaks over two lines is written here with a space.
     */
    private const LISTS = [
        // Stock > IMEI STOCK, and Items > IMEI Items
        'imei-stock' => ['since' => 'Date', 'days' => 'At Location Days', 'serial' => 'IMEI', 'type' => 'Category', 'make' => 'Manufacturer', 'model' => 'Model', 'grade' => 'Grade', 'capacity' => 'Capacity', 'colour' => 'Colour', 'extra_info' => 'Extra Info', 'purchase' => 'Purchase', 'price' => 'sale price', 'supplier' => 'Supplier'],
        'imei-items' => ['id' => 'ID', 'since' => 'Created At', 'serial' => 'Imei', 'make' => 'Manufacturer', 'model' => 'Model', 'capacity' => 'Capacity', 'grade' => 'Grade', 'supplier' => 'Supplier', 'place' => 'Current Location', 'purchase' => 'Purchase Price', 'extra_info' => 'Extra Cost / Info'],
        // Stock > Non-IMEI Stock (list)
        'other-stock' => ['sku' => 'SKU', 'category' => 'Category', 'make' => 'Manufacturer', 'model' => 'Model', 'grade' => 'Grade', 'capacity' => 'Capacity', 'colour' => 'Colour', 'quantity' => 'Quantity', 'price' => 'sale price', 'value' => 'Current Value'],
        // Rate & Costs > IMEI, and Items with Extra Costs
        'phone-prices' => ['price' => 'Set-Rate', 'type' => 'Type', 'make' => 'Manufacturer', 'model' => 'Model', 'grade' => 'Grade', 'capacity' => 'Capacity', 'total' => 'Total'],
        'extra-costs' => ['at' => 'Added', 'serial' => 'IMEI', 'name' => 'Item', 'grade' => 'Grade', 'place' => 'Location', 'what' => 'Description', 'pence' => 'Amount', 'person' => 'Added By'],
        // Stock Alert > IMEI
        'phone-levels' => ['available' => 'Current Stock', 'low' => 'Set-Min-Qty', 'sold' => 'Sold last 30 days', 'returned' => 'Return last 30 days', 'type' => 'Type', 'make' => 'Manufacturer', 'model' => 'Model', 'capacity' => 'Capacity', 'grade' => 'Grade', 'colour' => 'Colour'],
        // Accounts > View
        'accounts' => ['currency' => 'Cur.', 'created' => 'Created At', 'name' => 'Company', 'contact' => 'Contact Name', 'number' => 'Company Number', 'visit' => 'Visit Again Days', 'last' => 'Last Ledger Entry', 'vat' => 'Vat Number', 'mobile' => 'Mobile', 'type' => 'Type', 'balance' => 'Account-Balance'],
        // Accounts > Customers to chase: four of its headings are on our page, which stays in its own order
        'visits' => ['name' => 'Company', 'visit' => 'Visit Again Days', 'last' => 'Last Activity', 'balance' => 'Account-Balance'],
        // Locations > View
        'places' => ['id' => 'ID', 'category' => 'Category', 'name' => 'Name', 'offer' => 'Active on forms'],
        // Items > Manufacturers, Item Models, Item Gradings
        'makes' => ['id' => 'ID', 'name' => 'Manufacturer', 'models' => 'Models', 'active' => 'Active'],
        'models' => ['id' => 'ID', 'make' => 'Manufacturer', 'name' => 'Model Name', 'active' => 'Active'],
        'grades' => ['id' => 'ID', 'name' => 'Grade Name', 'active' => 'Active'],
        // Purchases > List, View Inprocess and View Processed, View Returns
        'purchase-orders' => ['reference' => 'PO #', 'on' => 'Created At', 'supplier' => 'Company', 'contact' => 'Contact', 'quantity' => 'Qty', 'goods' => 'Total', 'discount' => 'Discount', 'total' => 'Grand Total', 'type' => 'Type', 'note' => 'Note'],
        'deliveries' => ['id' => 'Id', 'on' => 'Created At', 'supplier' => 'Company', 'contact' => 'Contact', 'branch' => 'Location', 'expected' => 'Expected Qty', 'entered' => 'Entered Qty', 'note' => 'Note', 'person' => 'User.name'],
        'phone-returns:supplier' => ['id' => 'id', 'on' => 'Created At', 'who' => 'Company', 'contact' => 'Contact', 'units' => 'Qty', 'goods' => 'Amount before adjustments', 'less' => 'Discount', 'plus' => 'Extra charges', 'pence' => 'Grand Total', 'reason' => 'Note', 'person' => 'User.name'],
        // Sales > View Unprocessed and View Processed, View Returns, View Trade-ins, and the list of sales
        'orders' => ['id' => 'SO #', 'on' => 'Created At', 'customer' => 'Company', 'phone' => 'Contact', 'quantity' => 'Qty', 'goods' => 'Total', 'off' => 'Discount', 'total' => 'Grand Total', 'balance' => 'Balance', 'type' => 'Type', 'note' => 'Note', 'person' => 'User'],
        'phone-returns:customer' => ['id' => 'id', 'on' => 'Created At', 'who' => 'Account', 'units' => 'Qty', 'pence' => 'Original amount', 'less' => 'Retained', 'net' => 'Grand Total', 'place' => 'Returned To', 'reason' => 'Note', 'person' => 'User.name'],
        'trade-ins' => ['id' => 'Id', 'on' => 'Date', 'seller' => 'Seller', 'phone' => 'Mobile', 'cost' => 'Bought', 'person' => 'Staff'],
        'sales' => ['id' => 'id', 'created_at' => 'Created At', 'company' => 'Company', 'phone' => 'Contact', 'items' => 'Qty', 'amount' => 'Amount Total', 'discount' => 'Discount', 'total' => 'Grand Total', 'note' => 'Note', 'type' => 'Type', 'person' => 'User.name', 'pay' => 'Payment Type'],
        // Shop Repairs > View Repairs Pending, All Shop Repairs, Customer View
        'repairs-pending' => ['id' => 'id', 'at' => 'Created At', 'customer' => 'Customer Name', 'phone' => 'Contact', 'item' => 'Item Details', 'fault' => 'Fault', 'due' => 'ETA', 'status' => 'Status'],
        'repairs' => ['id' => 'id', 'at' => 'Created At', 'customer' => 'Customer Name', 'phone' => 'Contact', 'item' => 'Item Details', 'fault' => 'Fault', 'cost' => 'Cost', 'repaired' => 'Repaired', 'status' => 'Status', 'by' => 'Repairer', 'handed' => 'Handed Over'],
        'repair-bookings' => ['id' => 'id', 'at' => 'Created At', 'customer' => 'Customer Name', 'phone' => 'Customer Contact', 'items' => 'Total Items', 'status' => 'Status', 'cost' => 'Repair Cost', 'left' => 'Balance', 'outcome' => 'Outcome'],
        // Item Movement > Item Move Logs, Movement Summary Table, and the repairer lists
        'phone-moves' => ['id' => 'Event ID', 'at' => 'Created At', 'now' => 'To Location', 'person' => 'By'],
        'moves-by-model' => ['on' => 'Date', 'now' => 'Moved In Location', 'name' => 'Item Name', 'capacity' => 'Capacity', 'colour' => 'Colour', 'grade' => 'Grade', 'n' => 'Total'],
        'moves-by-technician' => ['name' => 'User/Repairer'],
        // Users > View Activity, View Whatsapp Activity
        'invoices-sent' => ['at' => 'Created At'],
        'user-activity' => ['at' => 'Created At', 'person' => 'user', 'what' => 'Description'],
    ];

    /** The log is per phone and the visits page has its own table. */
    private const WORDS_ONLY = ['phone-moves', 'visits'];

    public static function on(int $shop): bool
    {
        return EvaVoice::named((string) config('ra_phone_layout.match'), $shop) && PhoneTrade::shop($shop);
    }

    public static function for(?object $u): bool
    {
        return PhoneTrade::for($u) && self::on((int) $u->ra_shop_id);
    }

    /** A list's columns with the old headings, old ones first in the old order. Keys and everything but the heading stay as they were. */
    public static function columns(?object $u, string $list, array $cols, ?string $choice = null): array
    {
        $map = self::LISTS["$list:$choice"] ?? self::LISTS[$list] ?? null;
        if (!$map || !self::for($u)) return $cols;
        $old = [];
        foreach ($map as $k => $word) {
            if (!isset($cols[$k])) continue;
            $old[$k] = $cols[$k];
            // "Balance on 3 Dec 2026" says more than the old heading, so it stays.
            if (!($list === 'accounts' && $k === 'balance' && $cols[$k][0] !== 'Balance')) $old[$k][0] = $word;
        }
        return in_array($list, self::WORDS_ONLY, true) ? array_replace($cols, $old) : $old + $cols;
    }

    /** One heading of a page that writes its own table. */
    public static function word(?object $u, string $list, string $key, string $ours): string
    {
        return self::for($u) ? self::LISTS[$list][$key] ?? $ours : $ours;
    }

    /**
     * PhoneMenu's list as the old menu has it: the old groups, headings and lines in the old order, each with our page behind it and the same
     * ticks as before. Lines of ours that the old menu doesn't have stay in their group, after the old ones, under "More".
     * @param array<string, array{0: string, 1: string, 2: list<mixed>}> $menu
     */
    public static function menu(?object $u, array $menu): array
    {
        if (!self::for($u)) return $menu;
        $sig = fn (array $i) => $i[1].(empty($i[2]) ? '' : '?'.http_build_query($i[2]));
        $ours = [];
        foreach ($menu as $key => $g) foreach ($g[2] as $i) if (is_array($i)) $ours[$sig($i)] ??= [$key, $i];
        $used = [];
        foreach (self::OLD_MENU as $g) foreach ($g[1] as $i) if (is_array($i)) $used[$sig($i)] = true;
        $out = [];
        foreach (self::OLD_MENU as $key => [$title, $lines]) {
            $items = [];
            foreach ($lines as $i) {
                if (!is_array($i)) { $items[] = $i; continue; }
                if ($i[1] === 'ra.phones.names' && isset($i[2]['create']) && (!PhoneNames::on() || !PhoneRules::may($u, 'prices'))) continue;
                if (($i[2]['merge'] ?? false) && $u->ra_role !== 'owner') continue;
                if ($i[1] === 'ra.staff' && isset($i[2]['create']) && $u->ra_role !== 'owner') continue;
                $was = $ours[$sig($i)][1] ?? [null, $i[1], $i[2] ?? []];
                if ($i[0] === null && $was[0] === null) continue;
                $items[] = [$i[0] ?? $was[0], $i[1], $i[2] ?? [], $was[3] ?? null, $was[4] ?? 0];
            }
            $more = array_values(array_filter($menu[$key][2] ?? [], fn ($i) => is_array($i) && !isset($used[$sig($i)])));
            foreach ($more as $n => $i) $more[$n][0] = self::MORE[$sig($i)] ?? $i[0];
            if ($more) $items = [...$items, 'More', ...$more];
            $out[$key] = [$title, $menu[$key][1] ?? self::ICONS[$key], $items];
        }
        // What is left of our last group.
        $rest = array_values(array_filter($menu['more'][2] ?? [], fn ($i) => is_array($i) && !isset($used[$sig($i)])));
        if ($rest) $out['more'] = ['More', $menu['more'][1], $rest];
        return $out;
    }

    /** The title over a page, where the owner's list gives it. */
    public static function title(?object $u, string $page, string $ours): string
    {
        return self::for($u) ? self::TITLES[$page] ?? $ours : $ours;
    }

    public static function quick(?object $u, string $ours): string
    {
        return self::for($u) ? self::QUICK[$ours] ?? $ours : $ours;
    }

    /** For the QA table and the tests: every old word in use. */
    public static function all(): array
    {
        return ['menu' => self::OLD_MENU, 'quick' => self::QUICK, 'titles' => self::TITLES, 'lists' => self::LISTS, 'words_only' => self::WORDS_ONLY];
    }
}
