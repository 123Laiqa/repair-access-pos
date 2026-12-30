<?php

namespace App\Services\Phones;

use App\Services\RaRetailTenderService;
use App\Support\RaRetailCashLedger;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/**
 * One account list for customers, suppliers, banks, staff and expenses, with a running balance for each.
 * A balance is what they owe the shop; below zero, the shop owes them. Sales and their payments stay where the till records them
 * and are read from there, so nothing is written twice.
 */
final class Accounts
{
    public const KINDS = ['customer' => 'Customer', 'supplier' => 'Supplier', 'bank' => 'Bank', 'staff' => 'Staff', 'expense' => 'Expense', 'income' => 'Income', 'capital' => 'Capital', 'liability' => 'Liability', 'other' => 'Other'];
    /** The address in its own boxes. Together they make the one address that invoices and the customer page use. */
    public const ADDRESS = ['address_1' => ['Address line 1', 500], 'address_2' => ['Address line 2', 160], 'city' => ['City', 80], 'postcode' => ['Postcode', 16], 'country' => ['Country', 60]];
    /** Balances that nobody owes: money in the bank, money earned, and money the owner put in. */
    public const OWN = ['bank', 'income', 'capital'];
    public const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank transfer'];
    private const TENDER = ['cash' => 'cash', 'card' => 'card_recorded', 'bank' => 'bank_transfer_recorded'];

    public static function on(int $shop): bool
    {
        return PhoneTrade::shop($shop) && Schema::hasTable('ra_trade_accounts');
    }

    /** The mobile and address boxes, the day count and the rest of 2026_12_31_150000 are there. */
    public static function more(): bool
    {
        return Schema::hasTable('ra_day_counts');
    }

    /** The word for more than one, for lists and headings. */
    public static function many(string $kind): string
    {
        return ['staff' => 'Staff', 'other' => 'Other', 'income' => 'Income', 'capital' => 'Capital', 'liability' => 'Liabilities'][$kind] ?? (self::KINDS[$kind] ?? 'Other').'s';
    }

    /** An address in its boxes. One that was changed as a whole somewhere else goes in the first box, so nothing old is shown. */
    public static function boxes(?object $a): array
    {
        $x = [];
        foreach (self::ADDRESS as $k => $n) $x[$k] = (string) ($a->$k ?? '');
        $whole = (string) ($a->address ?? '');
        return self::joined($x) === $whole ? $x : ['address_1' => $whole] + array_fill_keys(array_keys(self::ADDRESS), '');
    }

    public static function joined(array $x): string
    {
        return implode(', ', array_filter(array_map(fn ($k) => trim((string) ($x[$k] ?? '')), array_keys(self::ADDRESS)), 'strlen'));
    }

    /** Every customer and supplier has a line on the account list. */
    public static function sync(int $shop): void
    {
        $live = fn (string $t) => DB::table("$t as x")->where('x.ra_shop_id', $shop)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_trade_accounts as a')->whereColumn('a.'.($t === 'ra_customers' ? 'ra_customer_id' : 'ra_po_supplier_id'), 'x.id')->where('a.ra_shop_id', $shop));
        $made = fn (string $kind, string $col) => [DB::raw((string) $shop), DB::raw("'$kind'"), 'x.name', 'x.id', DB::raw("'".now()->toDateTimeString()."'")];
        DB::table('ra_trade_accounts')->insertUsing(['ra_shop_id', 'kind', 'name', 'ra_customer_id', 'created_at'], $live('ra_customers')->whereNull('x.merged_into_id')
            ->when(Schema::hasColumn('ra_customers', 'erased_at'), fn ($q) => $q->whereNull('x.erased_at'))->select($made('customer', 'ra_customer_id')));
        DB::table('ra_trade_accounts')->insertUsing(['ra_shop_id', 'kind', 'name', 'ra_po_supplier_id', 'created_at'], $live('ra_po_suppliers')->select($made('supplier', 'ra_po_supplier_id')));
        // Two people merged elsewhere in the POS, or two requests at once: keep the first line and move the rest onto it.
        foreach (['ra_customer_id', 'ra_po_supplier_id'] as $c)
            foreach (DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNotNull($c)->groupBy($c)->havingRaw('COUNT(*) > 1')->pluck($c) as $id) DB::transaction(function () use ($shop, $c, $id) {
                $all = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where($c, $id)->orderBy('id')->lockForUpdate()->get();
                foreach ($all->skip(1) as $a) self::fold($shop, $a, $all[0], $c);
            }, 3);
    }

    /** Moves one account's records onto another. Nothing is deleted. */
    private static function fold(int $shop, object $from, object $to, ?string $same = null): void
    {
        $keep = [];
        foreach (['ra_customer_id', 'ra_po_supplier_id'] as $c) if ($from->$c && $c !== $same) {
            if ($to->$c && $to->$c != $from->$c) PhoneTrade::no('Both accounts are '.($c === 'ra_customer_id' ? 'customers. Merge the two customers on the Customers page first.' : 'suppliers with their own deliveries, so they can\'t be merged.'), 'into');
            $keep[$c] = $from->$c;
        }
        foreach (array_merge(['contact', 'phone', 'email', 'address', 'company_number', 'vat_number', 'terms_days', 'note'], self::more() ? ['mobile'] : [], self::more() && ($to->address ?? '') === '' ? array_keys(self::ADDRESS) : []) as $c) if (($to->$c ?? '') === '' && ($from->$c ?? '') !== '') $keep[$c] = $from->$c;
        foreach (DB::table('ra_account_entries')->where('ra_shop_id', $shop)->where('account_id', $from->id)->pluck('group_key', 'id') as $id => $g)
            if (DB::table('ra_account_entries')->where('account_id', $to->id)->where('group_key', $g)->exists()) PhoneTrade::no('These two accounts share a journal entry. Take that entry off first.', 'into');
        DB::table('ra_account_entries')->where('ra_shop_id', $shop)->where('account_id', $from->id)->update(['account_id' => $to->id, 'updated_at' => now()]);
        if (self::saleBank()) DB::table('ra_sale_extras')->where('ra_shop_id', $shop)->where('bank_account_id', $from->id)->update(['bank_account_id' => $to->id]);
        foreach (['account_id', 'bank_account_id'] as $c) DB::table('ra_account_money')->where('ra_shop_id', $shop)->where($c, $from->id)->update([$c => $to->id, 'updated_at' => now()]);
        DB::table('ra_trade_accounts')->where('id', $from->id)->update(['ra_customer_id' => null, 'ra_po_supplier_id' => null, 'merged_into' => $to->id, 'active' => false, 'updated_at' => now()]);
        DB::table('ra_trade_accounts')->where('id', $to->id)->update($keep + ['updated_at' => now()]);
    }

    public static function query(int $shop)
    {
        return DB::table('ra_trade_accounts as a')->leftJoin('ra_customers as c', 'c.id', '=', 'a.ra_customer_id')->leftJoin('ra_po_suppliers as s', 's.id', '=', 'a.ra_po_supplier_id')
            ->where('a.ra_shop_id', $shop)->whereNull('a.merged_into')
            ->select('a.*', DB::raw('COALESCE(c.name, s.name, a.name) as name'), DB::raw('COALESCE(c.phone, s.phone, a.phone) as phone'), DB::raw('COALESCE(c.email, s.email, a.email) as email'), DB::raw('COALESCE(c.address, a.address) as address'));
    }

    public static function find(int $shop, int $id): object
    {
        $a = self::query($shop)->where('a.id', $id)->first();
        abort_unless($a, 404);
        return $a;
    }

    public static function forCustomer(int $shop, ?int $customer): ?object
    {
        if (!$customer || !self::on($shop)) return null;
        self::sync($shop);
        return self::query($shop)->where('a.ra_customer_id', $customer)->first();
    }

    public static function kind(object $a): string
    {
        return $a->ra_customer_id && $a->ra_po_supplier_id ? 'Customer and supplier' : self::KINDS[$a->kind] ?? 'Other';
    }

    /** What is still open on each customer's sales, straight from the till's own payment records. */
    private static function sales(int $shop, ?int $customer = null)
    {
        $sum = fn (string $t, string $col, $w) => DB::table($t)->where('ra_shop_id', $shop)->tap($w)->groupBy('ra_sale_id')->select('ra_sale_id', DB::raw("SUM($col) as n"));
        return DB::table('ra_retail_payment_accounts as p')->join('ra_sales as x', 'x.id', '=', 'p.ra_sale_id')
            ->leftJoinSub($sum('ra_retail_payment_events', 'applied_pence', fn ($q) => $q->where('status', 'recorded')), 'e', 'e.ra_sale_id', '=', 'p.ra_sale_id')
            ->leftJoinSub($sum('ra_retail_account_credits', 'total_pence', fn ($q) => $q->where('status', 'issued')), 'k', 'k.ra_sale_id', '=', 'p.ra_sale_id')
            ->leftJoinSub($sum('ra_sale_refunds', 'amount_pence', fn ($q) => $q->where('status', 'completed')), 'r', 'r.ra_sale_id', '=', 'p.ra_sale_id')
            ->where('p.ra_shop_id', $shop)->where('x.status', 'completed')->whereNotNull('x.ra_customer_id')->when($customer, fn ($q) => $q->where('x.ra_customer_id', $customer))
            ->whereRaw(self::DUE.' <> 0');
    }

    private const DUE = '(p.original_total_pence - COALESCE(e.n, 0) - COALESCE(k.n, 0) + COALESCE(r.n, 0))';

    /** @return array<int, int> account number => pence they owe the shop (minus when the shop owes them) */
    public static function balances(int $shop, ?object $one = null): array
    {
        $out = [];
        $add = function ($rows) use (&$out) { foreach ($rows as $id => $p) $out[(int) $id] = ($out[(int) $id] ?? 0) + (int) $p; };
        $only = fn ($q, string $c = 'account_id') => $q->when($one, fn ($w) => $w->where($c, $one->id));
        if (!$one || $one->ra_customer_id) {
            $due = self::sales($shop, $one?->ra_customer_id)->groupBy('x.ra_customer_id')->select('x.ra_customer_id', DB::raw('SUM'.self::DUE.' as n'))->pluck('n', 'ra_customer_id');
            foreach (DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNotNull('ra_customer_id')->when($one, fn ($w) => $w->where('id', $one->id))->pluck('ra_customer_id', 'id') as $id => $c) if (isset($due[$c])) $add([$id => $due[$c]]);
        }
        $add(DB::table('ra_phone_batches as b')->join('ra_trade_accounts as a', fn ($j) => $j->on('a.ra_po_supplier_id', '=', 'b.ra_po_supplier_id')->on('a.ra_shop_id', '=', 'b.ra_shop_id'))->where('b.ra_shop_id', $shop)
            ->when($one, fn ($w) => $w->where('a.id', $one->id))->groupBy('a.id')->select('a.id', DB::raw('-SUM(b.cost_pence) as n'))->pluck('n', 'id'));
        $add(DB::table('ra_phone_returns as b')->join('ra_trade_accounts as a', fn ($j) => $j->on('a.ra_po_supplier_id', '=', 'b.ra_po_supplier_id')->on('a.ra_shop_id', '=', 'b.ra_shop_id'))->where('b.ra_shop_id', $shop)->where('b.kind', 'supplier')
            ->when($one, fn ($w) => $w->where('a.id', $one->id))->groupBy('a.id')->select('a.id', DB::raw('SUM(b.pence) as n'))->pluck('n', 'id'));
        $money = fn () => DB::table('ra_account_money')->where('ra_shop_id', $shop)->whereNull('removed_at');
        $add($only($money())->groupBy('account_id')->select('account_id', DB::raw("SUM(CASE WHEN direction = 'in' THEN -left_pence ELSE pence END) as n"))->pluck('n', 'account_id'));
        $add($only($money()->whereNotNull('bank_account_id'), 'bank_account_id')->groupBy('bank_account_id')->select('bank_account_id', DB::raw("SUM(CASE WHEN direction = 'in' THEN pence ELSE -pence END) as n"))->pluck('n', 'bank_account_id'));
        if (self::saleBank()) $add($only(self::intoBank($shop), 'e.bank_account_id')->groupBy('e.bank_account_id')->select('e.bank_account_id', DB::raw('SUM(e.bank_pence) as n'))->pluck('n', 'bank_account_id'));
        $add($only(DB::table('ra_account_entries')->where('ra_shop_id', $shop)->whereNull('removed_at'))->groupBy('account_id')->select('account_id', DB::raw('SUM(pence) as n'))->pluck('n', 'account_id'));
        return $out;
    }

    /**
     * What each account owed before the first day, what was added and taken off in these dates, and so what it owed at the end of the last day.
     * The same lines, on the same days, as the statement. @return array<int, array{0: int, 1: int, 2: int}> account => [before, plus, minus]
     */
    public static function between(int $shop, ?string $from, ?string $to): array
    {
        $out = [];
        $end = $to ? \Carbon\CarbonImmutable::parse($to)->addDay()->format('Y-m-d') : null;
        $add = function (int $id, ?string $on, int $p) use (&$out, $from, $end) {
            $on = substr((string) $on, 0, 10);
            if ($end && $on >= $end) return;
            $out[$id] ??= [0, 0, 0];
            if ($from && $on < $from) $out[$id][0] += $p; else $out[$id][$p >= 0 ? 1 : 2] += abs($p);
        };
        // Added up in the database by day, so a long history stays quick.
        $rows = function ($q, string $id, string $on, string $sum, int $sign = 1) use ($add, $end) {
            foreach ($q->when($end, fn ($w) => $w->where($on, '<', $end))->groupBy($id, DB::raw("SUBSTR($on, 1, 10)"))->select(DB::raw("$id as a"), DB::raw("SUBSTR($on, 1, 10) as d"), DB::raw("SUM($sum) as n"))->get() as $r) if ($r->a) $add((int) $r->a, $r->d, $sign * (int) $r->n);
        };
        $sale = fn (string $t, string $k) => DB::table("$t as $k")->join('ra_sales as x', 'x.id', '=', "$k.ra_sale_id")->join('ra_trade_accounts as a', fn ($j) => $j->on('a.ra_customer_id', '=', 'x.ra_customer_id')->on('a.ra_shop_id', '=', 'x.ra_shop_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('ra_retail_payment_accounts as p')->whereColumn('p.ra_sale_id', 'x.id'))->where('x.ra_shop_id', $shop)->where('x.status', 'completed');
        $rows($sale('ra_retail_payment_accounts', 'pa'), 'a.id', 'x.created_at', 'x.total_pence');
        $rows($sale('ra_retail_payment_events', 'e')->where('e.status', 'recorded')->where('e.applied_pence', '>', 0), 'a.id', 'e.received_at', 'e.applied_pence', -1);
        $rows($sale('ra_retail_account_credits', 'k')->where('k.status', 'issued'), 'a.id', 'k.created_at', 'k.total_pence', -1);
        $rows($sale('ra_sale_refunds', 'r')->where('r.status', 'completed'), 'a.id', 'r.completed_at', 'r.amount_pence');
        // An account payment is counted once, whole, on the day it was paid. Its shares on sales come back off what was counted above.
        $money = fn (string $way) => DB::table('ra_account_money as m')->where('m.ra_shop_id', $shop)->whereNull('m.removed_at')->where('m.direction', $way);
        foreach (['in' => -1, 'out' => 1] as $way => $sign) {
            $rows($money($way), 'm.account_id', 'm.paid_on', 'm.pence', $sign);
            $rows($money($way)->whereNotNull('m.bank_account_id'), 'm.bank_account_id', 'm.paid_on', 'm.pence', -$sign);
        }
        $shares = [];
        foreach ($money('in')->where('m.allocations', '!=', '[]')->pluck('m.allocations') as $j) foreach (json_decode($j, true) ?: [] as $x) $shares[] = (int) $x['event'];
        foreach (array_chunk($shares, 500) as $ids) foreach ($sale('ra_retail_payment_events', 'e')->whereIn('e.id', $ids)->where('e.status', 'recorded')->get(['a.id as a', 'e.received_at as d', 'e.applied_pence as n']) as $r) {
            $on = substr((string) $r->d, 0, 10);
            if ($end && $on >= $end) continue;
            $out[(int) $r->a] ??= [0, 0, 0];
            if ($from && $on < $from) $out[(int) $r->a][0] += (int) $r->n; else $out[(int) $r->a][2] -= (int) $r->n;
        }
        $theirs = fn (string $t) => DB::table("$t as b")->join('ra_trade_accounts as a', fn ($j) => $j->on('a.ra_po_supplier_id', '=', 'b.ra_po_supplier_id')->on('a.ra_shop_id', '=', 'b.ra_shop_id'))->where('b.ra_shop_id', $shop);
        $rows($theirs('ra_phone_batches'), 'a.id', 'b.received_on', 'b.cost_pence', -1);
        $rows($theirs('ra_phone_returns')->where('b.kind', 'supplier'), 'a.id', 'b.returned_on', 'b.pence');
        if (self::saleBank()) $rows(self::intoBank($shop), 'e.bank_account_id', 'x.created_at', 'e.bank_pence');
        foreach (['>', '<'] as $side) $rows(DB::table('ra_account_entries as n')->where('n.ra_shop_id', $shop)->whereNull('n.removed_at')->where('n.pence', $side, 0), 'n.account_id', 'n.entry_on', 'n.pence');
        return $out;
    }

    /** Money received and paid between two days, by the kind of account and by month. Nothing is counted twice. */
    public static function flow(int $shop, array $branches, string $from, string $to): array
    {
        $kinds = []; $months = [];
        $put = function (string $kind, string $month, int $in, int $out) use (&$kinds, &$months) {
            $kinds[$kind] ??= [0, 0]; $months[$month] ??= [0, 0];
            $kinds[$kind][0] += $in; $kinds[$kind][1] += $out; $months[$month][0] += $in; $months[$month][1] += $out;
        };
        for ($m = \Carbon\CarbonImmutable::parse($from)->startOfMonth(); $m->format('Y-m-d') <= $to; $m = $m->addMonth()) $months[$m->format('Y-m')] = [0, 0];
        $utc = fn ($q, string $c) => $q->where($c, '>=', PhoneMoves::day($from))->where($c, '<', PhoneMoves::day($to, 1));
        $month = fn ($at) => \Carbon\CarbonImmutable::parse($at, 'UTC')->setTimezone('Europe/London')->format('Y-m');
        $sales = fn () => DB::table('ra_sales as s')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed');
        // By the hour, so a payment just after midnight lands in the right UK month without reading every payment one by one.
        $hour = fn ($q, string $at, string $sum) => $q->groupBy(DB::raw("SUBSTR($at, 1, 13)"))->select(DB::raw("SUBSTR($at, 1, 13) as h"), DB::raw("SUM($sum) as n"))->pluck('n', 'h');
        // Money counted when the customer paid it on account is not counted again when it is used on a sale.
        foreach ($hour($utc($sales()->join('ra_payments as p', 'p.ra_sale_id', '=', 's.id'), 'p.created_at')->whereNotIn('p.method', ['on_account', 'store_credit', 'loyalty_points', 'gift_card'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_retail_payment_event_lines as v')->whereColumn('v.ra_payment_id', 'p.id')->where('v.reference', 'like', 'Account payment #%')), 'p.created_at', 'p.amount_pence') as $h => $n) $put('sales', $month($h.':00:00'), (int) $n, 0);
        foreach ($hour($utc($sales()->join('ra_sale_refunds as f', 'f.ra_sale_id', '=', 's.id')->where('f.status', 'completed'), 'f.completed_at'), 'f.completed_at', 'f.amount_pence') as $h => $n) $put('sales', $month($h.':00:00'), 0, (int) $n);
        foreach (DB::table('ra_account_money as m')->join('ra_trade_accounts as a', 'a.id', '=', 'm.account_id')->where('m.ra_shop_id', $shop)->whereIn('m.ra_branch_id', $branches)->whereNull('m.removed_at')->whereBetween('m.paid_on', [$from, $to])
            ->groupBy('a.kind', 'm.direction', DB::raw('SUBSTR(m.paid_on, 1, 7)'))->get(['a.kind', 'm.direction', DB::raw('SUBSTR(m.paid_on, 1, 7) as at'), DB::raw('SUM(m.pence) as n')]) as $m) $put($m->kind, $m->at, $m->direction === 'in' ? (int) $m->n : 0, $m->direction === 'in' ? 0 : (int) $m->n);
        // Costs paid on the Expenses page. A usual monthly cost is entered there as "other" and paid on its own account, so it is counted above.
        if (Schema::hasTable('ra_expenses')) foreach (DB::table('ra_expenses')->where('ra_shop_id', $shop)->where(fn ($q) => $q->whereNull('ra_branch_id')->orWhereIn('ra_branch_id', $branches))->whereNull('removed_at')->where('method', '!=', 'other')->whereBetween('spent_on', [$from, $to])
            ->groupBy(DB::raw('SUBSTR(spent_on, 1, 7)'))->select(DB::raw('SUBSTR(spent_on, 1, 7) as at'), DB::raw('SUM(total_pence) as n'))->pluck('n', 'at') as $at => $n) $put('expense', $at, 0, (int) $n);
        $keys = array_merge(['sales'], array_keys(self::KINDS));
        uksort($kinds, fn ($a, $b) => array_search($a, $keys, true) <=> array_search($b, $keys, true));
        ksort($months);
        return ['kinds' => $kinds, 'months' => $months];
    }

    private static function saleBank(): bool
    {
        return Schema::hasColumn('ra_sale_extras', 'bank_account_id');
    }

    /** Bulk sales paid straight into a chosen bank account. */
    private static function intoBank(int $shop)
    {
        return DB::table('ra_sale_extras as e')->join('ra_sales as x', 'x.id', '=', 'e.ra_sale_id')->where('e.ra_shop_id', $shop)->where('x.status', 'completed')->whereNotNull('e.bank_account_id');
    }

    public static function balance(int $shop, object $a): int
    {
        return self::balances($shop, $a)[(int) $a->id] ?? 0;
    }

    /** Every line that makes up the balance, oldest first: [date, what, reference, plus, minus, link, extra]. */
    public static function lines(int $shop, object $a): array
    {
        $out = [];
        $used = [];
        $money = DB::table('ra_account_money as m')->leftJoin('ra_trade_accounts as b', 'b.id', '=', 'm.bank_account_id')->leftJoin('ra_trade_accounts as o', 'o.id', '=', 'm.account_id')->where('m.ra_shop_id', $shop)->whereNull('m.removed_at')
            ->where(fn ($q) => $q->where('m.account_id', $a->id)->orWhere('m.bank_account_id', $a->id))->orderBy('m.id')->get(['m.*', 'b.name as bank', 'o.name as other']);
        foreach ($money as $m) {
            $in = $m->direction === 'in';
            if ((int) $m->account_id === (int) $a->id) {
                foreach (json_decode($m->allocations, true) ?: [] as $x) $used[$x['event']] = true;
                $out[] = [$m->paid_on.' '.substr($m->created_at, 11), $in ? 'Payment received' : 'Payment made', trim(self::METHODS[$m->method].($m->bank ? ', '.$m->bank : '').($m->note ? ', '.$m->note : '')), $in ? 0 : (int) $m->pence, $in ? (int) $m->pence : 0, null, ['money' => (int) $m->id, 'fixed' => $m->allocations !== '[]']];
            } else $out[] = [$m->paid_on.' '.substr($m->created_at, 11), $in ? 'Money in' : 'Money out', trim($m->other.($m->note ? ', '.$m->note : '')), $in ? (int) $m->pence : 0, $in ? 0 : (int) $m->pence, null, null];
        }
        if ($a->kind === 'bank' && self::saleBank()) foreach (self::intoBank($shop)->where('e.bank_account_id', $a->id)->get(['x.id', 'x.created_at', 'e.bank_pence']) as $x) $out[] = [$x->created_at, 'Sale', '#'.$x->id, (int) $x->bank_pence, 0, (int) $x->id, null];
        if ($a->ra_customer_id) {
            $sales = DB::table('ra_retail_payment_accounts as p')->join('ra_sales as x', 'x.id', '=', 'p.ra_sale_id')->where('p.ra_shop_id', $shop)->where('x.status', 'completed')->where('x.ra_customer_id', $a->ra_customer_id)->get(['x.id', 'x.created_at', 'x.total_pence']);
            foreach ($sales as $x) $out[] = [$x->created_at, 'Sale', '#'.$x->id, (int) $x->total_pence, 0, (int) $x->id, null];
            foreach ($sales->pluck('id')->chunk(500) as $ids) {
                foreach (DB::table('ra_retail_payment_events')->whereIn('ra_sale_id', $ids)->where('status', 'recorded')->where('applied_pence', '>', 0)->get() as $e) if (!isset($used[(int) $e->id])) $out[] = [$e->received_at, 'Payment received', 'For sale #'.$e->ra_sale_id, 0, (int) $e->applied_pence, (int) $e->ra_sale_id, null];
                foreach (DB::table('ra_retail_account_credits')->whereIn('ra_sale_id', $ids)->where('status', 'issued')->get() as $e) $out[] = [$e->created_at, 'Return', 'Sale #'.$e->ra_sale_id, 0, (int) $e->total_pence, (int) $e->ra_sale_id, null];
                foreach (DB::table('ra_sale_refunds')->whereIn('ra_sale_id', $ids)->where('status', 'completed')->get() as $e) $out[] = [$e->completed_at, 'Refund paid', 'Sale #'.$e->ra_sale_id, (int) $e->amount_pence, 0, (int) $e->ra_sale_id, null];
            }
        }
        if ($a->ra_po_supplier_id) foreach (DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('ra_po_supplier_id', $a->ra_po_supplier_id)->get() as $b)
            $out[] = [$b->received_on.' '.substr($b->created_at, 11), 'Delivery', "$b->id".($b->reference ? ', '.$b->reference : '').", $b->unit_count phones", 0, (int) $b->cost_pence, null, ['delivery' => (int) $b->id]];
        if ($a->ra_po_supplier_id) foreach (DB::table('ra_phone_returns')->where('ra_shop_id', $shop)->where('kind', 'supplier')->where('ra_po_supplier_id', $a->ra_po_supplier_id)->get() as $b)
            $out[] = [$b->returned_on.' '.substr($b->created_at, 11), 'Returned to them', "$b->id".($b->reference ? ', '.$b->reference : '').", $b->unit_count ".($b->unit_count === 1 ? 'phone' : 'phones'), (int) $b->pence, 0, null, null];
        $words = ['opening' => 'Opening balance', 'journal' => 'Journal', 'bill' => 'Supplier bill', 'credit' => 'Credit'];
        foreach (DB::table('ra_account_entries')->where('ra_shop_id', $shop)->where('account_id', $a->id)->whereNull('removed_at')->orderBy('id')->get() as $e)
            $out[] = [$e->entry_on.($e->kind === 'opening' ? ' 00:00:00' : ' '.substr($e->created_at, 11)), $words[$e->kind], implode(', ', array_filter([$e->reference, $e->note])), max(0, (int) $e->pence), max(0, -(int) $e->pence), null, ['entry' => (int) $e->id]];
        // In the same second, the sale or delivery comes before the money paid for it.
        usort($out, fn ($x, $y) => [(string) $x[0], isset($x[6]['money'])] <=> [(string) $y[0], isset($y[6]['money'])]);
        $run = 0;
        foreach ($out as &$l) $l[] = $run += $l[3] - $l[4];
        return $out;
    }

    // ---------------------------------------------------------------- money in and out

    /** The bank account a transfer went into or came from. */
    public static function bank(int $shop, string $method, mixed $id): ?int
    {
        if ($method === 'cash' || !$id) return null;
        $b = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where('kind', 'bank')->whereNull('merged_into')->where('id', (int) $id)->value('id');
        return $b ? (int) $b : PhoneTrade::no('Choose one of your bank accounts.', 'bank_account_id');
    }

    /** Money received or paid. What a customer pays goes on their oldest open sales first; the rest is kept as paid in advance. */
    public static function money(object $user, int $shop, int $branch, int $id, string $direction, array $d): int
    {
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Recording money is switched off for this POS.');
        $pence = PhoneTrade::pence($d['amount'] ?? '', 'the amount', 'amount');
        if (!$pence) PhoneTrade::no('Type the amount.', 'amount');
        $method = isset(self::METHODS[$d['method'] ?? '']) ? $d['method'] : PhoneTrade::no('Choose cash, card or bank transfer.', 'method');
        $bank = self::bank($shop, $method, $d['bank_account_id'] ?? null);
        $note = PhoneTrade::clean($d['note'] ?? '', 300) ?: null;
        // Typed in another currency: saved in pounds, with what was typed kept in the note.
        if ($cur = Currency::chosen($shop, $d)) {
            $typed = $pence;
            if (!$pence = Currency::pence($typed, $cur)) PhoneTrade::no('That is less than a penny.', 'amount');
            $note = mb_substr(Currency::money($typed, $cur[0]).' at '.Currency::rate($cur[1]).' to £1'.($note ? ', '.$note : ''), 0, 300);
        }
        $hash = hash('sha256', json_encode([$id, $branch, $direction, $pence, $method, $bank, $d['paid_on'], $note]));
        return DB::transaction(function () use ($user, $shop, $branch, $id, $direction, $d, $pence, $method, $bank, $note, $hash) {
            app(RaRetailTenderService::class)->authorizeActor($shop, $branch, (int) $user->id);
            $a = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->where('id', $id)->lockForUpdate()->first();
            abort_unless($a, 404);
            if ($was = DB::table('ra_account_money')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->first()) {
                if (!hash_equals($was->request_hash, $hash)) PhoneTrade::no('This form was already used. Refresh the page and try again.', 'amount');
                return (int) $was->id;
            }
            if ($a->kind === 'bank') PhoneTrade::no('To move money between banks, use a journal.', 'amount');
            $mine = DB::table('ra_account_money')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'account_id' => $id, 'direction' => $direction, 'method' => $method, 'bank_account_id' => $bank, 'pence' => $pence, 'left_pence' => $pence,
                'paid_on' => $d['paid_on'], 'note' => $note, 'allocations' => '[]', 'request_key' => $d['request_key'], 'request_hash' => $hash, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            // The whole amount goes through the till here; use() then hands the invoices their share.
            if ($method === 'cash') RaRetailCashLedger::accountCash($shop, $branch, $direction === 'in' ? $pence : -$pence, (int) $user->id, ($direction === 'in' ? 'Received from ' : 'Paid to ').$a->name, 'Account payment #'.$mine);
            if ($direction === 'in') self::use($user, $shop, $id);
            PhoneTrade::audit($shop, (int) $user->id, 'accounts.money_'.$direction, ['money_id' => $mine, 'account_id' => $id, 'pence' => $pence, 'method' => $method, 'bank_account_id' => $bank, 'external_transfer_performed' => false]);
            return $mine;
        }, 3);
    }

    /** Uses money paid in advance on this customer's open sales, oldest first. Returns the pence used. */
    public static function use(object $user, int $shop, int $id): int
    {
        return DB::transaction(function () use ($user, $shop, $id) {
            $a = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
            abort_unless($a, 404);
            if (!$a->ra_customer_id) return 0;
            $tender = app(RaRetailTenderService::class);
            $money = DB::table('ra_account_money')->where('ra_shop_id', $shop)->where('account_id', $id)->where('direction', 'in')->whereNull('removed_at')->where('left_pence', '>', 0)->orderBy('paid_on')->orderBy('id')->lockForUpdate()->get();
            if ($money->isEmpty()) return 0;
            $mine = DB::table('ra_branch_user')->where('user_id', $user->id)->pluck('ra_branch_id')->all();
            $total = 0;
            foreach (self::sales($shop, (int) $a->ra_customer_id)->orderBy('x.id')->get(['x.id', 'x.ra_branch_id']) as $s) {
                if ($user->ra_role !== 'owner' && !in_array($s->ra_branch_id, $mine)) continue;
                $now = $tender->current($shop, (int) $s->id, true);
                $due = $now && !$now['pending_refund_pence'] ? (int) $now['balance_due_pence'] : 0;
                foreach ($money as $m) {
                    if ($due < 1) break;
                    $part = min($due, (int) $m->left_pence);
                    if ($part < 1) continue;
                    $h = hash('sha256', "$m->request_key|$s->id");
                    $key = substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
                    $event = $tender->recordPayment($shop, (int) $s->id, (int) $user->id, $key, $tender->normalize([['method' => self::TENDER[$m->method], 'amount' => intdiv($part, 100).'.'.str_pad((string) ($part % 100), 2, '0', STR_PAD_LEFT), 'reference' => "Account payment #$m->id"]]));
                    // The till already counted this cash when it was handed over, so it isn't counted a second time.
                    if ($m->method === 'cash') RaRetailCashLedger::accountCash($shop, (int) $s->ra_branch_id, -$part, (int) $user->id, 'Used on sale #'.$s->id, 'Account payment #'.$m->id);
                    $list = json_decode($m->allocations, true) ?: [];
                    $list[] = ['sale' => (int) $s->id, 'event' => $event, 'pence' => $part];
                    $m->allocations = json_encode($list);
                    $m->left_pence -= $part; $due -= $part; $total += $part;
                    DB::table('ra_account_money')->where('id', $m->id)->update(['left_pence' => $m->left_pence, 'allocations' => $m->allocations, 'updated_at' => now()]);
                }
            }
            return $total;
        }, 3);
    }

    public static function removeMoney(object $user, int $shop, array $branches, int $id): int
    {
        return DB::transaction(function () use ($user, $shop, $branches, $id) {
            $m = DB::table('ra_account_money')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $id)->whereNull('removed_at')->lockForUpdate()->first();
            abort_unless($m, 404);
            if ($m->allocations !== '[]') PhoneTrade::no('This payment is already on an invoice, so it stays. Refund it from that sale instead.', 'money');
            if ($m->method === 'cash') RaRetailCashLedger::accountCash($shop, (int) $m->ra_branch_id, $m->direction === 'in' ? -(int) $m->pence : (int) $m->pence, (int) $user->id, 'Account payment taken off', 'Account payment #'.$m->id);
            DB::table('ra_account_money')->where('id', $id)->update(['removed_at' => now(), 'removed_by' => $user->id, 'updated_at' => now()]);
            PhoneTrade::audit($shop, (int) $user->id, 'accounts.money_removed', ['money_id' => $id, 'pence' => (int) $m->pence]);
            return (int) $m->account_id;
        }, 3);
    }

    // ---------------------------------------------------------------- opening balances, journals, bills

    /** $pence is what they owe the shop; minus when the shop owes them. A journal also needs the account on the other side. */
    public static function entry(int $user, int $shop, int $id, string $kind, int $pence, array $d): void
    {
        if (!$pence) PhoneTrade::no('Type the amount.', 'amount');
        DB::transaction(function () use ($user, $shop, $id, $kind, $pence, $d) {
            $row = fn (int $a, int $p) => ['ra_shop_id' => $shop, 'account_id' => $a, 'kind' => $kind, 'pence' => $p, 'entry_on' => $d['entry_on'], 'reference' => PhoneTrade::clean($d['reference'] ?? '', 100) ?: null, 'note' => PhoneTrade::clean($d['note'] ?? '', 300) ?: null,
                'group_key' => $d['request_key'], 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()];
            abort_unless(DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->where('id', $id)->lockForUpdate()->exists(), 404);
            if (DB::table('ra_account_entries')->where('ra_shop_id', $shop)->where('group_key', $d['request_key'])->exists()) return; // pressed twice
            if ($kind === 'opening' && DB::table('ra_account_entries')->where('ra_shop_id', $shop)->where('account_id', $id)->where('kind', 'opening')->whereNull('removed_at')->exists()) PhoneTrade::no('This account already has an opening balance. Take it off first.', 'amount');
            $rows = [$row($id, $pence)];
            if ($kind === 'journal') {
                $other = (int) ($d['other_id'] ?? 0);
                if ($other === $id || !DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->where('id', $other)->exists()) PhoneTrade::no('Choose the other account.', 'other_id');
                $rows[] = $row($other, -$pence);
            }
            DB::table('ra_account_entries')->insert($rows);
            PhoneTrade::audit($shop, $user, 'accounts.entry', ['account_id' => $id, 'kind' => $kind, 'pence' => $pence, 'other_id' => $d['other_id'] ?? null]);
        }, 3);
    }

    public static function removeEntry(int $user, int $shop, int $id): int
    {
        return DB::transaction(function () use ($user, $shop, $id) {
            $e = DB::table('ra_account_entries')->where('ra_shop_id', $shop)->where('id', $id)->whereNull('removed_at')->lockForUpdate()->first();
            abort_unless($e, 404);
            // A usual monthly cost also made an expense; both go together.
            if (DB::getSchemaBuilder()->hasTable('ra_monthly_cost_posts') && DB::table('ra_monthly_cost_posts')->where('ra_shop_id', $shop)->where('group_key', $e->group_key)->delete())
                DB::table('ra_expenses')->where('ra_shop_id', $shop)->where('request_key', $e->group_key)->whereNull('removed_at')->update(['removed_at' => now(), 'removed_by' => $user, 'updated_at' => now()]);
            DB::table('ra_account_entries')->where('ra_shop_id', $shop)->where('group_key', $e->group_key)->update(['removed_at' => now(), 'removed_by' => $user, 'updated_at' => now()]);
            PhoneTrade::audit($shop, $user, 'accounts.entry_removed', ['entry_id' => $id, 'pence' => (int) $e->pence]);
            return (int) $e->account_id;
        }, 3);
    }

    // ---------------------------------------------------------------- the accounts themselves

    public static function save(int $user, int $shop, ?int $id, array $d): int
    {
        $name = PhoneTrade::clean($d['name'] ?? '', 160);
        if ($name === '') PhoneTrade::no('Type a name.', 'name');
        $vat = strtoupper(preg_replace('/\s+/', '', (string) ($d['vat_number'] ?? '')));
        $no = strtoupper(preg_replace('/\s+/', '', (string) ($d['company_number'] ?? '')));
        if ($no !== '' && !preg_match('/^[A-Z0-9]{6,12}$/D', $no)) PhoneTrade::no('A company number looks like 12345678 or SC123456.', 'company_number');
        if ($vat !== '' && !preg_match('/^[A-Z]{0,2}[A-Z0-9]{7,12}$/D', $vat)) PhoneTrade::no('A UK VAT number has 9 digits, like GB 123 456 789.', 'vat_number');
        $row = ['contact' => PhoneTrade::clean($d['contact'] ?? '', 120) ?: null, 'company_number' => $no ?: null, 'vat_number' => $vat ?: null, 'terms_days' => ($d['terms_days'] ?? '') === '' ? null : (int) $d['terms_days'], 'note' => PhoneTrade::clean($d['note'] ?? '', 500) ?: null, 'updated_at' => now()];
        if (PhoneRules::on()) {
            $g = trim((string) ($d['whatsapp_group'] ?? ''));
            if ($g !== '' && !preg_match('#^https://chat\.whatsapp\.com/(invite/)?[A-Za-z0-9]{10,40}(\?[\w=&-]*)?$#D', $g)) PhoneTrade::no('Paste the group\'s invite link. It starts with https://chat.whatsapp.com/', 'whatsapp_group');
            if (Words::on() && array_key_exists('language', $d)) $row['language'] = isset(Words::LIST[$d['language']]) ? $d['language'] : null;
            $row += (Currency::on() && array_key_exists('currency', $d) ? ['currency' => $d['currency'] ?: null] : []) + ['whatsapp_group' => $g ?: null, 'visit_days' => ($d['visit_days'] ?? '') === '' ? null : (int) $d['visit_days']];
        }
        $who = ['name' => $name, 'phone' => PhoneTrade::clean($d['phone'] ?? '', 60) ?: null, 'email' => trim((string) ($d['email'] ?? '')) ?: null];
        $address = trim(mb_substr((string) ($d['address'] ?? ''), 0, 500)) ?: null;
        if (self::more()) {
            if (array_key_exists('mobile', $d)) $row['mobile'] = PhoneTrade::clean($d['mobile'] ?? '', 60) ?: null;
            if (array_intersect_key($d, self::ADDRESS)) {
                $parts = [];
                foreach (self::ADDRESS as $k => [$n, $max]) $parts[$k] = trim(mb_substr((string) ($d[$k] ?? ''), 0, $max)) ?: null;
                if ($parts['postcode']) $parts['postcode'] = mb_strtoupper($parts['postcode']);
                if (mb_strlen($address = self::joined($parts)) > 500) PhoneTrade::no('That address is too long.', 'address_1');
                $address = $address ?: null;
                $row += $parts;
            }
        }
        return DB::transaction(function () use ($user, $shop, $id, $d, $row, $who, $address) {
            $t = ['created_at' => now(), 'updated_at' => now()];
            if ($id) {
                $a = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->where('id', $id)->lockForUpdate()->first();
                abort_unless($a, 404);
                if ($a->ra_customer_id) DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $a->ra_customer_id)->update($who + ['address' => $address, 'updated_at' => now()]);
                if ($a->ra_po_supplier_id) DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', $a->ra_po_supplier_id)->update($who + ['updated_at' => now()]);
                DB::table('ra_trade_accounts')->where('id', $id)->update($row + $who + ['address' => $address]);
                PhoneTrade::audit($shop, $user, 'accounts.changed', ['account_id' => $id]);
                return $id;
            }
            $kind = $d['kind'];
            $both = $kind === 'both';
            $c = $both || $kind === 'customer' ? DB::table('ra_customers')->insertGetId($who + ['ra_shop_id' => $shop, 'address' => $address] + $t) : null;
            $s = $both || $kind === 'supplier' ? DB::table('ra_po_suppliers')->insertGetId($who + ['ra_shop_id' => $shop] + $t) : null;
            $new = DB::table('ra_trade_accounts')->insertGetId($row + $who + ['ra_shop_id' => $shop, 'kind' => $both ? 'customer' : $kind, 'address' => $address, 'ra_customer_id' => $c, 'ra_po_supplier_id' => $s, 'created_by' => $user, 'created_at' => now()]);
            PhoneTrade::audit($shop, $user, 'accounts.added', ['account_id' => $new, 'kind' => $kind]);
            return $new;
        }, 3);
    }

    /** Customers or suppliers whose account was taken off, so they are not offered on a form. @return list<int> */
    public static function gone(int $shop, string $col): array
    {
        return self::on($shop) ? DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where('active', false)->whereNull('merged_into')->whereNotNull($col)->pluck($col)->map(fn ($v) => (int) $v)->all() : [];
    }

    /** Takes an account off every list, or puts it back. Its past sales, payments and papers stay as they are, so nothing in the books changes. */
    public static function remove(int $user, int $shop, int $id, bool $off): void
    {
        DB::transaction(function () use ($user, $shop, $id, $off) {
            $a = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->where('id', $id)->lockForUpdate()->first();
            abort_unless($a, 404);
            if ($off && ($b = self::balance($shop, self::find($shop, $id)))) PhoneTrade::no('This account still has '.PhoneTrade::money(abs($b)).($a->kind === 'bank' ? ' in it' : ' to settle').'. Bring it to zero first.', 'account');
            if ($off && $a->ra_customer_id && PhoneOrders::on() && DB::table('ra_phone_orders')->where('ra_shop_id', $shop)->where('ra_customer_id', $a->ra_customer_id)->where('status', 'open')->exists()) PhoneTrade::no('This customer has an open order. Finish or close it first.', 'account');
            if ($off && PhoneRules::on() && DB::table('ra_monthly_costs')->where('ra_shop_id', $shop)->where('account_id', $id)->where('active', true)->exists()) PhoneTrade::no('This account has a monthly cost. Stop that first.', 'account');
            DB::table('ra_trade_accounts')->where('id', $id)->update(['active' => !$off, 'updated_at' => now()]);
            PhoneTrade::audit($shop, $user, $off ? 'accounts.taken_off' : 'accounts.put_back', ['account_id' => $id]);
        }, 3);
    }

    /** An account that was taken off and has money on it again comes back by itself, so no debt is ever out of sight. */
    public static function wake(int $shop, array $balances): void
    {
        if ($ids = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where('active', false)->whereNull('merged_into')->pluck('id')->filter(fn ($i) => ($balances[(int) $i] ?? 0) !== 0)->all()) DB::table('ra_trade_accounts')->whereIn('id', $ids)->update(['active' => true, 'updated_at' => now()]);
    }

    public static function merge(int $user, int $shop, int $from, int $to): void
    {
        if ($from === $to) PhoneTrade::no('Choose a different account.', 'into');
        DB::transaction(function () use ($user, $shop, $from, $to) {
            $two = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->whereIn('id', [$from, $to])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($two->count() === 2, 404);
            if (($two[$from]->kind === 'bank') !== ($two[$to]->kind === 'bank')) PhoneTrade::no('A bank account can only be merged with another bank account.', 'into');
            self::fold($shop, $two[$from], $two[$to]);
            PhoneTrade::audit($shop, $user, 'accounts.merged', ['from' => $from, 'into' => $to]);
        }, 3);
    }

    public static function banks(int $shop)
    {
        return DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where('kind', 'bank')->whereNull('merged_into')->where('active', 1)->orderBy('id')->get(['id', 'name']);
    }

    // ---------------------------------------------------------------- accounts from Excel

    private const COLUMNS = ['name' => ['name', 'account', 'account name', 'company', 'company name'], 'kind' => ['type', 'account type', 'kind'], 'contact' => ['contact', 'contact name'], 'phone' => ['phone', 'telephone', 'mobile'], 'email' => ['email', 'email address'], 'address' => ['address'],
        'company_number' => ['company number', 'company no', 'registration number'], 'vat_number' => ['vat number', 'vat no', 'vat'], 'balance' => ['balance', 'opening balance']];
    /** Read only when the file has them. */
    private const EXTRA = ['mobile' => ['mobile', 'mobile number', 'mobile phone'], 'address_1' => ['address line 1', 'address 1', 'address1'], 'address_2' => ['address line 2', 'address 2', 'address2'], 'city' => ['city', 'town'], 'postcode' => ['postcode', 'post code'], 'country' => ['country']];

    /** @return list<array> each with 'why' set when the row can't be added */
    public static function fromFile(int $shop, array $headings, array $rows): array
    {
        $norm = fn ($s) => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $s)));
        $at = [];
        foreach (self::COLUMNS as $f => $names) foreach ($headings as $i => $h) if (in_array($norm($h), $names, true)) { $at[$f] = $i; break; }
        if (self::more()) {
            foreach (self::EXTRA as $f => $names) foreach ($headings as $i => $h) if (in_array($norm($h), $names, true)) { $at[$f] = $i; break; }
            // A file with one number keeps it as the phone, as before. With two, each goes in its own box.
            foreach ($headings as $i => $h) if (in_array($norm($h), ['phone', 'telephone'], true)) { $at['phone'] = $i; break; }
            if (($at['mobile'] ?? null) === ($at['phone'] ?? -1)) unset($at['mobile']);
            if (isset($at['address']) && !isset($at['address_1']) && array_intersect_key($at, self::ADDRESS)) { $at['address_1'] = $at['address']; unset($at['address']); }
        }
        if (!isset($at['name'])) PhoneTrade::no('The file needs a column called Name. Download our example to see the headings.', 'file');
        $have = self::query($shop)->get()->mapWithKeys(fn ($a) => [mb_strtolower($a->name) => true])->all();
        $kinds = array_change_key_case(array_flip(self::KINDS)) + ['both' => 'both', 'customer and supplier' => 'both', '' => 'customer'];
        $out = [];
        foreach ($rows as $n => $r) {
            $x = array_map(fn ($i) => PhoneTrade::clean($r[$i] ?? '', 300), $at) + array_fill_keys(array_keys(self::COLUMNS), '');
            if (implode('', $x) === '') continue;
            $x['why'] = '';
            $k = mb_strtolower($x['name']);
            $b = str_replace([',', '£', ' '], '', $x['balance']);
            if ($b !== '' && preg_match('/^\((.+)\)$/', $b, $m)) $b = '-'.$m[1];
            if ($x['name'] === '') $x['why'] = 'Type a name.';
            elseif (isset($have[$k])) $x['why'] = 'You already have an account with this name.';
            elseif (!isset($kinds[mb_strtolower($x['kind'])])) $x['why'] = 'Type must be Customer, Supplier, Both, Bank, Staff, Expense, Income, Capital, Liability or Other.';
            elseif ($b !== '' && !preg_match('/^-?\d{1,8}(\.\d{1,2})?$/D', $b)) $x['why'] = 'Balance must be a number like 120.50, or -120.50 when you owe them.';
            elseif ($x['email'] !== '' && !filter_var($x['email'], FILTER_VALIDATE_EMAIL)) $x['why'] = 'The email address is not right.';
            $x['row'] = $n + 2;
            $x['kind'] = $kinds[mb_strtolower($x['kind'])] ?? $x['kind'];
            $x['pence'] = $x['why'] === '' && $b !== '' ? (int) round((float) $b * 100) : 0;
            if ($x['why'] === '') $have[$k] = true;
            $out[] = $x;
        }
        return $out;
    }

    public static function import(int $user, int $shop, array $rows, string $on): int
    {
        return DB::transaction(function () use ($user, $shop, $rows, $on) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $have = self::query($shop)->get()->mapWithKeys(fn ($a) => [mb_strtolower($a->name) => true])->all();
            $n = 0;
            foreach ($rows as $r) {
                if ($r['why'] !== '' || isset($have[mb_strtolower($r['name'])])) continue;
                $id = self::save($user, $shop, null, $r);
                if ($r['pence']) self::entry($user, $shop, $id, 'opening', $r['pence'], ['entry_on' => $on, 'request_key' => (string) Str::uuid(), 'note' => 'From Excel']);
                $n++;
            }
            return $n;
        }, 3);
    }

    // ---------------------------------------------------------------- trial balance

    /** Both sides of everything this POS records. They always come to the same total. @return list<array{0: string, 1: string, 2: int, 3: ?int}> */
    public static function trial(int $shop): array
    {
        $t = [];
        $put = function (string $group, string $name, int $p, ?int $id = null) use (&$t) { $k = $group.'|'.($id ?? $name); $t[$k] ??= [$group, $name, 0, $id]; $t[$k][2] += $p; };
        $ways = ['cash' => 'Cash', 'card_recorded' => 'Card payments', 'bank_transfer_recorded' => 'Bank transfers, no account chosen', 'card' => 'Card payments', 'bank' => 'Bank transfers, no account chosen'];
        $way = fn (string $m) => $ways[$m] ?? ucfirst(str_replace('_', ' ', $m));
        $names = self::query($shop)->get()->keyBy('id');
        $acc = function (int $id, int $p) use ($put, $names) { $a = $names[$id] ?? null; $put($a && $a->kind === 'bank' ? 'Money' : 'Accounts', $a->name ?? "Account $id", $p, $id); };
        foreach (self::balances($shop) as $id => $p) $acc($id, $p);
        // Sales, their VAT, and how they were paid. Money that was moved to a chosen bank account is taken off its general line below.
        $s = DB::table('ra_sales as x')->where('x.ra_shop_id', $shop)->where('x.status', 'completed');
        $tot = (clone $s)->selectRaw('COALESCE(SUM(subtotal_pence),0) as n, COALESCE(SUM(vat_pence),0) as v')->first();
        $put('Sales', 'Sales before VAT', -(int) $tot->n); $put('VAT', 'VAT on sales', -(int) $tot->v);
        $paid = 0;
        foreach ((clone $s)->join('ra_payments as p', 'p.ra_sale_id', '=', 'x.id')->groupBy('p.method')->select('p.method', DB::raw('SUM(p.amount_pence) as n'))->pluck('n', 'method') as $m => $n) { $put('Money', $way($m), (int) $n); $paid += (int) $n; }
        $credits = DB::table('ra_retail_account_credits as k')->join('ra_sales as x', 'x.id', '=', 'k.ra_sale_id')->where('x.ra_shop_id', $shop)->where('x.status', 'completed')->where('k.status', 'issued')->selectRaw('COALESCE(SUM(k.net_pence),0) as n, COALESCE(SUM(k.vat_pence),0) as v')->first();
        $put('Sales', 'Returns', (int) $credits->n); $put('VAT', 'VAT on sales', (int) $credits->v);
        $back = 0; $own = 0;
        foreach (DB::table('ra_sale_refunds as r')->join('ra_sales as x', 'x.id', '=', 'r.ra_sale_id')->leftJoin('ra_retail_payment_accounts as p', 'p.ra_sale_id', '=', 'x.id')->where('x.ra_shop_id', $shop)->where('x.status', 'completed')->where('r.status', 'completed')
            ->groupBy('r.method', DB::raw('CASE WHEN p.id IS NULL THEN 0 ELSE 1 END'))->select('r.method', DB::raw('CASE WHEN p.id IS NULL THEN 0 ELSE 1 END as acct'), DB::raw('SUM(r.amount_pence) as n'))->get() as $r) {
            $put('Money', $way($r->method), -(int) $r->n);
            if ($r->acct) $back += (int) $r->n; else { $put('Sales', 'Refunds, VAT included', (int) $r->n); $own += (int) $r->n; }
        }
        // What customers with no account line, or walk-ins, still owe on sales.
        $due = (int) self::sales($shop)->sum(DB::raw(self::DUE));
        $rest = (int) $tot->n + (int) $tot->v - $paid - (int) $credits->n - (int) $credits->v + $back - $due;
        if ($rest) $put('Accounts', 'Sales with no payment recorded', $rest);
        $lost = $due - array_sum(self::sales($shop)->join('ra_trade_accounts as a', 'a.ra_customer_id', '=', 'x.ra_customer_id')->where('a.ra_shop_id', $shop)->pluck(DB::raw(self::DUE.' as d'))->map(fn ($v) => (int) $v)->all());
        if ($lost) $put('Accounts', 'Customers without an account', $lost);
        foreach (DB::table('ra_account_money')->where('ra_shop_id', $shop)->whereNull('removed_at')->groupBy('direction', 'method', DB::raw('CASE WHEN bank_account_id IS NULL THEN 0 ELSE 1 END'))->select('direction', 'method', DB::raw('CASE WHEN bank_account_id IS NULL THEN 0 ELSE 1 END as named'), DB::raw('SUM(pence) as n'), DB::raw('SUM(left_pence) as l'))->get() as $m) {
            if ($m->direction === 'in') { $put('Money', $way($m->method), -((int) $m->n - (int) $m->l)); if (!$m->named) $put('Money', $way($m->method), (int) $m->n); }
            elseif (!$m->named) $put('Money', $way($m->method), -(int) $m->n);
        }
        if (self::saleBank()) $put('Money', $way('bank'), -(int) self::intoBank($shop)->sum('e.bank_pence'));
        $in = DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->selectRaw('COALESCE(SUM(cost_pence),0) as n, COALESCE(SUM(CASE WHEN ra_po_supplier_id IS NULL THEN cost_pence ELSE 0 END),0) as none')->first();
        $put('Costs', 'Phones bought', (int) $in->n); $put('Accounts', 'Deliveries with no supplier', -(int) $in->none);
        $put('Costs', 'Phones returned to suppliers', -(int) DB::table('ra_phone_returns')->where('ra_shop_id', $shop)->where('kind', 'supplier')->sum('pence'));
        if (Schema::hasTable('ra_expenses')) foreach (DB::table('ra_expenses as e')->join('ra_expense_categories as c', 'c.id', '=', 'e.ra_expense_category_id')->where('e.ra_shop_id', $shop)->whereNull('e.removed_at')->groupBy('c.name', 'e.method')->select('c.name', 'e.method', DB::raw('SUM(e.total_pence) as n'), DB::raw('SUM(e.vat_pence) as v'))->get() as $e) {
            $put('Costs', $e->name, (int) $e->n - (int) $e->v); $put('VAT', 'VAT on expenses', (int) $e->v); $put('Money', $way($e->method), -(int) $e->n);
        }
        foreach (DB::table('ra_account_entries')->where('ra_shop_id', $shop)->whereNull('removed_at')->where('kind', '!=', 'journal')->groupBy('kind')->select('kind', DB::raw('SUM(pence) as n'))->pluck('n', 'kind') as $k => $n)
            $put($k === 'bill' ? 'Costs' : ($k === 'credit' ? 'Costs' : 'Opening'), ['opening' => 'Opening balances', 'bill' => 'Supplier bills', 'credit' => 'Credits given and received'][$k], -(int) $n);
        $order = array_flip(['Money', 'Accounts', 'Sales', 'VAT', 'Costs', 'Opening']);
        $t = array_values(array_filter($t, fn ($r) => $r[2] !== 0));
        usort($t, fn ($a, $b) => [$order[$a[0]], mb_strtolower($a[1])] <=> [$order[$b[0]], mb_strtolower($b[1])]);
        return $t;
    }

    /** The same two sides for some dates only: what was added on each side from the first day to the last. */
    public static function trialBetween(int $shop, ?string $from, ?string $to): array
    {
        $t = [];
        $put = function (string $group, string $name, int $p, ?int $id = null) use (&$t) { $k = $group.'|'.($id ?? $name); $t[$k] ??= [$group, $name, 0, $id]; $t[$k][2] += $p; };
        $end = $to ? \Carbon\CarbonImmutable::parse($to)->addDay()->format('Y-m-d') : null;
        $in = fn ($q, string $c) => $q->when($from, fn ($w) => $w->where($c, '>=', $from))->when($end, fn ($w) => $w->where($c, '<', $end));
        $ways = ['cash' => 'Cash', 'card_recorded' => 'Card payments', 'card' => 'Card payments', 'bank_transfer_recorded' => 'Bank transfers, no account chosen', 'bank' => 'Bank transfers, no account chosen'];
        $way = fn (string $m) => $ways[$m] ?? ucfirst(str_replace('_', ' ', $m));
        $names = self::query($shop)->get()->keyBy('id');
        foreach (self::between($shop, $from, $to) as $id => [, $plus, $minus]) if ($a = $names[$id] ?? null) $put($a->kind === 'bank' ? 'Money' : 'Accounts', $a->name, $plus - $minus, $id);
        $s = fn () => DB::table('ra_sales as x')->where('x.ra_shop_id', $shop)->where('x.status', 'completed');
        $tot = $in($s(), 'x.created_at')->selectRaw('COALESCE(SUM(subtotal_pence),0) as n, COALESCE(SUM(vat_pence),0) as v')->first();
        $put('Sales', 'Sales before VAT', -(int) $tot->n); $put('VAT', 'VAT on sales', -(int) $tot->v);
        foreach ($in($s()->join('ra_payments as p', 'p.ra_sale_id', '=', 'x.id'), 'p.created_at')->groupBy('p.method')->select('p.method', DB::raw('SUM(p.amount_pence) as n'))->pluck('n', 'method') as $m => $n) $put('Money', $way($m), (int) $n);
        $credits = $in($s()->join('ra_retail_account_credits as k', 'k.ra_sale_id', '=', 'x.id')->where('k.status', 'issued'), 'k.created_at')->selectRaw('COALESCE(SUM(k.net_pence),0) as n, COALESCE(SUM(k.vat_pence),0) as v')->first();
        $put('Sales', 'Returns', (int) $credits->n); $put('VAT', 'VAT on sales', (int) $credits->v);
        foreach ($in($s()->join('ra_sale_refunds as r', 'r.ra_sale_id', '=', 'x.id')->leftJoin('ra_retail_payment_accounts as p', 'p.ra_sale_id', '=', 'x.id')->where('r.status', 'completed'), 'r.completed_at')
            ->groupBy('r.method', DB::raw('CASE WHEN p.id IS NULL THEN 0 ELSE 1 END'))->select('r.method', DB::raw('CASE WHEN p.id IS NULL THEN 0 ELSE 1 END as acct'), DB::raw('SUM(r.amount_pence) as n'))->get() as $r) {
            $put('Money', $way($r->method), -(int) $r->n);
            if (!$r->acct) $put('Sales', 'Refunds, VAT included', (int) $r->n);
        }
        // A payment on account counts once, on the day it was paid. Its shares on sales come back off on the day they were counted above.
        $shares = [];
        foreach (DB::table('ra_account_money')->where('ra_shop_id', $shop)->whereNull('removed_at')->get(['direction', 'method', 'pence', 'paid_on', 'bank_account_id', 'allocations']) as $m) {
            $on = substr((string) $m->paid_on, 0, 10);
            if (!$m->bank_account_id && (!$from || $on >= $from) && (!$end || $on < $end)) $put('Money', $way($m->method), $m->direction === 'in' ? (int) $m->pence : -(int) $m->pence);
            if ($m->direction === 'in') foreach (json_decode($m->allocations, true) ?: [] as $x) $shares[] = (int) $x['event'];
        }
        foreach (array_chunk($shares, 500) as $ids) foreach ($in(DB::table('ra_payments as p')->join('ra_retail_payment_event_lines as v', 'v.ra_payment_id', '=', 'p.id')->whereIn('v.ra_retail_payment_event_id', $ids), 'p.created_at')->groupBy('p.method')->select('p.method', DB::raw('SUM(p.amount_pence) as n'))->pluck('n', 'method') as $m => $n) $put('Money', $way($m), -(int) $n);
        if (self::saleBank()) $put('Money', $way('bank'), -(int) $in(self::intoBank($shop), 'x.created_at')->sum('e.bank_pence'));
        $b = $in(DB::table('ra_phone_batches')->where('ra_shop_id', $shop), 'received_on')->selectRaw('COALESCE(SUM(cost_pence),0) as n, COALESCE(SUM(CASE WHEN ra_po_supplier_id IS NULL THEN cost_pence ELSE 0 END),0) as none')->first();
        $put('Costs', 'Phones bought', (int) $b->n); $put('Accounts', 'Deliveries with no supplier', -(int) $b->none);
        $put('Costs', 'Phones returned to suppliers', -(int) $in(DB::table('ra_phone_returns')->where('ra_shop_id', $shop)->where('kind', 'supplier'), 'returned_on')->sum('pence'));
        if (Schema::hasTable('ra_expenses')) foreach ($in(DB::table('ra_expenses as e')->join('ra_expense_categories as c', 'c.id', '=', 'e.ra_expense_category_id')->where('e.ra_shop_id', $shop)->whereNull('e.removed_at'), 'e.spent_on')->groupBy('c.name', 'e.method')->select('c.name', 'e.method', DB::raw('SUM(e.total_pence) as n'), DB::raw('SUM(e.vat_pence) as v'))->get() as $e) {
            $put('Costs', $e->name, (int) $e->n - (int) $e->v); $put('VAT', 'VAT on expenses', (int) $e->v); $put('Money', $way($e->method), -(int) $e->n);
        }
        foreach ($in(DB::table('ra_account_entries')->where('ra_shop_id', $shop)->whereNull('removed_at')->where('kind', '!=', 'journal'), 'entry_on')->groupBy('kind')->select('kind', DB::raw('SUM(pence) as n'))->pluck('n', 'kind') as $k => $n)
            $put($k === 'opening' ? 'Opening' : 'Costs', ['opening' => 'Opening balances', 'bill' => 'Supplier bills', 'credit' => 'Credits given and received'][$k], -(int) $n);
        // What is left over belongs to sales with no customer account behind them.
        if ($rest = -array_sum(array_column($t, 2))) $put('Accounts', 'Customers without an account', $rest);
        $order = array_flip(['Money', 'Accounts', 'Sales', 'VAT', 'Costs', 'Opening']);
        $t = array_values(array_filter($t, fn ($r) => $r[2] !== 0));
        usort($t, fn ($a, $b) => [$order[$a[0]], mb_strtolower($a[1])] <=> [$order[$b[0]], mb_strtolower($b[1])]);
        return $t;
    }
}
