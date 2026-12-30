<?php

namespace App\Services\Phones;

use App\Services\AgentPro\EvaVoice;

/**
 * The words and the order of a phone trader's old POS (owner, 31 Dec 2026: "screen by screen matching, word by word matching, and the sequence
 * should also match"). Only words and order: the look, the checks and what each page does stay ours.
 *
 * Every word here was read from the old screens, as the shop's owner captured them on 24 Nov 2026 (menu groups, list names and column headings),
 * spelling and capitals as they are there. Nothing is made up: a heading the capture doesn't hold keeps our word, and a column the old POS
 * doesn't have stays, after the old ones. docs/qa/2026-12-31-old-pos-match.md has the table, page by page.
 *
 * Switch: RA_PHONE_MATCH_SHOPS (config ra_phone_layout.match), off by default, and only ever for a shop with the phone trader screens.
 */
final class OldWords
{
    /** Menu group => the old group's name. */
    private const GROUPS = ['costs' => 'Rate & Costs', 'trade' => 'Rate List B2B', 'alert' => 'Stock Alert', 'places' => 'Locations', 'buying' => 'Purchases', 'repairs' => 'Shop Repairs', 'moves' => 'Item Movement', 'people' => 'Users'];

    /** Menu group => [page (route, with ?choice) => the old name]. A page the capture doesn't name keeps our words. */
    private const MENU = [
        'stock' => ['ra.phones.other' => 'Non-IMEI Stock (list)', 'ra.damaged-stock.index' => 'Non-IMEI Broken Stock'],
        'costs' => ['ra.phones.rates' => 'IMEI', 'ra.price-grid' => 'Non-IMEI Items', 'ra.phones.costs?list=1' => 'Items with Extra Costs'],
        'trade' => ['ra.phones.tree?price=own' => 'B2B IMEI', 'ra.price-lists.trade' => 'B2B Non-IMEI Items'],
        'alert' => ['ra.phones.levels?show=low' => 'IMEI', 'ra.buying.low' => 'Non-IMEI Items'],
        'accounts' => ['ra.accounts' => 'View', 'ra.accounts.visits' => 'Customers to chase'],
        'items' => ['ra.phones.items' => 'IMEI Items', 'ra.products' => 'Non-IMEI Items', 'ra.phones.names?of=make' => 'Manufacturers', 'ra.phones.names?of=model' => 'Item Models', 'ra.phones.names?of=grade' => 'Item Gradings'],
        'buying' => ['ra.phones.purchases' => 'List', 'ra.phones.deliveries?state=open' => 'View Inprocess', 'ra.phones.deliveries?state=finished' => 'View Processed', 'ra.phones.returns?kind=supplier' => 'View Returns'],
        'sales' => ['ra.phones.orders?state=open' => 'View Unprocessed', 'ra.phones.orders?state=done' => 'View Processed', 'ra.phones.returns?kind=customer' => 'View Returns', 'ra.phones.tradeins' => 'View Trade-ins'],
        'repairs' => ['ra.phones.repairs?show=pending' => 'View Repairs Pending', 'ra.phones.repairs?show=all' => 'All Shop Repairs', 'ra.phones.repairs.customers' => 'Customer View'],
        'moves' => ['ra.phones.moves' => 'Item Move Logs'],
        'people' => ['ra.staff' => 'View', 'ra.phones.people' => 'View Activity'],
    ];

    /**
     * List => [our column => the old heading], in the old order. A list with ":" is one choice of that list.
     * A heading the old screen breaks over two lines is written here with a space.
     */
    private const LISTS = [
        // Stock > IMEI STOCK, and Items > IMEI Items
        'imei-stock' => ['since' => 'Date', 'days' => 'At Location Days', 'serial' => 'IMEI', 'type' => 'Category', 'make' => 'Manufacturer', 'model' => 'Model', 'grade' => 'Grade', 'capacity' => 'Capacity', 'colour' => 'Colour', 'extra_info' => 'Extra Info', 'purchase' => 'Purchase', 'price' => 'sale price', 'supplier' => 'Supplier'],
        'imei-items' => ['since' => 'Created At', 'serial' => 'Imei', 'make' => 'Manufacturer', 'model' => 'Model', 'capacity' => 'Capacity', 'grade' => 'Grade', 'supplier' => 'Supplier', 'place' => 'Current Location', 'purchase' => 'Purchase Price', 'extra_info' => 'Extra Cost / Info'],
        // Stock > Non-IMEI Stock (list)
        'other-stock' => ['sku' => 'SKU', 'category' => 'Category', 'make' => 'Manufacturer', 'model' => 'Model', 'grade' => 'Grade', 'capacity' => 'Capacity', 'colour' => 'Colour', 'quantity' => 'Quantity', 'price' => 'sale price', 'value' => 'Current Value'],
        // Rate & Costs > IMEI, and Items with Extra Costs
        'phone-prices' => ['price' => 'Set-Rate', 'type' => 'Type', 'make' => 'Manufacturer', 'model' => 'Model', 'grade' => 'Grade', 'capacity' => 'Capacity', 'total' => 'Total'],
        'extra-costs' => ['at' => 'Added', 'serial' => 'IMEI', 'name' => 'Item', 'grade' => 'Grade', 'place' => 'Location', 'what' => 'Description', 'pence' => 'Amount', 'person' => 'Added By'],
        // Stock Alert > IMEI
        'phone-levels' => ['available' => 'Current Stock', 'low' => 'Set-Min-Qty', 'sold' => 'Sold last 30 days', 'returned' => 'Return last 30 days', 'make' => 'Manufacturer', 'model' => 'Model', 'capacity' => 'Capacity'],
        // Accounts > View
        'accounts' => ['currency' => 'Cur.', 'created' => 'Created At', 'name' => 'Company', 'contact' => 'Contact Name', 'number' => 'Company Number', 'visit' => 'Visit Again Days', 'last' => 'Last Ledger Entry', 'vat' => 'Vat Number', 'mobile' => 'Mobile', 'type' => 'Type', 'balance' => 'Account-Balance'],
        // Accounts > Customers to chase: four of its headings are on our page, which stays in its own order
        'visits' => ['name' => 'Company', 'visit' => 'Visit Again Days', 'last' => 'Last Activity', 'balance' => 'Account-Balance'],
        // Locations > View
        'places' => ['name' => 'Name'],
        // Items > Manufacturers, Item Models, Item Gradings
        'makes' => ['name' => 'Manufacturer', 'active' => 'Active'],
        'models' => ['make' => 'Manufacturer', 'name' => 'Model Name', 'active' => 'Active'],
        'grades' => ['name' => 'Grade Name', 'active' => 'Active'],
        // Purchases > List, View Inprocess and View Processed, View Returns
        'purchase-orders' => ['reference' => 'PO #', 'on' => 'Created At', 'supplier' => 'Company', 'contact' => 'Contact', 'quantity' => 'Qty', 'goods' => 'Total', 'discount' => 'Discount', 'total' => 'Grand Total', 'type' => 'Type', 'note' => 'Note'],
        'deliveries' => ['id' => 'Id', 'on' => 'Created At', 'supplier' => 'Company', 'contact' => 'Contact', 'expected' => 'Expected Qty', 'entered' => 'Entered Qty', 'note' => 'Note', 'person' => 'User.name'],
        'phone-returns:supplier' => ['id' => 'id', 'on' => 'Created At', 'who' => 'Company', 'units' => 'Qty', 'pence' => 'Grand Total', 'person' => 'User.name'],
        // Sales > View Unprocessed and View Processed, View Returns, View Trade-ins, and the list of sales
        'orders' => ['id' => 'SO #', 'on' => 'Created At', 'customer' => 'Company', 'phone' => 'Contact', 'quantity' => 'Qty', 'goods' => 'Total', 'off' => 'Discount', 'total' => 'Grand Total', 'balance' => 'Balance', 'type' => 'Type', 'note' => 'Note', 'person' => 'User'],
        'phone-returns:customer' => ['id' => 'id', 'on' => 'Created At', 'who' => 'Account', 'units' => 'Qty', 'pence' => 'Grand Total', 'place' => 'Returned To', 'person' => 'User.name'],
        'trade-ins' => ['id' => 'Id', 'on' => 'Date', 'seller' => 'Seller', 'phone' => 'Mobile', 'person' => 'Staff'],
        'sales' => ['id' => 'id', 'created_at' => 'Created At', 'company' => 'Company', 'phone' => 'Contact', 'items' => 'Qty', 'amount' => 'Amount Total', 'discount' => 'Discount', 'total' => 'Grand Total', 'note' => 'Note', 'type' => 'Type', 'person' => 'User.name', 'pay' => 'Payment Type'],
        // Shop Repairs > View Repairs Pending, All Shop Repairs, Customer View
        'repairs-pending' => ['id' => 'id', 'at' => 'Created At', 'customer' => 'Customer Name', 'phone' => 'Contact', 'item' => 'Item Details', 'fault' => 'Fault', 'due' => 'ETA', 'status' => 'Status'],
        'repairs' => ['id' => 'id', 'at' => 'Created At', 'customer' => 'Customer Name', 'phone' => 'Contact', 'item' => 'Item Details', 'fault' => 'Fault', 'cost' => 'Cost', 'repaired' => 'Repaired', 'status' => 'Status', 'by' => 'Repairer', 'handed' => 'Handed Over'],
        'repair-bookings' => ['id' => 'id', 'at' => 'Created At', 'customer' => 'Customer Name', 'phone' => 'Customer Contact', 'items' => 'Total Items', 'status' => 'Status', 'cost' => 'Repair Cost', 'left' => 'Balance', 'outcome' => 'Outcome'],
        // Item Movement > Item Move Logs, Movement Summary Table, and the repairer lists
        'phone-moves' => ['at' => 'Created At', 'now' => 'To Location', 'person' => 'By'],
        'moves-by-model' => ['on' => 'Date', 'now' => 'Moved In Location', 'name' => 'Item Name', 'n' => 'Total'],
        'moves-by-technician' => ['name' => 'User/Repairer'],
        // Users > View Activity
        'user-activity' => ['at' => 'Created At', 'person' => 'user', 'what' => 'Description'],
    ];

    /** Words only, each column stays in its place: the capture doesn't give the order of the list of sales, and our move log has a line for each phone where the old one has a line for each move. */
    private const WORDS_ONLY = ['sales', 'phone-moves', 'visits'];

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
     * PhoneMenu's list with the old group names and page names. Three places move to where the old menu has them: Locations opens the places
     * (the old "Locations" are places a phone is in, not branches), so Places leaves Items, and the summary of moves gets its line.
     */
    public static function menu(?object $u, array $menu): array
    {
        if (!self::for($u)) return $menu;
        foreach ($menu as $key => $g) {
            $menu[$key][0] = self::GROUPS[$key] ?? $g[0];
            foreach ($g[2] as $n => $i) {
                if (!is_array($i)) continue;
                $menu[$key][2][$n][0] = self::MENU[$key][$i[1].(empty($i[2]) ? '' : '?'.http_build_query($i[2]))] ?? $i[0];
            }
        }
        $menu['places'][2] = [['View', 'ra.phones.names', ['of' => 'place']]];
        $menu['items'][2] = array_values(array_filter($menu['items'][2], fn ($i) => $i !== 'Names' && !(is_array($i) && ($i[2]['of'] ?? '') === 'place')));
        $menu['moves'][2][] = ['Movement Summary Table', 'ra.phones.moves', ['view' => 'model']];
        return $menu;
    }

    /** For the QA table and the tests: every old word in use. */
    public static function all(): array
    {
        return ['groups' => self::GROUPS, 'menu' => self::MENU, 'lists' => self::LISTS, 'words_only' => self::WORDS_ONLY];
    }
}
