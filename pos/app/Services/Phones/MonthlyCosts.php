<?php

namespace App\Services\Phones;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/** Rent, wages and other costs that come every month: entered in one press, owed on their account until paid, and counted as an expense once. */
final class MonthlyCosts
{
    public static function month(?string $m): string
    {
        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', (string) $m) ? $m : now('Europe/London')->format('Y-m');
    }

    public static function list(int $shop, string $month): Collection
    {
        $bal = Accounts::balances($shop);
        $names = Accounts::query($shop)->get()->keyBy('id');
        $done = DB::table('ra_monthly_cost_posts')->where('ra_shop_id', $shop)->where('month', $month)->get()->keyBy('ra_monthly_cost_id');
        return DB::table('ra_monthly_costs')->where('ra_shop_id', $shop)->where(fn ($q) => $q->where('active', 1)->orWhereIn('id', $done->keys()))->orderBy('day')->orderBy('name')->get()->map(function ($c) use ($bal, $names, $done) {
            $c->account = $names[$c->account_id]->name ?? '';
            $c->owed = max(0, -($bal[(int) $c->account_id] ?? 0));
            $c->done = $done[$c->id] ?? null;
            return $c;
        });
    }

    public static function save(int $shop, int $user, ?int $id, array $d): void
    {
        $name = PhoneTrade::clean($d['name'] ?? '', 120) ?: PhoneTrade::no('Type a name, such as Rent.', 'name');
        $pence = PhoneTrade::pence($d['amount'] ?? '', 'the amount', 'amount') ?: PhoneTrade::no('Type the amount.', 'amount');
        DB::transaction(function () use ($shop, $user, $id, $d, $name, $pence) {
            $account = (int) ($d['account_id'] ?? 0);
            if ($account) { if (!DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->where('kind', '!=', 'bank')->where('id', $account)->exists()) PhoneTrade::no('Choose the account from the list.', 'account_id'); }
            else $account = (int) (Accounts::query($shop)->get()->first(fn ($a) => $a->kind !== 'bank' && !$a->ra_customer_id && mb_strtolower($a->name) === mb_strtolower($name))->id ?? Accounts::save($user, $shop, null, ['name' => $name, 'kind' => 'expense']));
            $row = ['account_id' => $account, 'name' => $name, 'pence' => $pence, 'day' => max(1, min(28, (int) ($d['day'] ?? 1))), 'updated_at' => now()];
            if ($id) abort_unless(DB::table('ra_monthly_costs')->where('ra_shop_id', $shop)->where('id', $id)->where('active', 1)->update($row), 404);
            else DB::table('ra_monthly_costs')->insert($row + ['ra_shop_id' => $shop, 'active' => true, 'created_by' => $user, 'created_at' => now()]);
        }, 3);
    }

    public static function stop(int $shop, int $id): void
    {
        abort_unless(DB::table('ra_monthly_costs')->where('ra_shop_id', $shop)->where('id', $id)->update(['active' => false, 'updated_at' => now()]), 404);
    }

    /** Enters the ticked costs for one month. A cost already entered for that month is left alone. */
    public static function post(int $shop, int $user, string $month, array $ids): int
    {
        if ($month > now('Europe/London')->addMonth()->format('Y-m')) PhoneTrade::no('Choose this month, an earlier one or the next one.', 'month');
        return DB::transaction(function () use ($shop, $user, $month, $ids) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $have = DB::table('ra_monthly_cost_posts')->where('ra_shop_id', $shop)->where('month', $month)->pluck('ra_monthly_cost_id')->all();
            $n = 0;
            foreach (DB::table('ra_monthly_costs')->where('ra_shop_id', $shop)->where('active', 1)->whereIn('id', $ids)->whereNotIn('id', $have)->get() as $c) {
                $key = (string) Str::uuid();
                $on = $month.'-'.str_pad((string) $c->day, 2, '0', STR_PAD_LEFT);
                Accounts::entry($user, $shop, (int) $c->account_id, 'bill', -(int) $c->pence, ['entry_on' => $on, 'note' => $c->name, 'request_key' => $key]);
                if (Schema::hasTable('ra_expenses')) {
                    DB::table('ra_expense_categories')->insertOrIgnore(['ra_shop_id' => $shop, 'name' => 'Monthly costs', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('ra_expenses')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => null, 'ra_expense_category_id' => DB::table('ra_expense_categories')->where('ra_shop_id', $shop)->where('name', 'Monthly costs')->value('id'), 'spent_on' => $on, 'paid_to' => mb_substr($c->name, 0, 120),
                        'note' => 'Entered on Monthly costs. Payments are on its account.', 'total_pence' => $c->pence, 'vat_pence' => 0, 'method' => 'other', 'request_key' => $key, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('ra_monthly_cost_posts')->insert(['ra_shop_id' => $shop, 'ra_monthly_cost_id' => $c->id, 'month' => $month, 'pence' => $c->pence, 'group_key' => $key, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
                $n++;
            }
            if ($n) PhoneTrade::audit($shop, $user, 'accounts.monthly_costs', ['month' => $month, 'costs' => $n]);
            return $n;
        }, 3);
    }
}
