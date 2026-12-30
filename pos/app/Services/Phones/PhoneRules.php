<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\{DB, Schema};

/** How this shop works with phones, and what each manager may do. The owner may always do everything. */
final class PhoneRules
{
    public const DEFAULTS = ['note' => 'no', 'place' => 'in_stock', 'return_place' => 'in_stock', 'pay' => 'cash', 'sale_type' => 'Wholesale', 'below_cost' => 'yes', 'visit_days' => 30, 'menu' => 'trade', 'labels' => 'yes', 'label_size' => 'roll_50x25',
        'trade_place' => '', 'customer' => 0, 'country' => '', 'hide_cost' => 'no', 'exact' => 'no', 'parts' => 'no', 'receipt_customer' => 'yes', 'logo' => '',
        'sale_price' => 'own', 'after' => 'show', 'detail' => 'same', 'tree' => 'first', 'low_alert' => 'yes', 'no_price' => 'quote', 'chart' => 'line', 'share_chart' => 'doughnut', 'favourites' => [], 'roles' => [], 'role_of' => []] + self::WORDS_NONE;
    /** The shop's own words, kept with the rules and changed on the Invoice wording page. */
    public const WORDS = ['invoice_title' => 60, 'bank_usd' => 600, 'bank_eur' => 600, 'order_to' => 400, 'order_terms' => 3000, 'repair_terms' => 3000, 'seller_words' => 1500];
    private const WORDS_NONE = ['invoice_title' => '', 'bank_usd' => '', 'bank_eur' => '', 'order_to' => '', 'order_terms' => '', 'repair_terms' => '', 'seller_words' => ''];
    public const CHOICES = [
        'note' => ['Note on a bulk sale', ['no' => 'Up to the person selling', 'yes' => 'Always needed']],
        'place' => ['New stock goes to', ['in_stock' => 'Stock', 'qc' => 'QC', 'unprocessed' => 'Unprocessed']],
        'return_place' => ['Customer returns go to', ['in_stock' => 'Stock', 'qc' => 'QC', 'unprocessed' => 'Unprocessed']],
        'pay' => ['Payment shown first', ['cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank', 'account' => 'On account']],
        'menu' => ['Menu for owners and managers', ['trade' => 'Phone trader menu', 'usual' => 'Usual menu']],
        'below_cost' => ['Selling below cost', ['yes' => 'Allowed', 'no' => 'Only the owner']],
    ];
    public const MORE = [
        'trade_place' => ['Trade-ins go to', ['' => 'The same as new stock', 'in_stock' => 'Stock', 'qc' => 'QC', 'unprocessed' => 'Unprocessed']],
        'hide_cost' => ['Purchase prices while adding stock', ['no' => 'Shown', 'yes' => 'Hidden behind dots']],
        'exact' => ['Searching accessories on a bulk sale', ['no' => 'Part of the name is enough', 'yes' => 'Only the exact name, SKU or barcode']],
        'parts' => ['Handing over a repaired device', ['no' => 'Parts are up to you', 'yes' => 'Only when its parts are recorded']],
        'receipt_customer' => ['Customer name on receipts', ['yes' => 'Shown', 'no' => 'Left out']],
        'sale_price' => ['Price shown on a bulk sale', ['own' => 'The phone\'s sale price', 'trade' => 'The trade price, when it has one']],
        'after' => ['After saving a sale, account or payment', ['show' => 'Show what was saved', 'clear' => 'Empty page for the next one']],
        'detail' => ['Opening an IMEI from a list', ['same' => 'On the same page', 'new' => 'On a new page']],
        'tree' => ['Groups on the stock list', ['first' => 'First ones open', 'closed' => 'All closed', 'all' => 'All open']],
        'low_alert' => ['Low models on the dashboard', ['yes' => 'Shown', 'no' => 'Left out']],
        'no_price' => ['A repair without a price prints', ['quote' => 'To quote', 'tbc' => 'TBC']],
        'chart' => ['Chart over time', ['line' => 'Line', 'bar' => 'Bars', 'none' => 'No chart']],
        'share_chart' => ['Chart of shares', ['doughnut' => 'Doughnut', 'pie' => 'Pie', 'none' => 'No chart']],
    ];
    public const TICKS = [
        'sell' => 'Make bulk sales', 'orders' => 'Take customer orders', 'stock_in' => 'Add deliveries and trade-ins', 'move' => 'Move phones', 'repairs' => 'Book in and hand over repairs',
        'prices' => 'Change costs and sale prices', 'correct' => 'Correct a finished sale, or date it earlier', 'returns' => 'Take returns and send phones back', 'delete' => 'Take off costs, payments, account lines and deliveries',
        'accounts' => 'See accounts and record payments', 'reports' => 'See the Activity and Ask reports', 'checks' => 'Run stock checks', 'people' => 'See user activity',
    ];
    /** Roles to start from. The owner renames them and ticks what each may do. */
    public const ROLES = [
        ['name' => 'Quality control', 'off' => ['sell', 'orders', 'prices', 'correct', 'returns', 'delete', 'accounts', 'reports', 'people']],
        ['name' => 'Upstairs', 'off' => ['prices', 'correct', 'delete', 'accounts', 'reports', 'people']],
        ['name' => 'Sales person', 'off' => ['stock_in', 'move', 'prices', 'correct', 'delete', 'accounts', 'reports', 'checks', 'people']],
    ];
    /** route name => tick. A name ending with a dot covers everything under it. */
    private const ROUTES = [
        'ra.phones.sale' => 'sell', 'ra.phones.sale.save' => 'sell', 'ra.phones.drafts' => 'sell', 'ra.phones.draft' => 'sell', 'ra.phones.draft.save' => 'sell', 'ra.phones.draft.delete' => 'sell',
        'ra.phones.orders' => 'orders', 'ra.phones.order.new' => 'orders', 'ra.phones.order.store' => 'orders', 'ra.phones.order.show' => 'orders', 'ra.phones.order.update' => 'orders', 'ra.phones.order.state' => 'orders', 'ra.phones.order.print' => 'orders', 'ra.phones.order.item' => 'orders', 'ra.phones.order.file' => 'orders',
        'ra.phones.add' => 'stock_in', 'ra.phones.lookup' => 'stock_in', 'ra.phones.check' => 'stock_in', 'ra.phones.save' => 'stock_in', 'ra.phones.sale.add' => 'stock_in', 'ra.phones.tradein' => 'stock_in', 'ra.phones.tradein.save' => 'stock_in', 'ra.phones.move' => 'move', 'ra.phones.move.save' => 'move',
        'ra.phones.repairs' => 'repairs', 'ra.phones.repairs.' => 'repairs', 'ra.phones.people' => 'people', 'ra.phones.levels.save' => 'prices', 'ra.phones.trade-price' => 'prices', 'ra.accounts.remove' => 'delete',
        'ra.phones.costs.delete' => 'delete', 'ra.phones.delivery.delete' => 'delete', 'ra.accounts.money.delete' => 'delete', 'ra.accounts.entry.delete' => 'delete',
        'ra.phones.rates' => 'prices', 'ra.phones.rates.save' => 'prices', 'ra.phones.edit' => 'prices', 'ra.phones.costs.save' => 'prices', 'ra.phones.delivery.cost' => 'prices', 'ra.phones.delivery.save' => 'prices',
        'ra.phones.correct' => 'correct', 'ra.phones.correct.save' => 'correct',
        'ra.phones.return' => 'returns', 'ra.phones.return.check' => 'returns', 'ra.phones.return.again' => 'returns', 'ra.phones.return.save' => 'returns',
        'ra.phones.activity' => 'reports', 'ra.phones.ask' => 'reports', 'ra.phones.checks' => 'checks', 'ra.phones.checks.fix' => 'checks',
        'ra.accounts.sales' => null, 'ra.accounts.pdf' => null, 'ra.accounts.excel' => null, 'ra.accounts.email' => null, 'ra.accounts.whatsapp' => null, 'ra.accounts.group' => null, 'ra.accounts.sent' => null,
        'ra.accounts.new' => null, 'ra.accounts.store' => null, 'ra.accounts' => 'accounts', 'ra.accounts.' => 'accounts',
    ];

    public static function on(): bool
    {
        return Schema::hasTable('ra_phone_drafts');
    }

    /** @return array<string, string|int> */
    public static function shop(int $shop): array
    {
        $raw = self::on() ? DB::table('ra_trade_settings')->where('ra_shop_id', $shop)->value('rules') : null;
        return array_replace(self::DEFAULTS, array_intersect_key((array) json_decode((string) $raw, true), self::DEFAULTS));
    }

    public static function may(object $u, string $tick): bool
    {
        if ($u->ra_role === 'owner' || !self::on()) return true;
        $off = json_decode((string) DB::table('ra_phone_people')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->value('off'), true) ?: [];
        return !in_array($tick, $off, true);
    }

    /** The tick a page needs, if any. */
    public static function tick(string $route): ?string
    {
        if (array_key_exists($route, self::ROUTES)) return self::ROUTES[$route];
        foreach (self::ROUTES as $r => $t) if (str_ends_with($r, '.') && str_starts_with($route, $r)) $tick = $t;
        return $tick ?? null;
    }

    /** @return list<array{name: string, off: list<string>}> */
    public static function roles(int $shop): array
    {
        return array_values((array) self::shop($shop)['roles']) ?: self::ROLES;
    }

    public static function gate(object $u, ?string $route): void
    {
        if ($u->ra_role === 'owner' || !$route) return;
        $tick = self::tick($route);
        abort_if($tick && !self::may($u, $tick), 403, 'The shop owner has not given you this. It is under Phone settings.');
    }

    /** Changes some of the rules and leaves the rest as they are. */
    public static function put(int $shop, int $user, array $some): void
    {
        if (!self::on()) return;
        DB::transaction(function () use ($shop, $user, $some) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            DB::table('ra_trade_settings')->updateOrInsert(['ra_shop_id' => $shop], ['rules' => json_encode(array_intersect_key($some, self::DEFAULTS) + self::shop($shop)), 'updated_by' => $user, 'updated_at' => now()]);
        }, 3);
    }

    public static function save(int $shop, int $user, array $rules, array $off): void
    {
        DB::transaction(function () use ($shop, $user, $rules, $off) {
            DB::table('ra_trade_settings')->updateOrInsert(['ra_shop_id' => $shop], ['rules' => json_encode(array_intersect_key($rules, self::DEFAULTS)), 'updated_by' => $user, 'updated_at' => now()]);
            foreach (DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'manager')->pluck('id') as $id)
                DB::table('ra_phone_people')->updateOrInsert(['user_id' => $id], ['ra_shop_id' => $shop, 'off' => json_encode(array_values(array_intersect(array_keys(self::TICKS), $off[$id] ?? []))), 'updated_by' => $user, 'updated_at' => now()]);
            PhoneTrade::audit($shop, $user, 'phones.settings', ['rules' => array_diff_key($rules, self::WORDS), 'off' => $off]); // never the bank details
        }, 3);
    }
}
