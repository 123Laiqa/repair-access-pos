<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\{DB, Schema};

/** How this shop works with phones, and what each manager may do. The owner may always do everything. */
final class PhoneRules
{
    public const DEFAULTS = ['note' => 'no', 'place' => 'in_stock', 'return_place' => 'in_stock', 'pay' => 'cash', 'sale_type' => 'Wholesale', 'below_cost' => 'yes', 'visit_days' => 30, 'menu' => 'trade', 'labels' => 'yes', 'label_size' => 'roll_50x25'];
    public const CHOICES = [
        'note' => ['Note on a bulk sale', ['no' => 'Up to the person selling', 'yes' => 'Always needed']],
        'place' => ['New stock goes to', ['in_stock' => 'Stock', 'qc' => 'QC', 'unprocessed' => 'Unprocessed']],
        'return_place' => ['Customer returns go to', ['in_stock' => 'Stock', 'qc' => 'QC']],
        'pay' => ['Payment shown first', ['cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank', 'account' => 'On account']],
        'menu' => ['Menu for owners and managers', ['trade' => 'Phone trader menu', 'usual' => 'Usual menu']],
        'below_cost' => ['Selling below cost', ['yes' => 'Allowed', 'no' => 'Only the owner']],
    ];
    public const TICKS = [
        'prices' => 'Change costs and sale prices', 'correct' => 'Correct a finished sale, or date it earlier', 'returns' => 'Take returns and send phones back', 'delete' => 'Take off costs, payments and account lines',
        'accounts' => 'See accounts and record payments', 'reports' => 'See the Activity and Ask reports', 'checks' => 'Run stock checks',
    ];
    /** route name => tick. A name ending with a dot covers everything under it. */
    private const ROUTES = [
        'ra.phones.costs.delete' => 'delete', 'ra.accounts.money.delete' => 'delete', 'ra.accounts.entry.delete' => 'delete',
        'ra.phones.rates' => 'prices', 'ra.phones.rates.save' => 'prices', 'ra.phones.edit' => 'prices', 'ra.phones.costs.save' => 'prices', 'ra.phones.delivery.cost' => 'prices', 'ra.phones.delivery.save' => 'prices',
        'ra.phones.correct' => 'correct', 'ra.phones.correct.save' => 'correct',
        'ra.phones.return' => 'returns', 'ra.phones.return.check' => 'returns', 'ra.phones.return.save' => 'returns',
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

    public static function gate(object $u, ?string $route): void
    {
        if ($u->ra_role === 'owner' || !$route) return;
        $tick = null;
        if (array_key_exists($route, self::ROUTES)) $tick = self::ROUTES[$route];
        else foreach (self::ROUTES as $r => $t) if (str_ends_with($r, '.') && str_starts_with($route, $r)) $tick = $t;
        abort_if($tick && !self::may($u, $tick), 403, 'The shop owner has not given you this. It is under Phone settings.');
    }

    public static function save(int $shop, int $user, array $rules, array $off): void
    {
        DB::transaction(function () use ($shop, $user, $rules, $off) {
            DB::table('ra_trade_settings')->updateOrInsert(['ra_shop_id' => $shop], ['rules' => json_encode(array_intersect_key($rules, self::DEFAULTS)), 'updated_by' => $user, 'updated_at' => now()]);
            foreach (DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'manager')->pluck('id') as $id)
                DB::table('ra_phone_people')->updateOrInsert(['user_id' => $id], ['ra_shop_id' => $shop, 'off' => json_encode(array_values(array_intersect(array_keys(self::TICKS), $off[$id] ?? []))), 'updated_by' => $user, 'updated_at' => now()]);
            PhoneTrade::audit($shop, $user, 'phones.settings', ['rules' => $rules, 'off' => $off]);
        }, 3);
    }
}
