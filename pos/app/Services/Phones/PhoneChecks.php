<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\DB;

/** Looks for stock counts and totals that don't add up. Only a wrong count of IMEI phones can be put right here, and only after it is shown. */
final class PhoneChecks
{
    /** @return array<string, array{title: string, help: string, rows: list<array>, fix: bool}> */
    public static function all(int $shop, array $branches): array
    {
        $out = [];
        $add = function (string $k, string $title, string $help, $rows, bool $fix = false) use (&$out) { $out[$k] = ['title' => $title, 'help' => $help, 'rows' => collect($rows)->values()->all(), 'fix' => $fix]; };
        $add('counts', 'Counts that differ from the IMEIs', 'The number on the stock page should equal the IMEIs that are in Stock.', array_map(fn ($r) => [$r['name'], $r['branch'], 'Count says '.$r['count'].', IMEIs say '.$r['imeis']], self::counts($shop, $branches)), true);
        $sold = DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('ra_sales as s', 's.id', '=', 'u.ra_sale_id')->where('u.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $branches)->where('u.status', 'sold')->whereNull('s.id')->limit(200)->get(['u.serial', 'p.name']);
        $add('lost', 'Phones marked sold with no sale', 'Look at the phone\'s history, then add it again on Stock in if it is on the shelf.', $sold->map(fn ($u) => [$u->name, $u->serial, 'No sale found']));
        $long = DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->join('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->leftJoin('users as w', 'w.id', '=', 'i.technician_id')->where('u.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $branches)
            ->whereIn('u.status', array_diff(PhoneMoves::owned(), ['in_stock']))->where('i.placed_at', '<', now()->subDays(14))->orderBy('i.placed_at')->limit(200)->get(['u.serial', 'u.status', 'p.name', 'i.placed_at', 'w.name as person']);
        $add('stuck', 'Phones not moved for 14 days', 'Phones in QC, with a technician, not processed or on hold.', $long->map(fn ($u) => [$u->name, $u->serial, PhoneMoves::name($u->status).($u->person ? ' with '.$u->person : '').' for '.(int) \Carbon\Carbon::parse($u->placed_at)->diffInDays(now()).' days']));
        $none = PhoneStock::dress($shop, PhoneStock::query($shop, $branches)->whereIn('u.status', PhoneMoves::owned())->limit(5000)->get())->whereNull('cost')->take(200);
        $add('cost', 'Phones with no cost', 'Their profit can\'t be worked out. Type the purchase price on the stock page.', $none->map(fn ($u) => [$u->name, $u->serial, 'No purchase price']));
        $minus = DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.quantity', '<', 0)->limit(200)->get(['p.name', 'b.name as branch', 's.quantity']);
        $add('minus', 'Counts below zero', 'Count these and correct them on the stock page.', $minus->map(fn ($p) => [$p->name, $p->branch, (string) $p->quantity]));
        $sums = DB::table('ra_sales as s')->join('ra_sale_lines as l', 'l.ra_sale_id', '=', 's.id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed')->where('s.created_at', '>=', now()->subYear())->groupBy('s.id', 's.total_pence')->havingRaw('SUM(l.line_pence) <> s.total_pence')->orderByDesc('s.id')->limit(100)->get(['s.id', 's.total_pence', DB::raw('SUM(l.line_pence) as n')]);
        $add('totals', 'Sales whose lines don\'t add up', 'Tell us if one shows here. Invoices are never changed by this page.', $sums->map(fn ($s) => ['Sale #'.$s->id, 'Total '.PhoneTrade::money((int) $s->total_pence), 'Lines come to '.PhoneTrade::money((int) $s->n)]));
        $twice = DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->where('u.ra_shop_id', $shop)->whereIn('u.status', PhoneMoves::owned())->groupBy(DB::raw('UPPER(TRIM(u.serial))'))->havingRaw('COUNT(*) > 1')->limit(200)->get([DB::raw('UPPER(TRIM(u.serial)) as s'), DB::raw('COUNT(*) as n'), DB::raw('MIN(p.name) as name')]);
        $add('twice', 'The same IMEI in stock twice', 'Look at the shelf and take the wrong one off.', $twice->map(fn ($u) => [$u->name, $u->s, "$u->n in stock"]));
        $paid = [];
        if (Accounts::on($shop)) foreach (DB::table('ra_account_money as m')->join('ra_trade_accounts as a', 'a.id', '=', 'm.account_id')->where('m.ra_shop_id', $shop)->whereIn('m.ra_branch_id', $branches)->where('m.direction', 'in')->whereNull('m.removed_at')->orderByDesc('m.id')->limit(5000)->get(['m.id', 'm.pence', 'm.left_pence', 'm.allocations', 'a.name']) as $m) {
            $used = array_sum(array_column(json_decode($m->allocations, true) ?: [], 'pence'));
            if ($used + (int) $m->left_pence !== (int) $m->pence) $paid[] = [$m->name, 'Payment '.$m->id.' of '.PhoneTrade::money((int) $m->pence), 'Used '.PhoneTrade::money($used).', left '.PhoneTrade::money((int) $m->left_pence)];
        }
        $add('paid', 'Account payments that don\'t add up', 'What was used on sales and what is left should equal the payment. Tell us if one shows here.', array_slice($paid, 0, 200));
        return $out;
    }

    /** @return list<array{product: int, branch_id: int, name: string, branch: string, count: int, imeis: int}> */
    public static function counts(int $shop, array $branches): array
    {
        $have = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('status', 'in_stock')->groupBy('ra_product_id', 'ra_branch_id')->select('ra_product_id', 'ra_branch_id', DB::raw('COUNT(*) as n'));
        return DB::table('ra_products as p')->where('p.ra_shop_id', $shop)->where('p.serialized', 1)->join('ra_branches as b', 'b.ra_shop_id', '=', 'p.ra_shop_id')->whereIn('b.id', $branches)
            ->leftJoin('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 'p.id')->on('s.ra_branch_id', '=', 'b.id'))->leftJoinSub($have, 'u', fn ($j) => $j->on('u.ra_product_id', '=', 'p.id')->on('u.ra_branch_id', '=', 'b.id'))
            ->whereRaw('COALESCE(s.quantity, 0) <> COALESCE(u.n, 0)')->orderBy('p.name')->limit(500)->get(['p.id', 'p.name', 'b.id as branch_id', 'b.name as branch', DB::raw('COALESCE(s.quantity, 0) as c'), DB::raw('COALESCE(u.n, 0) as n')])
            ->map(fn ($r) => ['product' => (int) $r->id, 'branch_id' => (int) $r->branch_id, 'name' => $r->name, 'branch' => $r->branch, 'count' => (int) $r->c, 'imeis' => (int) $r->n])->all();
    }

    public static function hash(array $rows): string
    {
        return hash('sha256', json_encode($rows));
    }

    /** Sets the counts to the IMEIs, but only when they are still what the person saw. */
    public static function fix(int $shop, array $branches, int $user, string $seen): int
    {
        return DB::transaction(function () use ($shop, $branches, $user, $seen) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $rows = self::counts($shop, $branches);
            if (!hash_equals(self::hash($rows), $seen)) PhoneTrade::no('The list changed since you opened it. Look again, then press the button.', 'counts');
            foreach ($rows as $r) {
                $at = ['ra_shop_id' => $shop, 'ra_branch_id' => $r['branch_id'], 'ra_product_id' => $r['product']];
                DB::table('ra_stocks')->insertOrIgnore($at + ['quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_stocks')->where($at)->update(['quantity' => $r['imeis'], 'updated_at' => now()]);
                DB::table('ra_stock_movements')->insert($at + ['user_id' => $user, 'quantity_change' => $r['imeis'] - $r['count'], 'reason' => 'count_correction', 'serial' => null, 'created_at' => now(), 'updated_at' => now()]);
            }
            PhoneTrade::audit($shop, $user, 'phones.counts_fixed', ['rows' => array_slice($rows, 0, 100)]);
            return count($rows);
        }, 3);
    }
}
