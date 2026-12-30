<?php

namespace App\Services\Reports;

use App\Services\RaCustomerRecords;
use App\Services\RaStaffHours as H;
use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's detailed reports. Each returns columns [label, type], rows, an optional total row and notes.
 * Types: text, int, money (pence), pct, date, time. $branches null means the whole shop.
 * Days follow UK time. Sales count on the day they were made, credits on the day they were issued.
 */
final class RaShopReports
{
    public const MAX_ROWS = 2000;

    /** Only sales rung up by this person (the dashboard's staff filter). */
    public ?int $seller = null;

    /** key => [name, group, what it shows, owner only, uses dates] */
    public const LIST = [
        'profit' => ['Profit and loss', 'Money', 'What you took, what it cost and what is left.', true, true],
        'cash' => ['Money in and out', 'Money', 'What was really received and paid out, on the day it moved.', true, true],
        'revenue' => ['Revenue by day or month', 'Money', 'Sales and credits for each day, or each month for longer periods.', false, true],
        'payments' => ['Money taken by payment type', 'Money', 'Cash, card and other payments, less refunds.', false, true],
        'transactions' => ['Transaction log', 'Money', 'Every sale, refund and cash movement in order.', false, true],
        'tills' => ['Till sessions', 'Money', 'Each time a till was opened and closed, and any difference.', false, true],
        'expenses' => ['Expenses', 'Money', 'What the shop spent, by category.', false, true],
        'types' => ['Sales by item type', 'Sales', 'Units, sales and profit for each category.', false, true],
        'items' => ['Sales by item', 'Sales', 'Units, sales and profit for each product.', false, true],
        'sources' => ['How customers found you', 'Sales', 'New customers and their sales, by where they heard about you.', false, true],
        'repairs' => ['Repair ticket items', 'Repairs', 'Each repair booked in, with its price, parts and status.', false, true],
        'parts' => ['Parts used', 'Repairs', 'Parts fitted in repairs and what they cost.', false, true],
        'stock' => ['Stock summary', 'Stock', 'What you hold now, at cost and at selling price.', false, false],
        'adjustments' => ['Stock changes', 'Stock', 'Stock added, removed or corrected outside a sale.', false, true],
        'tradeins' => ['Devices bought in', 'Stock', 'Devices bought from customers, and the profit once sold.', false, true],
    ];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_sale_line_costs') && RaShopFeatures::allows($shop, 'shop-reports');
    }

    public static function chips(): array
    {
        $n = CarbonImmutable::now(H::TZ);
        $d = fn ($a, $b) => [$a->toDateString(), $b->toDateString()];
        return ['Today' => $d($n, $n), 'Yesterday' => $d($n->subDay(), $n->subDay()), 'Last 7 days' => $d($n->subDays(6), $n), 'This month' => $d($n->startOfMonth(), $n),
            'Last month' => $d($n->subMonthNoOverflow()->startOfMonth(), $n->subMonthNoOverflow()->endOfMonth()), 'This year' => $d($n->startOfYear(), $n)];
    }

    /** @return array{columns: list<array{string,string}>, rows: list<array>, total: ?array, notes: list<string>} */
    public function build(string $key, int $shop, string $from, string $to, ?array $branches): array
    {
        if (in_array($key, ['profit', 'types', 'items', 'tradeins'], true)) RaSaleCosts::stamp($shop);
        return $this->$key($shop, $from, $to, $branches) + ['total' => null, 'notes' => []];
    }

    // ---- Shared figures -------------------------------------------------------------------------

    private function scope($q, string $t, int $shop, ?array $branches)
    {
        return $q->where($t.'.ra_shop_id', $shop)->when($branches !== null, fn ($x) => $x->whereIn($t.'.ra_branch_id', $branches));
    }

    private function during($q, string $col, string $from, string $to)
    {
        [$a, $b] = H::range($from, $to);
        return $q->where($col, '>=', $a)->where($col, '<', $b);
    }

    private function sales(int $shop, string $from, string $to, ?array $branches)
    {
        return $this->during($this->scope(DB::table('ra_sales as s'), 's', $shop, $branches)->where('s.status', 'completed'), 's.created_at', $from, $to)->when($this->seller, fn ($q) => $q->where('s.user_id', $this->seller));
    }

    /** Credit notes and account credits, each with the return it belongs to. */
    private function credits(int $shop, string $from, string $to, ?array $branches): Collection
    {
        $cols = ['k.ra_sale_return_id', 'k.total_pence', 'k.vat_pence', 'k.issued_at', 'k.ra_sale_id'];
        $a = $this->during($this->scope(DB::table('ra_credit_notes as k'), 'k', $shop, $branches), 'k.issued_at', $from, $to)->get($cols);
        $b = $this->during($this->scope(DB::table('ra_retail_account_credits as k'), 'k', $shop, $branches)->where('k.status', 'issued'), 'k.issued_at', $from, $to)->get($cols);
        $all = $a->concat($b);
        if (!$this->seller) return $all;
        $mine = $all->pluck('ra_sale_id')->unique()->chunk(500)->flatMap(fn ($ids) => DB::table('ra_sales')->whereIn('id', $ids)->where('user_id', $this->seller)->pluck('id'))->flip();
        return $all->filter(fn ($c) => $mine->has($c->ra_sale_id))->values();
    }

    /** Sold lines with their time, sales before VAT and cost, for the dashboard chart. Returns are left out. */
    public function lineCosts(int $shop, string $from, string $to, ?array $branches): iterable
    {
        RaSaleCosts::stamp($shop);
        return $this->sales($shop, $from, $to, $branches)->join('ra_sale_lines as l', 'l.ra_sale_id', '=', 's.id')->leftJoin('ra_sale_line_costs as c', 'c.ra_sale_line_id', '=', 'l.id')
            ->selectRaw('s.created_at, l.line_pence - l.vat_pence as net, CASE WHEN l.sku = ? THEN 0 ELSE l.quantity * COALESCE(c.unit_cost_pence, 0) END as cost', [RaSaleCosts::REPAIR_SKU])->cursor();
    }

    /** Sold and returned per product line: name, sku, category, units, net, cost, plus whether a cost was missing or estimated. */
    private function lines(int $shop, string $from, string $to, ?array $branches): Collection
    {
        $cols = "l.ra_product_id, l.product_name, l.sku, p.name as p_name, p.category, COALESCE(c.unit_cost_pence, 0) as unit_cost, COALESCE(c.estimated, 0) as estimated";
        $sold = $this->sales($shop, $from, $to, $branches)->join('ra_sale_lines as l', 'l.ra_sale_id', '=', 's.id')->leftJoin('ra_products as p', 'p.id', '=', 'l.ra_product_id')
            ->leftJoin('ra_sale_line_costs as c', 'c.ra_sale_line_id', '=', 'l.id')->selectRaw($cols.', l.quantity as sold, 0 as returned, l.line_pence as gross, l.vat_pence as vat, 1 as restock')->get();
        $ids = $this->credits($shop, $from, $to, $branches)->pluck('ra_sale_return_id')->filter()->unique();
        $back = collect();
        // A phone trader's bulk return can wait in QC or Unprocessed. The shop still has that phone, so its cost isn't lost.
        $kept = \App\Services\Phones\PhoneTrade::shop($shop) ? ', CASE WHEN r.restock = 1 OR EXISTS (SELECT 1 FROM ra_phone_return_units x WHERE x.ra_sale_return_id = r.ra_sale_return_id AND x.ra_serial_unit_id = l.ra_serial_unit_id) THEN 1 ELSE 0 END as restock' : ', r.restock';
        foreach ($ids->chunk(500) as $part) $back = $back->concat(DB::table('ra_sale_return_lines as r')->join('ra_sale_lines as l', 'l.id', '=', 'r.ra_sale_line_id')->leftJoin('ra_products as p', 'p.id', '=', 'l.ra_product_id')
            ->leftJoin('ra_sale_line_costs as c', 'c.ra_sale_line_id', '=', 'l.id')->whereIn('r.ra_sale_return_id', $part)
            ->selectRaw($cols.', 0 as sold, r.quantity as returned, r.amount_pence as gross, r.vat_pence as vat'.$kept)->get());
        return $sold->concat($back)->each(function ($l) {
            $l->repair = $l->sku === RaSaleCosts::REPAIR_SKU;
            $back = (int) $l->returned > 0;
            $l->net = ((int) $l->gross - (int) $l->vat) * ($back ? -1 : 1);
            // Only goods put back on the shelf give their cost back.
            $units = $back ? ($l->restock ? -(int) $l->returned : 0) : (int) $l->sold;
            $l->cost = $l->repair ? 0 : $units * (int) $l->unit_cost;
            $l->missing = !$l->repair && (int) $l->unit_cost === 0 && (int) $l->sold > 0;
        });
    }

    private function costNotes(Collection $lines): array
    {
        $n = [];
        if ($m = $lines->where('missing', true)->count()) $n[] = $m.' sold '.($m === 1 ? 'line has' : 'lines have').' no cost price, so profit looks higher than it is. Add cost prices to your products.';
        if ($e = $lines->where('estimated', 1)->where('sold', '>', 0)->count()) $n[] = $e.' older sold '.($e === 1 ? 'line uses' : 'lines use')." today's cost price, because the cost at the time was not kept.";
        return $n;
    }

    private static function pct(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part * 100 / $whole, 1) : null;
    }

    /** Every figure behind the profit report; the dashboard uses it too. All before VAT. */
    public function figures(int $shop, string $from, string $to, ?array $branches): array
    {
        RaSaleCosts::stamp($shop);
        $s = $this->sales($shop, $from, $to, $branches)->selectRaw('COUNT(*) n, COALESCE(SUM(s.total_pence),0) gross, COALESCE(SUM(s.vat_pence),0) vat')->first();
        $cr = $this->credits($shop, $from, $to, $branches);
        $lines = $this->lines($shop, $from, $to, $branches);
        // Repair invoices count unless the same repair was also put through the till.
        $inv = $this->during($this->scope(DB::table('ra_repair_issued_invoices as i'), 'i', $shop, $branches)->whereNotIn('i.status', ['cancelled', 'void', 'voided']), 'i.issued_at', $from, $to)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_repair_sale_links as k')->join('ra_sales as z', 'z.id', '=', 'k.ra_sale_id')->whereColumn('k.ra_repair_id', 'i.ra_repair_id')->where('z.status', 'completed'))
            ->when(Schema::hasTable('ra_till_extras'), fn ($w) => $w->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_till_extras as k')->join('ra_sales as z', 'z.id', '=', 'k.ra_sale_id')->whereColumn('k.ra_repair_id', 'i.ra_repair_id')->where('z.status', 'completed')))
            ->selectRaw('COUNT(*) n, COALESCE(SUM(i.gross_pence),0) gross, COALESCE(SUM(i.vat_pence),0) vat')->first();
        $parts = (int) $this->during($this->scope(DB::table('ra_repair_parts as x'), 'x', $shop, $branches), 'x.created_at', $from, $to)->sum(DB::raw('x.quantity * x.unit_cost_pence'));
        $exp = Schema::hasTable('ra_expenses') ? RaExpenses::query($shop, $from, $to, $branches)->groupBy('c.name')->orderBy('c.name')->selectRaw('c.name, SUM(e.total_pence - e.vat_pence) p')->pluck('p', 'name')->map(fn ($p) => (int) $p)->all() : [];
        // A pay run counts in the period it ends in. It covers the whole shop, so it is left out when only some branches are shown.
        $pay = $branches === null && Schema::hasTable('ra_staff_pay_lines') ? (int) DB::table('ra_staff_pay_lines as l')->join('ra_staff_pay_runs as r', 'r.id', '=', 'l.ra_staff_pay_run_id')->where('r.ra_shop_id', $shop)
            ->where('r.status', 'open')->where('r.to_date', '>=', $from)->where('r.to_date', '<=', $to)->sum('l.total_pence') : 0;
        $f = ['sales_count' => (int) $s->n, 'sales_gross' => (int) $s->gross, 'sales_net' => (int) $s->gross - (int) $s->vat, 'vat' => (int) $s->vat + (int) $inv->vat - (int) $cr->sum('vat_pence'),
            'credits_gross' => (int) $cr->sum('total_pence'), 'credits_net' => (int) $cr->sum('total_pence') - (int) $cr->sum('vat_pence'), 'invoices_count' => (int) $inv->n, 'invoices_gross' => (int) $inv->gross,
            'invoices_vat' => (int) $inv->vat, 'invoices_net' => (int) $inv->gross - (int) $inv->vat, 'cost' => (int) $lines->sum('cost'), 'parts' => $parts, 'expenses' => $exp, 'expenses_total' => array_sum($exp), 'pay' => $pay];
        $f['income'] = $f['sales_net'] - $f['credits_net'] + $f['invoices_net'];
        $f['gross_profit'] = $f['income'] - $f['cost'] - $f['parts'];
        $f['net_profit'] = $f['gross_profit'] - $f['expenses_total'] - $f['pay'];
        $f['notes'] = $this->costNotes($lines);
        $loose = $this->unbilled($shop, $from, $to, $branches);
        if ($loose->n) $f['notes'][] = $loose->n.' finished '.((int) $loose->n === 1 ? 'repair' : 'repairs').' priced at £'.number_format($loose->p / 100, 2).' in total '.((int) $loose->n === 1 ? 'has' : 'have').' no invoice or till sale, so '.((int) $loose->n === 1 ? 'it is' : 'they are').' not counted.';
        return $f;
    }

    /** Repairs finished in the period with a price but no invoice and no linked sale. */
    private function unbilled(int $shop, string $from, string $to, ?array $branches): object
    {
        $ids = $this->during($this->scope(DB::table('ra_repair_events as e')->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id'), 'r', $shop, $branches)->whereIn('e.new_status', ['completed', 'collected']), 'e.created_at', $from, $to)
            ->whereIn('r.status', ['completed', 'collected'])->where('r.quote_pence', '>', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_repair_issued_invoices as i')->whereColumn('i.ra_repair_id', 'r.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_repair_sale_links as k')->whereColumn('k.ra_repair_id', 'r.id'))
            ->when(Schema::hasTable('ra_till_extras'), fn ($w) => $w->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_till_extras as k')->whereColumn('k.ra_repair_id', 'r.id')->whereNotNull('k.ra_sale_id')))->distinct()->pluck('r.quote_pence', 'r.id');
        return (object) ['n' => $ids->count(), 'p' => (int) $ids->sum()];
    }

    // ---- Money ----------------------------------------------------------------------------------

    private function profit(int $shop, string $from, string $to, ?array $branches): array
    {
        $f = $this->figures($shop, $from, $to, $branches);
        $rows = [['Sales', $f['sales_net'], ''], ['Less credits and refunds', -$f['credits_net'], '']];
        if ($f['invoices_net']) $rows[] = ['Repair invoices', $f['invoices_net'], ''];
        $rows[] = ['Income', $f['income'], 'sum'];
        $rows[] = ['Cost of items sold', -$f['cost'], ''];
        $rows[] = ['Parts used in repairs', -$f['parts'], ''];
        $rows[] = ['Gross profit', $f['gross_profit'], 'sum'];
        foreach ($f['expenses'] as $name => $p) $rows[] = [$name, -$p, ''];
        if ($f['pay']) $rows[] = ['Staff pay', -$f['pay'], ''];
        $rows[] = [$f['net_profit'] < 0 ? 'Loss' : 'Net profit', $f['net_profit'], 'sum'];
        $notes = ['All figures are before VAT. This is a guide for running the shop, not a set of accounts.'];
        if ($f['income'] > 0) $notes[] = 'Gross profit is '.self::pct($f['gross_profit'], $f['income']).'% of income. Net profit is '.self::pct($f['net_profit'], $f['income']).'%.';
        if ($branches !== null) $notes[] = 'Staff pay and whole-shop expenses are left out when you look at one branch.';
        elseif ($f['pay']) $notes[] = 'Staff pay comes from your pay runs. Do not also add wages as an expense.';
        return ['columns' => [['', 'text'], ['Amount', 'money']], 'rows' => array_map(fn ($r) => [$r[0], $r[1]], $rows), 'strong' => array_keys(array_filter($rows, fn ($r) => $r[2] === 'sum')), 'notes' => array_merge($notes, $f['notes'])];
    }

    private function revenue(int $shop, string $from, string $to, ?array $branches): array
    {
        $daily = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) <= 62;
        $key = fn ($at) => H::local((string) $at)->format($daily ? 'Y-m-d' : 'Y-m');
        $out = [];
        $add = function ($k, $i, $v) use (&$out) { $out[$k] = $out[$k] ?? [0, 0, 0, 0]; $out[$k][$i] += (int) $v; };
        foreach ($this->sales($shop, $from, $to, $branches)->select(['s.created_at', 's.total_pence', 's.vat_pence'])->cursor() as $s) { $k = $key($s->created_at); $add($k, 0, 1); $add($k, 1, $s->total_pence); $add($k, 3, $s->vat_pence); }
        foreach ($this->credits($shop, $from, $to, $branches) as $c) { $k = $key($c->issued_at); $add($k, 2, $c->total_pence); $add($k, 3, -$c->vat_pence); }
        ksort($out);
        // The chart keeps days (or months) with no sales, so the gaps show.
        $chart = [];
        $end = CarbonImmutable::parse($to);
        for ($d = CarbonImmutable::parse($from)->startOf($daily ? 'day' : 'month'); $out && $d <= $end; $d = $daily ? $d->addDay() : $d->addMonth()) { $o = $out[$d->format($daily ? 'Y-m-d' : 'Y-m')] ?? [0, 0, 0, 0]; $chart[] = [$d->format($daily ? 'D j M' : 'M Y'), $o[1] - $o[2]]; }
        $rows = [];
        foreach ($out as $k => [$n, $gross, $credit, $vat]) $rows[] = [CarbonImmutable::parse($daily ? $k : $k.'-01')->format($daily ? 'D j M Y' : 'F Y'), $n, $gross, $credit, $gross - $credit, $vat];
        return ['columns' => [[$daily ? 'Day' : 'Month', 'text'], ['Sales', 'int'], ['Taken', 'money'], ['Credits', 'money'], ['After credits', 'money'], ['VAT included', 'money']], 'rows' => $rows, 'total' => self::sum($rows, 'Total', [1, 2, 3, 4, 5]),
            'chart' => $chart, 'notes' => ['Amounts include VAT.']];
    }

    private function payments(int $shop, string $from, string $to, ?array $branches): array
    {
        $in = $this->during($this->scope(DB::table('ra_payments as y')->join('ra_sales as s', 's.id', '=', 'y.ra_sale_id'), 's', $shop, $branches)->where('s.status', 'completed')->when($this->seller, fn ($q) => $q->where('s.user_id', $this->seller)), 'y.created_at', $from, $to)
            ->when(\Illuminate\Support\Facades\Schema::hasTable('ra_payment_labels'), fn ($q) => $q->leftJoin('ra_payment_labels as pl', 'pl.ra_payment_id', '=', 'y.id')->groupBy('y.method', 'pl.label')->selectRaw('COALESCE(pl.label, y.method) as method, COUNT(*) n, SUM(y.amount_pence) p'),
                fn ($q) => $q->groupBy('y.method')->selectRaw('y.method, COUNT(*) n, SUM(y.amount_pence) p'))->get()->keyBy(fn ($r) => $r->method === 'Store credit' ? 'store_credit' : $r->method);
        $out = $this->during($this->scope(DB::table('ra_sale_refunds as f'), 'f', $shop, $branches)->where('f.status', 'completed')->when($this->seller, fn ($q) => $q->whereIn('f.ra_sale_id', DB::table('ra_sales')->where('ra_shop_id', $shop)->where('user_id', $this->seller)->select('id'))), 'f.completed_at', $from, $to)->groupBy('f.method')->selectRaw('f.method, SUM(f.amount_pence) p')->pluck('p', 'method');
        $rows = [];
        foreach ($in->keys()->concat($out->keys())->unique() as $m) { $a = (int) ($in[$m]->p ?? 0); $b = (int) ($out[$m] ?? 0); $rows[] = [self::method($m), (int) ($in[$m]->n ?? 0), $a, $b, $a - $b]; }
        usort($rows, fn ($x, $y) => $y[4] <=> $x[4]);
        return ['columns' => [['Paid by', 'text'], ['Payments', 'int'], ['Taken', 'money'], ['Refunded', 'money'], ['Left', 'money']], 'rows' => $rows, 'total' => self::sum($rows, 'Total', [1, 2, 3, 4]),
            'notes' => ['Payments count on the day the money was taken, which can be after the sale.']];
    }

    /** Cash basis: money on the day it moved. Gift cards, points, store credit and customer accounts are not new money when they are used. */
    private function cash(int $shop, string $from, string $to, ?array $branches): array
    {
        $not = ['gift_card', 'loyalty_points', 'store_credit', 'Store credit', 'credit_account'];
        $in = (int) $this->during($this->scope(DB::table('ra_payments as y')->join('ra_sales as s', 's.id', '=', 'y.ra_sale_id'), 's', $shop, $branches)->where('s.status', 'completed')->whereNotIn('y.method', $not), 'y.created_at', $from, $to)->sum('y.amount_pence');
        $rows = [['Sales and repairs paid for', $in]];
        if (Schema::hasTable('ra_gift_card_entries') && $p = (int) $this->during($this->scope(DB::table('ra_gift_card_entries as g'), 'g', $shop, $branches)->whereNotNull('g.payment_method')->where('g.amount_pence', '>', 0), 'g.created_at', $from, $to)->sum('g.amount_pence')) $rows[] = ['Gift cards sold and topped up', $p];
        if (Schema::hasTable('ra_credit_receipts') && $branches === null && $p = (int) $this->during($this->scope(DB::table('ra_credit_receipts as g'), 'g', $shop, null), 'g.created_at', $from, $to)->sum('g.amount_pence')) $rows[] = ['Customers paying off their accounts', $p];
        $rows[] = ['Money in', $total = array_sum(array_column($rows, 1))];
        $strong = [count($rows) - 1]; $out = [];
        $out['Refunds'] = (int) $this->during($this->scope(DB::table('ra_sale_refunds as f'), 'f', $shop, $branches)->where('f.status', 'completed')->whereNotIn('f.method', $not), 'f.completed_at', $from, $to)->sum('f.amount_pence');
        $out['Devices bought in'] = (int) $this->during($this->scope(DB::table('ra_catalog_buy_intakes as i'), 'i', $shop, $branches)->whereNotIn('i.status', ['cancelled', 'rejected', 'void'])->whereNotIn('i.payment_method', $not), 'i.created_at', $from, $to)->sum('i.acquisition_pence');
        if (RaExpenses::enabled($shop)) foreach (RaExpenses::query($shop, $from, $to, $branches)->groupBy('c.name')->orderBy('c.name')->selectRaw('c.name, SUM(e.total_pence) p')->get() as $e) $out['Expenses: '.$e->name] = (int) $e->p;
        if ($branches === null && Schema::hasTable('ra_staff_pay_lines')) $out['Staff pay'] = (int) DB::table('ra_staff_pay_lines as l')->join('ra_staff_pay_runs as r', 'r.id', '=', 'l.ra_staff_pay_run_id')->where('l.ra_shop_id', $shop)->where('r.status', '<>', 'cancelled')->whereBetween('l.paid_on', [$from, $to])->sum('l.total_pence');
        foreach ($out as $name => $p) if ($p) $rows[] = [$name, -$p];
        $rows[] = ['Money out', -array_sum($out)]; $strong[] = count($rows) - 1;
        $rows[] = ['Left', $total - array_sum($out)]; $strong[] = count($rows) - 1;
        $notes = ['Figures include VAT. Gift cards, points, store credit and customer accounts count when the money arrives, not when they are used.', 'Money paid to suppliers shows here once you enter it as an expense.'];
        if ($branches !== null) $notes[] = 'Staff pay, whole-shop expenses and customer account payments are left out when you look at one branch.';
        return ['columns' => [['', 'text'], ['Amount', 'money']], 'rows' => $rows, 'strong' => $strong, 'notes' => $notes];
    }

    public static function method(?string $m): string
    {
        return ['cash' => 'Cash', 'card_recorded' => 'Card', 'bank_transfer_recorded' => 'Bank transfer', 'stripe' => 'Online card (Stripe)', 'credit_account' => 'On account'][$m] ?? ucfirst(str_replace('_', ' ', (string) ($m ?: 'Not recorded')));
    }

    private function transactions(int $shop, string $from, string $to, ?array $branches): array
    {
        $lim = self::MAX_ROWS + 1;
        $rows = $this->sales($shop, $from, $to, $branches)->leftJoin('users as u', 'u.id', '=', 's.user_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')->orderByDesc('s.created_at')->limit($lim)
            ->get(['s.created_at as at', 's.id', 's.total_pence as p', 's.payment_method as m', 'u.name', 'b.name as branch'])->map(fn ($r) => [$r->at, 'Sale', 'RA-'.str_pad((string) $r->id, 6, '0', STR_PAD_LEFT), self::method($r->m), $r->branch, $r->name, (int) $r->p]);
        $rows = $rows->concat($this->during($this->scope(DB::table('ra_sale_refunds as f'), 'f', $shop, $branches)->where('f.status', 'completed'), 'f.completed_at', $from, $to)->leftJoin('users as u', 'u.id', '=', DB::raw('COALESCE(f.completed_by, f.created_by)'))->join('ra_branches as b', 'b.id', '=', 'f.ra_branch_id')
            ->orderByDesc('f.completed_at')->limit($lim)->get(['f.completed_at as at', 'f.ra_sale_id', 'f.amount_pence as p', 'f.method as m', 'u.name', 'b.name as branch'])->map(fn ($r) => [$r->at, 'Refund', 'RA-'.str_pad((string) $r->ra_sale_id, 6, '0', STR_PAD_LEFT), self::method($r->m), $r->branch, $r->name, -(int) $r->p]));
        $rows = $rows->concat($this->during($this->scope(DB::table('ra_cash_entries as x'), 'x', $shop, $branches)->whereIn('x.type', ['cash_in', 'cash_out']), 'x.created_at', $from, $to)->leftJoin('users as u', 'u.id', '=', 'x.actor_id')->join('ra_branches as b', 'b.id', '=', 'x.ra_branch_id')
            ->orderByDesc('x.created_at')->limit($lim)->get(['x.created_at as at', 'x.type', 'x.reason', 'x.amount_pence as p', 'u.name', 'b.name as branch'])->map(fn ($r) => [$r->at, $r->type === 'cash_in' ? 'Cash in' : 'Cash out', (string) $r->reason, 'Cash', $r->branch, $r->name, (int) $r->p]));
        $rows = $rows->sortByDesc(fn ($r) => (string) $r[0])->values();
        return $this->cut(['columns' => [['When', 'time'], ['What', 'text'], ['Reference', 'text'], ['How', 'text'], ['Branch', 'text'], ['By', 'text'], ['Amount', 'money']], 'rows' => $rows->all()]);
    }

    private function tills(int $shop, string $from, string $to, ?array $branches): array
    {
        $rows = $this->during($this->scope(DB::table('ra_cash_sessions as t'), 't', $shop, $branches), 't.opened_at', $from, $to)->join('ra_branches as b', 'b.id', '=', 't.ra_branch_id')->leftJoin('users as o', 'o.id', '=', 't.opened_by')->leftJoin('users as c', 'c.id', '=', 't.closed_by')
            ->orderByDesc('t.opened_at')->limit(self::MAX_ROWS + 1)->get(['t.*', 'b.name as branch', 'o.name as opener', 'c.name as closer'])
            ->map(fn ($t) => [$t->opened_at, $t->branch, $t->opener, $t->closed_at, $t->closer, (int) $t->opening_pence, $t->status === 'closed' ? $t->expected_pence : null, $t->status === 'closed' ? $t->counted_pence : null, $t->status === 'closed' ? $t->variance_pence : null])->all();
        return $this->cut(['columns' => [['Opened', 'time'], ['Branch', 'text'], ['By', 'text'], ['Closed', 'time'], ['By', 'text'], ['Start cash', 'money'], ['Expected', 'money'], ['Counted', 'money'], ['Difference', 'money']], 'rows' => $rows]);
    }

    private function expenses(int $shop, string $from, string $to, ?array $branches): array
    {
        $rows = RaExpenses::query($shop, $from, $to, $branches)->groupBy('c.name')->orderByRaw('SUM(e.total_pence) DESC')->selectRaw('c.name, COUNT(*) n, SUM(e.total_pence) p, SUM(e.vat_pence) v')->get()
            ->map(fn ($r) => [$r->name, (int) $r->n, (int) $r->p, (int) $r->v, (int) $r->p - (int) $r->v])->all();
        return ['columns' => [['Category', 'text'], ['Entries', 'int'], ['Spent', 'money'], ['VAT to claim', 'money'], ['Before VAT', 'money']], 'rows' => $rows, 'total' => self::sum($rows, 'Total', [1, 2, 3, 4]),
            'notes' => $branches === null ? [] : ['Whole-shop expenses are left out when you look at one branch.']];
    }

    // ---- Sales ----------------------------------------------------------------------------------

    private function types(int $shop, string $from, string $to, ?array $branches): array
    {
        return $this->grouped($this->lines($shop, $from, $to, $branches), fn ($l) => $l->repair ? 'Repairs' : (trim((string) $l->category) ?: 'No category'), 'Item type');
    }

    private function items(int $shop, string $from, string $to, ?array $branches): array
    {
        return $this->grouped($this->lines($shop, $from, $to, $branches), fn ($l) => $l->repair ? 'Repair payments' : ($l->ra_product_id ? $l->ra_product_id."\0" : '').($l->p_name ?: $l->product_name)."\0".$l->sku, 'Item', true);
    }

    private function grouped(Collection $lines, callable $by, string $label, bool $sku = false): array
    {
        $rows = [];
        foreach ($lines->groupBy($by) as $k => $g) {
            $net = (int) $g->sum('net'); $cost = (int) $g->sum('cost'); $f = $g->first();
            $name = $sku ? ($f->repair ? $k : ($f->p_name ?: $f->product_name)) : $k;
            $rows[] = array_merge([$name], $sku ? [$f->repair ? '' : (string) $f->sku] : [], [(int) $g->sum('sold'), (int) $g->sum('returned'), $net, $cost, $net - $cost, self::pct($net - $cost, $net)]);
        }
        $i = $sku ? 1 : 0;
        usort($rows, fn ($a, $b) => $b[3 + $i] <=> $a[3 + $i]);
        $total = self::sum($rows, 'Total', [1 + $i, 2 + $i, 3 + $i, 4 + $i, 5 + $i]);
        if ($total) $total[6 + $i] = self::pct((int) $total[5 + $i], (int) $total[3 + $i]);
        return $this->cut(['columns' => array_merge([[$label, 'text']], $sku ? [['SKU', 'text']] : [], [['Sold', 'int'], ['Returned', 'int'], ['Sales before VAT', 'money'], ['Cost', 'money'], ['Profit', 'money'], ['Margin', 'pct']]),
            'rows' => $rows, 'total' => $total, 'chart' => $sku ? null : array_map(fn ($r) => [$r[0], $r[3]], $rows), 'notes' => $this->costNotes($lines)]);
    }

    private function sources(int $shop, string $from, string $to, ?array $branches): array
    {
        $src = RaCustomerRecords::sourcesAvailable() ? 'c.first_source' : 'NULL';
        // Grouped by the plain column (live runs strict GROUP BY); empty and missing sources are joined afterwards.
        $by = fn ($q, string $cols) => $q->when($src !== 'NULL', fn ($x) => $x->groupBy('c.first_source'))->selectRaw("$src as src, $cols")->get()->groupBy(fn ($r) => $r->src ?: '-');
        $new = $by($this->during(DB::table('ra_customers as c')->where('c.ra_shop_id', $shop), 'c.created_at', $from, $to), 'COUNT(*) n')->map->sum('n');
        $sales = $by($this->sales($shop, $from, $to, $branches)->join('ra_customers as c', 'c.id', '=', 's.ra_customer_id'), 'COUNT(DISTINCT c.id) n, COALESCE(SUM(s.total_pence),0) p')->map(fn ($g) => (object) ['n' => $g->sum('n'), 'p' => $g->sum('p')]);
        $rep = $by($this->during($this->scope(DB::table('ra_repairs as r')->join('ra_customers as c', 'c.id', '=', 'r.ra_customer_id'), 'r', $shop, $branches), 'r.created_at', $from, $to), 'COUNT(*) n')->map->sum('n');
        $rows = [];
        foreach ($new->keys()->concat($sales->keys())->concat($rep->keys())->unique() as $k) $rows[] = [$k === '-' ? 'Not recorded' : RaCustomerRecords::sourceLabel($k, $shop), (int) ($new[$k] ?? 0), (int) ($sales[$k]->n ?? 0), (int) ($sales[$k]->p ?? 0), (int) ($rep[$k] ?? 0)];
        usort($rows, fn ($a, $b) => [$b[3], $b[1]] <=> [$a[3], $a[1]]);
        return ['columns' => [['Heard about you from', 'text'], ['New customers', 'int'], ['Customers who bought', 'int'], ['Their sales', 'money'], ['Repairs booked', 'int']], 'rows' => $rows, 'total' => self::sum($rows, 'Total', [1, 2, 3, 4]),
            'notes' => ['Set this on each customer record. New customers are counted for the whole shop. Sales include VAT and leave out walk-in sales with no customer.']];
    }

    // ---- Repairs --------------------------------------------------------------------------------

    private function repairs(int $shop, string $from, string $to, ?array $branches): array
    {
        $reps = $this->during($this->scope(DB::table('ra_repairs as r'), 'r', $shop, $branches), 'r.created_at', $from, $to)->join('ra_branches as b', 'b.id', '=', 'r.ra_branch_id')->leftJoin('users as u', 'u.id', '=', 'r.assigned_to')
            ->orderByDesc('r.id')->limit(self::MAX_ROWS + 1)->get(['r.id', 'r.created_at', 'r.device_brand', 'r.device_model', 'r.fault', 'r.quote_pence', 'r.status', 'b.name as branch', 'u.name as tech']);
        $work = $parts = collect();
        foreach ($reps->pluck('id')->chunk(500) as $ids) {
            $work = $work->concat(DB::table('ra_repair_booking_lines')->whereIn('ra_repair_id', $ids)->orderBy('line_position')->get(['ra_repair_id', 'repair_name']));
            $parts = $parts->concat(DB::table('ra_repair_parts')->whereIn('ra_repair_id', $ids)->groupBy('ra_repair_id')->selectRaw('ra_repair_id, SUM(quantity * unit_cost_pence) p')->get());
        }
        $work = $work->groupBy('ra_repair_id'); $parts = $parts->pluck('p', 'ra_repair_id');
        $rows = $reps->map(fn ($r) => ['#RA-R'.$r->id, $r->created_at, trim($r->device_brand.' '.$r->device_model), isset($work[$r->id]) ? $work[$r->id]->pluck('repair_name')->implode(', ') : mb_strimwidth((string) $r->fault, 0, 80, '…'),
            ucfirst(str_replace('_', ' ', (string) $r->status)), $r->tech ?? 'Not assigned', $r->branch, $r->quote_pence === null ? null : (int) $r->quote_pence, (int) ($parts[$r->id] ?? 0)])->all();
        return $this->cut(['columns' => [['Ticket', 'text'], ['Booked in', 'time'], ['Device', 'text'], ['Work', 'text'], ['Status', 'text'], ['Technician', 'text'], ['Branch', 'text'], ['Price', 'money'], ['Parts cost', 'money']], 'rows' => $rows, 'total' => self::sum($rows, 'Total', [7, 8])]);
    }

    private function parts(int $shop, string $from, string $to, ?array $branches): array
    {
        $rows = $this->during($this->scope(DB::table('ra_repair_parts as x'), 'x', $shop, $branches), 'x.created_at', $from, $to)->leftJoin('ra_products as p', 'p.id', '=', 'x.ra_product_id')->groupBy('x.ra_product_id', 'p.name', 'p.sku')
            ->orderByRaw('SUM(x.quantity) DESC')->selectRaw('p.name, p.sku, COUNT(DISTINCT x.ra_repair_id) r, SUM(x.quantity) q, SUM(x.quantity * x.unit_cost_pence) c')->get()->map(fn ($r) => [$r->name ?? 'Deleted product', (string) $r->sku, (int) $r->r, (int) $r->q, (int) $r->c])->all();
        return $this->cut(['columns' => [['Part', 'text'], ['SKU', 'text'], ['Repairs', 'int'], ['Used', 'int'], ['Cost', 'money']], 'rows' => $rows, 'total' => self::sum($rows, 'Total', [3, 4])]);
    }

    // ---- Stock ----------------------------------------------------------------------------------

    private function stock(int $shop, string $from, string $to, ?array $branches): array
    {
        $rows = $this->scope(DB::table('ra_stocks as k'), 'k', $shop, $branches)->join('ra_products as p', 'p.id', '=', 'k.ra_product_id')->where('k.quantity', '>', 0)
            ->groupBy('p.category')->selectRaw('p.category, COUNT(DISTINCT p.id) n, SUM(k.quantity) q, SUM(k.quantity * p.cost_pence) c, SUM(k.quantity * p.price_pence) s')->get()
            ->groupBy(fn ($r) => trim((string) $r->category) ?: 'No category')->map(fn ($g, $k) => [$k, (int) $g->sum('n'), (int) $g->sum('q'), (int) $g->sum('c'), (int) $g->sum('s')])->sortByDesc(4)->values()->all();
        return ['columns' => [['Category', 'text'], ['Products', 'int'], ['Units', 'int'], ['Value at cost', 'money'], ['Value at selling price', 'money']], 'rows' => $rows, 'total' => self::sum($rows, 'Total', [1, 2, 3, 4]), 'notes' => ['This is your stock right now, using the cost and price on each product. Selling prices are as entered.']];
    }

    private function adjustments(int $shop, string $from, string $to, ?array $branches): array
    {
        $rows = $this->during($this->scope(DB::table('ra_stock_movements as m'), 'm', $shop, $branches)->whereNull('m.ra_sale_id'), 'm.created_at', $from, $to)->leftJoin('ra_products as p', 'p.id', '=', 'm.ra_product_id')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->join('ra_branches as b', 'b.id', '=', 'm.ra_branch_id')
            ->orderByDesc('m.id')->limit(self::MAX_ROWS + 1)->get(['m.created_at', 'p.name', 'p.sku', 'm.quantity_change', 'p.cost_pence', 'm.reason', 'u.name as who', 'b.name as branch'])
            ->map(fn ($r) => [$r->created_at, $r->name ?? 'Deleted product', (string) $r->sku, (int) $r->quantity_change, (int) $r->quantity_change * (int) $r->cost_pence, ucfirst(str_replace('_', ' ', (string) $r->reason)), $r->who, $r->branch])->all();
        return $this->cut(['columns' => [['When', 'time'], ['Product', 'text'], ['SKU', 'text'], ['Change', 'int'], ['Value at cost now', 'money'], ['Why', 'text'], ['By', 'text'], ['Branch', 'text']], 'rows' => $rows]);
    }

    private function tradeins(int $shop, string $from, string $to, ?array $branches): array
    {
        $rows = $this->during($this->scope(DB::table('ra_catalog_buy_intakes as i'), 'i', $shop, $branches)->whereNotIn('i.status', ['cancelled', 'rejected', 'void']), 'i.created_at', $from, $to)->leftJoin('ra_products as p', 'p.id', '=', 'i.product_id')
            ->leftJoin('ra_serial_units as n', 'n.id', '=', 'i.serial_unit_id')->leftJoin('ra_sales as s', fn ($j) => $j->on('s.id', '=', 'n.ra_sale_id')->where('s.status', 'completed'))
            ->leftJoin('ra_sale_lines as l', fn ($j) => $j->on('l.ra_sale_id', '=', 's.id')->on('l.ra_serial_unit_id', '=', 'n.id'))->leftJoin('ra_sale_line_costs as c', 'c.ra_sale_line_id', '=', 'l.id')
            ->join('ra_branches as b', 'b.id', '=', 'i.ra_branch_id')->orderByDesc('i.id')->limit(self::MAX_ROWS + 1)
            ->get(['i.created_at', 'p.name', 'i.imei_serial', 'i.acquisition_pence', 'i.payment_method', 'b.name as branch', 'l.line_pence', 'l.vat_pence', 'c.unit_cost_pence'])
            ->map(fn ($r) => [$r->created_at, $r->name ?? 'Deleted product', (string) $r->imei_serial, $r->branch, self::method($r->payment_method), (int) $r->acquisition_pence, $r->line_pence === null ? null : (int) $r->line_pence,
                $r->line_pence === null ? null : (int) $r->line_pence - (int) $r->vat_pence - (int) ($r->unit_cost_pence ?? $r->acquisition_pence)])->all();
        return $this->cut(['columns' => [['Bought', 'time'], ['Device', 'text'], ['IMEI or serial', 'text'], ['Branch', 'text'], ['Paid by', 'text'], ['Paid', 'money'], ['Sold for', 'money'], ['Profit', 'money']], 'rows' => $rows, 'total' => self::sum($rows, 'Total', [5, 6, 7]),
            'notes' => ['Devices still in stock show no sale. Profit is after VAT, refurbishment parts and labour.']]);
    }

    // ---- Output ---------------------------------------------------------------------------------

    private static function sum(array $rows, string $label, array $cols): ?array
    {
        if (!$rows) return null;
        $t = array_fill(0, count($rows[0]), null);
        $t[0] = $label;
        foreach ($cols as $c) $t[$c] = array_sum(array_column($rows, $c));
        return $t;
    }

    private function cut(array $r): array
    {
        if (count($r['rows']) > self::MAX_ROWS) {
            $r['rows'] = array_slice($r['rows'], 0, self::MAX_ROWS);
            $r['total'] = null;
            $r['notes'][] = 'Only the first '.number_format(self::MAX_ROWS).' rows are shown. Choose fewer days to see the rest.';
        }
        return $r;
    }

    public static function show(mixed $v, string $type): string
    {
        if ($v === null || $v === '') return '';
        return match ($type) {
            'money' => ($v < 0 ? '−£' : '£').number_format(abs($v) / 100, 2), 'int' => number_format((int) $v), 'pct' => $v.'%',
            'time' => H::local((string) $v)->format('j M Y, H:i'), default => (string) $v,
        };
    }

    /** For spreadsheets: money in pounds and counts as numbers. */
    public static function raw(mixed $v, string $type): string|int|float|null
    {
        if ($v === null || $v === '') return null;
        return match ($type) { 'money' => round($v / 100, 2), 'int' => (int) $v, 'pct' => (float) $v, 'time' => H::local((string) $v)->format('Y-m-d H:i'), default => (string) $v };
    }
}
