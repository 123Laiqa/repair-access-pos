<?php

namespace App\Services\Phones;

use App\Services\Till\RaTillExtras;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Activity Report in the words and the order of a phone trader's old POS (switch: OldWords). Reads only.
 *
 * Every word in the lists below was read from the old screens. Every figure comes from sums this POS already keeps: PhoneReports::lines and
 * backLines, PhoneStock::query and dress, PhoneRepairs::tickets, and the same tables Accounts::flow and the End of day page read.
 * A figure this POS can't give for certain is left out (the row or the column is not there). Nothing is ever filled in or estimated.
 * Whole numbers are pence.
 */
final class OldActivity
{
    /** The old choices in the old order: key => [name, the line under it]. "Monthly Sales Spreadsheet" waits until its headings are read. */
    public const FORMS = [
        'simple' => ['Simple', 'Quick overview of sales, purchases, expenses and cash position.'],
        'detailed' => ['Detailed', 'Full breakdown with item activity, account balances, profit/loss and stock value.'],
        'sale' => ['Sale', 'Sales activity only, broken down by item.'],
        'both' => ['Sale & Purchase', 'Sales and purchases side by side.'],
        'purchase' => ['Purchase', 'Purchases activity only, broken down by item.'],
        'imeis' => ['IMEIs Sold', 'List of individual IMEI devices sold in the period.'],
    ];

    public const TITLES = ['simple' => 'Simple Activity Report', 'detailed' => 'Activity Report (Detailed)', 'sale' => 'Activity Report (Sale Only)', 'both' => 'Activity Report (Sale & Purchase)', 'purchase' => 'Activity Report (Purchase Only)', 'imeis' => 'Sold IMEIs Report'];

    /** Our own reports that the old POS doesn't have. They stay, after the old ones, with our words. */
    public const OURS = ['sales', 'models', 'days', 'bought', 'returns', 'types', 'customers'];

    public const IMEI_HEADS = ['#', 'Created At', 'Company', 'Sale Type', 'IMEI', 'Manufacturer', 'Model', 'Grade', 'Capacity', 'Colour', 'Purchase Price', 'Extra Costs', 'Sale Price', 'Profit/Loss', 'User'];

    private const WAYS = ['cash' => 0, 'card' => 0, 'bank' => 0, 'credit' => 0, 'other' => 0];
    /** Ours, shown under a card that has a line or a column left out. */
    private const LEFT_OUT = 'A line or column this POS can\'t work out for certain for these dates is left out.';

    // ---------------------------------------------------------------- IMEIs Sold

    /** @return array{heads: list<string>, rows: Collection, sum: list<int>, note: string} the same shape as PhoneReports::activity */
    public static function imeis(int $shop, array $branches, string $from, string $to): array
    {
        $lines = PhoneReports::lines($shop, $branches, PhoneMoves::day($from), PhoneMoves::day($to, 1))->whereNotNull('unit')->values();
        $units = self::units($shop, $branches, $lines->pluck('unit')->all());
        $at = fn ($t) => CarbonImmutable::parse((string) $t, 'UTC')->setTimezone('Europe/London')->format('d M Y H:i');
        $rows = $lines->map(function ($l, $n) use ($units, $at) {
            $u = $units[(int) $l->unit] ?? null;
            // The purchase price and the extra costs show only when they are what this sale's cost was made of. A phone that was bought
            // again later, or got a cost after it was sold, would show today's numbers beside an older sale.
            $same = $u && $u->cost !== null && $u->cost === $l->cost;
            return [(string) ($n + 1), $at($l->at), (string) $l->customer, (string) $l->type, (string) $l->serial, (string) ($u->make ?? ''), (string) ($u->model ?? $l->name), (string) ($u->grade ?? ''), (string) ($u->capacity ?? ''), (string) ($u->colour ?? ''),
                $same ? (int) $u->purchase : null, $same ? (int) $u->extra : null, $l->gross, $l->profit, (string) $l->staff];
        });
        return ['heads' => self::IMEI_HEADS, 'rows' => $rows->values(), 'sum' => [10, 11, 12, 13], 'note' => 'Profit/Loss is after VAT and before returns.'];
    }

    // ---------------------------------------------------------------- the reports made of cards

    /**
     * @return array{short: bool, left: list<array>, right: list<array>, wide: list<array>}
     * A card is ['title' => string, 'tables' => list<['heads' => list<string>, 'rows' => list<['k' => ''|'bold'|'group', 'c' => list<int|string|null>]>]>, 'note' => string].
     */
    public static function cards(int $shop, array $branches, string $form, string $from, string $to): array
    {
        $out = ['short' => false, 'left' => [], 'right' => [], 'wide' => []];
        $s = $form === 'purchase' ? [] : self::sold($shop, $branches, $from, $to);
        if ($s === null) return ['short' => true] + $out;
        $sale = fn () => [self::sales($s, false), self::itemSales($shop, $branches, $s), self::repairs($shop, $branches, $from, $to, true)];
        $buy = fn () => self::bought($shop, $branches, $from, $to);
        if ($form === 'simple') {
            $out['left'] = [self::sales($s, true)];
            $out['right'] = [self::repairs($shop, $branches, $from, $to, false), self::paidOut($shop, $branches, $from, $to)];
            $out['wide'] = [self::breakdown($shop, $branches, $s)];
        } elseif ($form === 'detailed') {
            $out['left'] = [...$sale(), self::stock($shop, $branches)];
            $out['right'] = $buy();
        } elseif ($form === 'sale') $out['left'] = $sale();
        elseif ($form === 'both') $out['left'] = [...$sale(), ...$buy()];
        else $out['left'] = $buy();
        foreach (['left', 'right', 'wide'] as $k) $out[$k] = array_values(array_filter($out[$k]));
        return $out;
    }

    private static function way(string $method): string
    {
        return ['cash' => 'cash', 'card' => 'card', 'card_recorded' => 'card', 'bank' => 'bank', 'bank_transfer_recorded' => 'bank', 'on_account' => 'credit'][$method] ?? 'other';
    }

    private static function row(array $cells, string $kind = ''): array
    {
        return ['k' => $kind, 'c' => $cells];
    }

    /** A table without the columns that can't be given. */
    private static function table(array $heads, array $rows, array $drop = []): array
    {
        $keep = fn (array $x) => array_values(array_diff_key($x, array_flip($drop)));
        return ['heads' => $keep($heads), 'rows' => array_map(fn ($r) => ['k' => $r['k'], 'c' => $keep($r['c'])], $rows)];
    }

    private static function units(int $shop, array $branches, array $ids): Collection
    {
        $out = collect();
        foreach (array_chunk(array_values(array_unique(array_filter($ids))), 500) as $some) $out = $out->concat(PhoneStock::dress($shop, PhoneStock::query($shop, $branches)->whereIn('u.id', $some)->get()));
        return $out->keyBy('id');
    }

    /** A phone as the old POS writes it: type, make, model, capacity, grade. @return array{0: string, 1: string} type, words */
    private static function item(?object $u, string $or): array
    {
        if (!$u) return ['', $or];
        return [(string) $u->type, implode(' ', array_filter([(string) $u->type, (string) $u->make, (string) $u->model, (string) $u->capacity, (string) $u->grade], 'strlen')) ?: $or];
    }

    /**
     * The sales of these dates, split into goods and repair charges, with how each was paid when it was made.
     * A repair charge is a receipt line the till sold as a repair, the whole receipt of a handover, or a receipt tied to a repair with no such line:
     * the same three things RaTillExtras::repairPaid counts. Null when there are too many lines to add up in one go.
     */
    private static function sold(int $shop, array $branches, string $from, string $to): ?array
    {
        [$a, $b] = [PhoneMoves::day($from), PhoneMoves::day($to, 1)];
        $lines = PhoneReports::lines($shop, $branches, $a, $b);
        if ($lines->count() >= PhoneReports::MOST) return null;
        $in = fn ($q) => $q->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed')->where('s.created_at', '>=', $a)->where('s.created_at', '<', $b);
        $sales = $in(DB::table('ra_sales as s')->leftJoin('ra_sale_extras as e', 'e.ra_sale_id', '=', 's.id'))->get(['s.id', 's.total_pence', 'e.discount_pence'])->keyBy('id');
        $off = Schema::hasTable('ra_sale_discounts') ? $in(DB::table('ra_sale_discounts as d')->join('ra_sales as s', 's.id', '=', 'd.ra_sale_id'))->pluck('d.discount_pence', 's.id') : collect();
        $handed = Schema::hasTable('ra_phone_handovers') ? $in(DB::table('ra_phone_handovers as h')->join('ra_sales as s', 's.id', '=', 'h.ra_sale_id'))->pluck('s.id')->flip() : collect();
        $linked = Schema::hasTable('ra_repair_sale_links') ? $in(DB::table('ra_repair_sale_links as k')->join('ra_sales as s', 's.id', '=', 'k.ra_sale_id'))->pluck('s.id')->flip() : collect();
        // What was paid at the sale itself. Money that came later for a sale on account belongs to the day it came, not to the sale.
        $paid = [];
        foreach ($in(DB::table('ra_payments as p')->join('ra_sales as s', 's.id', '=', 'p.ra_sale_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_retail_payment_event_lines as v')->join('ra_retail_payment_events as ev', 'ev.id', '=', 'v.ra_retail_payment_event_id')->whereColumn('v.ra_payment_id', 'p.id')->whereNull('ev.initial_sale_id'))
            ->groupBy('s.id', 'p.method')->get(['s.id', 'p.method', DB::raw('SUM(p.amount_pence) as n')]) as $p) $paid[(int) $p->id][self::way($p->method)] = ($paid[(int) $p->id][self::way($p->method)] ?? 0) + (int) $p->n;

        $g = ['amount' => 0, 'qty' => 0, 'discount' => 0, 'back' => 0, 'backQty' => 0, 'kept' => null, 'ways' => self::WAYS];
        $r = ['ways' => self::WAYS];
        $adds = $split = true; $goods = collect();
        $repair = fn ($l) => $l->sku === RaTillExtras::REPAIR_SKU;
        foreach ($lines->groupBy('sale') as $id => $ls) {
            $sale = $sales[$id] ?? null;
            $total = (int) $ls->sum('gross');
            $ways = ($paid[(int) $id] ?? []) + self::WAYS;
            $left = (int) ($sale->total_pence ?? 0) - array_sum($paid[(int) $id] ?? []);
            if (!$sale || $total !== (int) $sale->total_pence || $left < 0) $adds = false; // the receipt and its lines don't come to the same
            $ways['credit'] += max(0, $left);
            $discount = (int) ($sale->discount_pence ?? 0) + (int) ($off[$id] ?? 0);
            $rep = isset($handed[$id]) || (isset($linked[$id]) && !$ls->contains($repair)) ? $total : (int) $ls->filter($repair)->sum('gross');
            if ($rep === 0) foreach ($ways as $k => $n) $g['ways'][$k] += $n;
            elseif ($rep === $total) foreach ($ways as $k => $n) $r['ways'][$k] += $n;
            else {
                // Repairs and goods on one receipt: which money paid for which is only certain when it was all paid one way.
                $used = array_keys(array_filter($ways));
                if (count($used) === 1 && !$discount) { $r['ways'][$used[0]] += $rep; $g['ways'][$used[0]] += $total - $rep; } else $split = false;
            }
            if ($rep === $total) { if ($discount) $split = false; continue; }
            $mine = $rep ? $ls->reject($repair)->values() : $ls;
            $g['amount'] += (int) $mine->sum('gross') + $discount; $g['discount'] += $discount; $g['qty'] += (int) $mine->sum('qty');
            $goods = $goods->concat($mine);
        }

        // What customers brought back in these dates. A repair charge that was given back is not a sales return.
        $back = PhoneReports::backLines($shop, $branches, $a, $b);
        $of = $back->pluck('sale')->filter()->unique()->values()->all();
        $whole = fn (string $t) => Schema::hasTable($t) ? DB::table($t)->whereIn('ra_sale_id', $of)->pluck('ra_sale_id')->flip() : collect();
        [$gave, $tied] = [$whole('ra_phone_handovers'), $whole('ra_repair_sale_links')];
        $has = DB::table('ra_sale_lines')->whereIn('ra_sale_id', $of)->where('sku', RaTillExtras::REPAIR_SKU)->pluck('ra_sale_id')->flip();
        $repairBack = false;
        foreach ($back as $x) {
            if ($x->sku === RaTillExtras::REPAIR_SKU || isset($gave[$x->sale]) || (isset($tied[$x->sale]) && !isset($has[$x->sale]))) { $repairBack = true; continue; }
            $g['back'] += (int) $x->gross; $g['backQty'] += (int) $x->qty;
        }
        // What the shop kept when it gave back less than the customer had paid.
        if (Schema::hasTable('ra_phone_returns') && Schema::hasColumn('ra_phone_returns', 'kept_pence')) {
            $ids = collect();
            foreach (['ra_phone_return_units', 'ra_phone_return_items'] as $t) if (Schema::hasTable($t) && Schema::hasColumn($t, 'ra_sale_return_id')) $ids = $ids->merge(DB::table("$t as x")->join('ra_sale_returns as t', 't.id', '=', 'x.ra_sale_return_id')
                ->where('t.ra_shop_id', $shop)->whereIn('t.ra_branch_id', $branches)->whereIn('t.status', ['approved', 'completed'])->where('t.approved_at', '>=', $a)->where('t.approved_at', '<', $b)->distinct()->pluck('x.ra_phone_return_id'));
            $g['kept'] = 0;
            foreach ($ids->unique()->chunk(500) as $some) $g['kept'] += (int) DB::table('ra_phone_returns')->where('ra_shop_id', $shop)->where('kind', 'customer')->whereIn('id', $some->all())->sum('kept_pence');
        }
        return ['goods' => $g, 'repair' => $r, 'adds' => $adds, 'split' => $split, 'repairBack' => $repairBack, 'lines' => $goods];
    }

    /** "Sales & Shop Repairs" on Simple, "Sales" on the others. */
    private static function sales(array $s, bool $simple): array
    {
        $g = $s['goods']; $r = $s['repair']['ways'];
        $dash = $simple ? '-' : '';
        $total = $g['amount'] - $g['discount'] - $g['back'] + (int) $g['kept'];
        $rows = [self::row(['Sales Amount', $g['amount'], (string) $g['qty']]), self::row(['Sales Discount', $g['discount'], $dash]), self::row(['Sales Return', $g['back'], (string) $g['backQty']])];
        if ($g['kept'] !== null) $rows[] = self::row(['Sales Return Discount', $g['kept'], $dash]);
        $ways = $g['ways']; $out = false;
        if ($simple) {
            // Money for repairs, when it is certain which money that was and none of it was given back in these dates.
            $sure = $s['split'] && $s['adds'] && !$s['repairBack'];
            if ($sure) array_push($rows, self::row(['Shop Repair Cash', $r['cash'], $dash]), self::row(['Shop Repair Card', $r['card'], $dash]));
            // The total is these lines added up, so it only shows when every repair was paid by cash or card.
            $total = $sure && !($r['bank'] + $r['credit'] + $r['other']) ? $total + $r['cash'] + $r['card'] : null;
            foreach ($r as $k => $n) $ways[$k] += $n;
            $out = !$sure || $total === null;
        }
        if ($total !== null) $rows[] = self::row(['Sales Total', $total, ''], 'bold');
        // How it was paid, when that comes to the total: no return in these dates, and nothing paid a way the old POS has no line for.
        if ($total !== null && $s['split'] && $s['adds'] && !$g['back'] && !(int) $g['kept'] && !$ways['other'] && array_sum($ways) === $total)
            array_push($rows, self::row([$simple ? 'Sales & Shop Repairs Breakdown' : 'Sales breakdown', null, null], 'group'), self::row(['Cash', $ways['cash'], '']), self::row(['Card', $ways['card'], '']), self::row(['Bank', $ways['bank'], '']), self::row(['Credit', $ways['credit'], '']));
        else $out = true;
        return ['title' => $simple ? 'Sales & Shop Repairs' : 'Sales', 'tables' => [self::table(['Description', 'Amount', $simple ? 'Qty' : 'Quantity'], $rows)], 'note' => $out || $g['kept'] === null ? self::LEFT_OUT : ''];
    }

    /** "Item Breakdown — IMEI": one line for each kind of phone sold. */
    private static function breakdown(int $shop, array $branches, array $s): array
    {
        $lines = $s['lines']->whereNotNull('unit');
        $units = self::units($shop, $branches, $lines->pluck('unit')->all());
        $t = [];
        foreach ($lines as $l) { $name = self::item($units[(int) $l->unit] ?? null, (string) $l->name)[1]; $t[$name] ??= [0, 0]; $t[$name][0] += $l->qty; $t[$name][1] += $l->gross; }
        uksort($t, 'strnatcasecmp');
        $rows = [];
        foreach ($t as $name => [$n, $p]) $rows[] = self::row([(string) $name, (string) $n, $p, 0, $p]);
        $rows[] = self::row(['Total', (string) array_sum(array_column($t, 0)), $sum = array_sum(array_column($t, 1)), 0, $sum], 'bold');
        // A discount is taken off the whole sale, so what each phone was before it, and its share of it, is not kept.
        $off = $s['goods']['discount'] > 0;
        return ['title' => 'Item Breakdown — IMEI', 'tables' => [self::table(['Description', 'Qty', 'Amount', 'Discount', 'After discount'], $rows, $off ? [2, 3] : [])], 'note' => $off ? self::LEFT_OUT : ''];
    }

    /** "Item Sales": phones by type and kind, then everything else that was sold. */
    private static function itemSales(int $shop, array $branches, array $s): array
    {
        $off = $s['goods']['discount'] > 0;
        [$phones, $rest] = $s['lines']->partition(fn ($l) => $l->unit !== null);
        $units = self::units($shop, $branches, $phones->pluck('unit')->all());
        $t = [];
        foreach ($phones as $l) { [$type, $name] = self::item($units[(int) $l->unit] ?? null, (string) $l->name); $t[$type][$name] ??= [0, 0]; $t[$type][$name][0] += $l->qty; $t[$type][$name][1] += $l->gross; }
        uksort($t, 'strnatcasecmp');
        $rows = [];
        foreach ($t as $type => $items) {
            uksort($items, 'strnatcasecmp');
            $rows[] = self::row(['Category: '.($type !== '' ? $type : 'Not set'), (string) array_sum(array_column($items, 0)), array_sum(array_column($items, 1))], 'group');
            foreach ($items as $name => [$n, $p]) $rows[] = self::row([(string) $name, (string) $n, $p]);
        }
        $o = [];
        foreach ($rest as $l) { $o[$l->name] ??= [0, 0, 0, 0]; $o[$l->name][0] += $l->qty; $o[$l->name][1] += $l->gross; $o[$l->name][2] += $l->cost; $o[$l->name][3] += $l->profit; }
        uksort($o, 'strnatcasecmp');
        $more = [];
        foreach ($o as $name => [$n, $p, $c, $f]) $more[] = self::row([(string) $name, (string) $n, $p, $c, $f]);
        $more[] = self::row(['GRAND TOTAL', (string) array_sum(array_column($o, 0)), array_sum(array_column($o, 1)), array_sum(array_column($o, 2)), array_sum(array_column($o, 3))], 'bold');
        return ['title' => 'Item Sales', 'tables' => [self::table(['IMEI Item', 'Quantity', 'Amount'], $rows, $off ? [2] : []), self::table(['NON IMEI Item', 'Quantity', 'Amount', 'Cost', 'Profit'], $more, $off ? [2] : [])],
            'note' => trim(($off ? self::LEFT_OUT.' ' : '').'Profit is after VAT and before returns.')];
    }

    /** "Shop Repairs Only" on Simple, "Shop Repairs" on the others: the charges of repairs booked in, repaired and handed over, as the repairs report counts them. */
    private static function repairs(int $shop, array $branches, string $from, string $to, bool $qty): ?array
    {
        if (!PhoneRepairs::on()) return null;
        [$a, $b] = [PhoneMoves::day($from), PhoneMoves::day($to, 1)];
        $n = $p = ['in' => 0, 'fixed' => 0, 'handed' => 0];
        foreach (PhoneRepairs::tickets($shop, $branches)->where(fn ($w) => $w->where('r.created_at', '>=', $a)->orWhere('h.created_at', '>=', $a)->orWhere('r.updated_at', '>=', $a))->get() as $t)
            foreach (['in' => $t->created_at, 'fixed' => $t->repaired_at, 'handed' => $t->handed_at] as $k => $at) if ($at && $at >= $a && $at < $b) { $n[$k]++; $p[$k] += (int) $t->quote_pence; }
        $rows = [self::row(['Shop Repairs Amount — booked', $p['in'], (string) $n['in']]), self::row(['Shop Repairs Amount — repaired', $p['fixed'], (string) $n['fixed']]), self::row(['Shop Repairs Amount — handed over', $p['handed'], (string) $n['handed']])];
        // The extra charge typed on a handover.
        if (Schema::hasTable('ra_phone_handovers') && Schema::hasTable('ra_sale_extras')) {
            $x = DB::table('ra_phone_handovers as h')->join('ra_sales as s', 's.id', '=', 'h.ra_sale_id')->join('ra_sale_extras as e', 'e.ra_sale_id', '=', 's.id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed')
                ->where('s.created_at', '>=', $a)->where('s.created_at', '<', $b)->where('e.charge_pence', '>', 0)->selectRaw('COALESCE(SUM(e.charge_pence), 0) as p, COUNT(*) as n')->first();
            $rows[] = self::row(['Shop Repairs Additional Charges', (int) $x->p, (string) $x->n]);
        }
        return ['title' => $qty ? 'Shop Repairs' : 'Shop Repairs Only', 'tables' => [self::table(['Description', 'Amount', 'Quantity'], $rows, $qty ? [] : [2])], 'note' => ''];
    }

    /**
     * "Money Paid Out": the Expenses page and payments made on the Accounts pages, as Accounts::flow counts them, split by cash and not cash.
     * The old POS has two lines, Cash and Bank, so a card payment or a Direct Debit is under Bank: that is where the money left from.
     */
    private static function paidOut(int $shop, array $branches, string $from, string $to): array
    {
        $t = ['expense' => ['cash' => 0, 'bank' => 0], 'other' => ['cash' => 0, 'bank' => 0]];
        $side = fn (string $m) => $m === 'cash' ? 'cash' : 'bank';
        if (Schema::hasTable('ra_expenses')) foreach (DB::table('ra_expenses')->where('ra_shop_id', $shop)->where(fn ($q) => $q->whereNull('ra_branch_id')->orWhereIn('ra_branch_id', $branches))->whereNull('removed_at')->where('method', '!=', 'other')->whereBetween('spent_on', [$from, $to])
            ->groupBy('method')->select('method', DB::raw('SUM(total_pence) as n'))->pluck('n', 'method') as $m => $n) $t['expense'][$side((string) $m)] += (int) $n;
        // A part exchange is written as the same payment out and in, so no money moved: it is not paid out.
        if (Accounts::on($shop)) foreach (DB::table('ra_account_money as m')->join('ra_trade_accounts as a', 'a.id', '=', 'm.account_id')->where('m.ra_shop_id', $shop)->whereIn('m.ra_branch_id', $branches)->whereNull('m.removed_at')->where('m.direction', 'out')->whereBetween('m.paid_on', [$from, $to])
            ->where(fn ($q) => $q->whereNull('m.note')->orWhere('m.note', 'not like', 'Part exchange, sale #%'))->groupBy('a.kind', 'm.method')->get(['a.kind', 'm.method', DB::raw('SUM(m.pence) as n')]) as $m) $t[$m->kind === 'expense' ? 'expense' : 'other'][$side((string) $m->method)] += (int) $m->n;
        [$e, $o] = [$t['expense'], $t['other']];
        return ['title' => 'Money Paid Out', 'tables' => [self::table(['Description', 'Amount'], [self::row(['Expenses - Cash', $e['cash']]), self::row(['Expenses - Bank', $e['bank']]), self::row(['Total Expenses', $e['cash'] + $e['bank']]),
            self::row(['Suppliers & others - Cash', $o['cash']]), self::row(['Suppliers & others - Bank', $o['bank']]), self::row(['Total to Suppliers & others', $o['cash'] + $o['bank']]), self::row(['Total Paid Out', $e['cash'] + $e['bank'] + $o['cash'] + $o['bank']], 'bold')])], 'note' => ''];
    }

    /** "Stock with Value at": what is in each place now. */
    private static function stock(int $shop, array $branches): ?array
    {
        $most = 20000;
        $units = PhoneStock::dress($shop, PhoneStock::query($shop, $branches)->whereIn('u.status', PhoneMoves::owned())->limit($most + 1)->get());
        if ($units->count() > $most) return null;
        $worth = !$units->contains(fn ($u) => $u->cost === null);
        $old = ['unprocessed' => 'Unprocessed', 'technician' => 'Repairs', 'qc' => 'Quality Control', 'in_stock' => 'Stock'];
        $rows = []; $n = $p = 0; $all = true;
        $add = function (string $word, int $count, int $pence) use (&$rows, &$n, &$p) { $rows[] = self::row([$word, (string) $count, $pence]); $n += $count; $p += $pence; };
        foreach ($old as $k => $word) $add($word, $units->where('status', $k)->count(), (int) $units->where('status', $k)->sum('cost'));
        // Everything that is not a phone by IMEI, as the Non-IMEI stock list counts it. A count below zero makes the line unsure, so it is left out.
        $other = DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('p.serialized', 0)->where('p.is_active', 1)->where('s.quantity', '!=', 0)->get(['s.quantity', 'p.cost_pence']);
        if ($other->contains(fn ($x) => (int) $x->quantity < 0)) $all = false;
        else { if ($other->contains(fn ($x) => $x->cost_pence === null)) $worth = false; $add('Non-Imei', (int) $other->sum('quantity'), (int) $other->sum(fn ($x) => (int) $x->quantity * (int) $x->cost_pence)); }
        // A place of ours that the old POS doesn't have, after the old ones.
        foreach (array_diff(PhoneMoves::owned(), array_keys($old)) as $k) if ($c = $units->where('status', $k)->count()) $add(PhoneMoves::name($k), $c, (int) $units->where('status', $k)->sum('cost'));
        if ($all) $rows[] = self::row(['Total', (string) $n, $p], 'bold');
        return ['title' => 'Stock with Value at '.now('Europe/London')->format('d/m/Y H:i'), 'tables' => [self::table(['Location', 'Qty', 'Value'], $rows, $worth ? [] : [2])], 'note' => $all && $worth ? '' : self::LEFT_OUT];
    }

    /**
     * "Purchases" and "Item Purchases": the deliveries added on Stock in (trade-ins are deliveries too) and what went back to suppliers,
     * the same sums the accounts use. Goods that came in on a purchase order are not a delivery, so with any of those in the dates both cards are left out.
     * @return list<array>
     */
    private static function bought(int $shop, array $branches, string $from, string $to): array
    {
        [$a, $b] = [PhoneMoves::day($from), PhoneMoves::day($to, 1)];
        if (Schema::hasTable('ra_goods_receipts') && DB::table('ra_goods_receipts')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('created_at', '>=', $a)->where('created_at', '<', $b)->exists()) return [];
        $other = fn (string $t) => Schema::hasColumn($t, 'other_count') ? 'COALESCE(SUM(other_count), 0)' : '0';
        $in = DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereBetween('received_on', [$from, $to])->selectRaw('COALESCE(SUM(cost_pence), 0) as p, COALESCE(SUM(unit_count), 0) + '.$other('ra_phone_batches').' as n')->first();
        $out = DB::table('ra_phone_returns')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('kind', 'supplier')->whereBetween('returned_on', [$from, $to])->selectRaw('COALESCE(SUM(pence), 0) as p, COALESCE(SUM(unit_count), 0) + '.$other('ra_phone_returns').' as n')->first();
        $first = ['title' => 'Purchases', 'tables' => [self::table(['Description', 'Amount', 'Quantity'], [self::row(['Purchase Amount', (int) $in->p, (string) (int) $in->n]), self::row(['Purchase Return', (int) $out->p, (string) (int) $out->n]), self::row(['Purchase Total', (int) $in->p - (int) $out->p, ''], 'bold')])], 'note' => self::LEFT_OUT];

        $units = PhoneStock::dress($shop, PhoneStock::query($shop, $branches)->whereNotNull('i.ra_phone_batch_id')->where('i.received_on', '>=', $from)->where('i.received_on', '<=', $to)->get());
        $known = !$units->contains(fn ($u) => $u->purchase === null);
        $t = [];
        foreach ($units as $u) { $name = self::item($u, (string) $u->name)[1]; $t[$name] ??= [0, 0]; $t[$name][0]++; $t[$name][1] += (int) $u->purchase; }
        uksort($t, 'strnatcasecmp');
        $rows = [];
        foreach ($t as $name => [$n, $p]) $rows[] = self::row([(string) $name, (string) $n, $p]);
        $rows[] = self::row(['GRAND TOTAL', (string) array_sum(array_column($t, 0)), array_sum(array_column($t, 1))], 'bold');
        $more = [];
        $items = Schema::hasTable('ra_phone_batch_items') ? DB::table('ra_phone_batch_items as i')->join('ra_phone_batches as o', 'o.id', '=', 'i.ra_phone_batch_id')->where('o.ra_shop_id', $shop)->whereIn('o.ra_branch_id', $branches)->whereBetween('o.received_on', [$from, $to])
            ->groupBy('i.name')->orderBy('i.name')->get(['i.name', DB::raw('SUM(i.quantity) as n'), DB::raw('SUM(i.quantity * i.each_pence) as p')]) : collect();
        foreach ($items as $i) $more[] = self::row([(string) $i->name, (string) (int) $i->n, (int) $i->p]);
        $more[] = self::row(['GRAND TOTAL', (string) (int) $items->sum('n'), (int) $items->sum('p')], 'bold');
        return [$first, ['title' => 'Item Purchases', 'tables' => [self::table(['IMEI Item', 'Quantity', 'Amount'], $rows, $known ? [] : [2]), self::table(['NON IMEI Item', 'Quantity', 'Amount'], $more)], 'note' => $known ? '' : self::LEFT_OUT]];
    }
}
