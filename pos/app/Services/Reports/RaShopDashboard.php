<?php

namespace App\Services\Reports;

use App\Services\RaStaffHours as H;
use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Dashboard figures, monthly targets and business figures (switch shop-dashboard). Same sums as the detailed reports. */
final class RaShopDashboard
{
    /** Widgets in their first order: key => [title, wide] */
    public const WIDGETS = ['days' => ['Sales each day, last 30 days', true], 'types' => ['Sales by item type', false], 'payments' => ['How customers paid', false], 'cost' => ['Sales and what they cost', true],
        'stock' => ['Stock running low', false], 'due' => ['Repairs due', false]];
    /** Targets: metric => [name, money, adds up through the month, hint] */
    public const METRICS = ['sales' => ['Sales', true, true, 'Including VAT, less credits'], 'profit' => ['Gross profit', true, true, 'Before VAT, after the cost of items and parts'], 'average' => ['Average sale', true, false, 'Including VAT'],
        'repairs_in' => ['Repairs booked in', false, true, ''], 'repairs_done' => ['Repairs finished', false, true, ''], 'customers' => ['New customers', false, true, 'Whole shop only']];

    public function __construct(private RaShopReports $reports) {}

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_shop_targets') && Schema::hasTable('ra_sale_line_costs') && RaShopFeatures::allows($shop, 'shop-dashboard');
    }

    public static function chips(): array
    {
        $n = CarbonImmutable::now(H::TZ);
        return RaShopReports::chips() + ['Last 12 months' => [$n->subYear()->addDay()->toDateString(), $n->toDateString()]];
    }

    /** The same number of days just before. */
    public static function before(string $from, string $to): array
    {
        $a = CarbonImmutable::parse($from);
        $days = (int) $a->diffInDays(CarbonImmutable::parse($to)) + 1;
        return [$a->subDays($days)->toDateString(), $a->subDay()->toDateString()];
    }

    private function between($q, string $col, string $from, string $to)
    {
        [$a, $b] = H::range($from, $to);
        return $q->where($col, '>=', $a)->where($col, '<', $b);
    }

    private function in($q, string $t, int $shop, ?array $branches)
    {
        return $q->where($t.'.ra_shop_id', $shop)->when($branches !== null, fn ($x) => $x->whereIn($t.'.ra_branch_id', $branches));
    }

    // ---- Tiles ----------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: ?int, 2: string}> key => [label, pence, hint] */
    public function tiles(int $shop, string $from, string $to, ?array $branches, ?int $seller, bool $owner): array
    {
        $this->reports->seller = $seller;
        $f = $this->reports->figures($shop, $from, $to, $branches);
        $disc = Schema::hasTable('ra_sale_discounts') ? (int) $this->between($this->in(DB::table('ra_sale_discounts as d')->join('ra_sales as s', 's.id', '=', 'd.ra_sale_id'), 's', $shop, $branches), 's.created_at', $from, $to)
            ->where('s.status', 'completed')->when($seller, fn ($q) => $q->where('s.user_id', $seller))->sum('d.discount_pence') : 0;
        $back = (int) $this->between($this->in(DB::table('ra_sale_refunds as f')->join('ra_sales as s', 's.id', '=', 'f.ra_sale_id'), 'f', $shop, $branches), 'f.completed_at', $from, $to)
            ->where('f.status', 'completed')->when($seller, fn ($q) => $q->where('s.user_id', $seller))->sum('f.amount_pence');
        $out = ['sales' => ['Total sales', $f['sales_gross'] - $f['credits_gross'] + ($seller ? 0 : $f['invoices_gross']), 'Including VAT, less credits'], 'vat' => ['VAT in sales', $f['vat'] - ($seller ? $f['invoices_vat'] : 0), 'Less VAT on credits'],
            'discounts' => ['Discounts given', $disc, 'Codes and till discounts'], 'refunds' => ['Refunds paid', $back, 'Money given back']];
        if ($seller) return $out + ['cost' => ['Cost of items sold', $f['cost'], 'Before VAT'], 'gross' => ['Gross profit', $f['sales_net'] - $f['credits_net'] - $f['cost'], 'Sales before VAT, less cost']];
        $out += ['cost' => ['Cost of items and parts', $f['cost'] + $f['parts'], 'Before VAT'], 'gross' => ['Gross profit', $f['gross_profit'], 'Before VAT']];
        if (Schema::hasTable('ra_expenses')) $out['expenses'] = ['Expenses', $f['expenses_total'], 'Before VAT'];
        if ($owner) $out['net'] = [$f['net_profit'] < 0 ? 'Loss' : 'Net profit', $f['net_profit'], $branches === null ? 'After expenses and staff pay' : 'After this branch\'s expenses'];
        return $out + ['owed' => ['Owed from these dates', $this->owed($shop, $branches, $from, $to), 'Left to pay on sales made then'], 'owed_all' => ['Owed to you in total', $this->owed($shop, $branches), 'All unpaid sales up to now']];
    }

    /** Left to pay on part-paid and on-account sales. */
    public function owed(int $shop, ?array $branches, ?string $from = null, ?string $to = null): int
    {
        $q = $this->in(DB::table('ra_retail_payment_accounts as a')->join('ra_sales as s', 's.id', '=', 'a.ra_sale_id'), 'a', $shop, $branches)->where('s.status', 'completed')
            ->whereNotExists(fn ($v) => $v->selectRaw('1')->from('ra_sale_voids as v')->whereColumn('v.ra_sale_id', 's.id')->where('v.status', '!=', 'rejected'));
        if ($from) $q = $this->between($q, 's.created_at', $from, $to);
        $sum = fn ($t, $col, $where) => '(select coalesce(sum(x.'.$col.'),0) from '.$t.' x where x.ra_sale_id = a.ra_sale_id and x.status = \''.$where.'\')';
        return (int) $q->selectRaw('s.total_pence as t, '.$sum('ra_retail_account_credits', 'total_pence', 'issued').' as c, '.$sum('ra_retail_payment_events', 'applied_pence', 'recorded').' as p, '.$sum('ra_sale_refunds', 'amount_pence', 'completed').' as r')
            ->get()->sum(fn ($x) => max(0, (int) $x->t - (int) $x->c - (int) $x->p + (int) $x->r));
    }

    // ---- Widgets --------------------------------------------------------------------------------

    public function widget(string $key, int $shop, string $from, string $to, ?array $branches, ?int $seller): array
    {
        $this->reports->seller = $seller;
        $end = CarbonImmutable::parse($to);
        return match ($key) {
            'days' => ['rows' => $this->reports->build('revenue', $shop, $end->subDays(29)->toDateString(), $to, $branches)['chart'] ?? []],
            'types' => ['rows' => array_map(fn ($r) => [$r[0], $r[3]], $this->reports->build('types', $shop, $from, $to, $branches)['rows'])],
            'payments' => ['rows' => array_map(fn ($r) => [$r[0], $r[4]], $this->reports->build('payments', $shop, $from, $to, $branches)['rows'])],
            'cost' => ['rows' => $this->costByDay($shop, $from, $to, $branches)],
            'stock' => $this->lowStock($shop, $branches), 'due' => $this->due($shop, $branches),
        };
    }

    /** Sales before VAT and what those items cost: [label, sales, cost]. Short ranges show the 14 days up to the end date. */
    private function costByDay(int $shop, string $from, string $to, ?array $branches): array
    {
        $end = CarbonImmutable::parse($to);
        $start = CarbonImmutable::parse($from)->min($end->subDays(13));
        $daily = $start->diffInDays($end) <= 31;
        $fmt = $daily ? 'Y-m-d' : 'Y-m';
        $out = [];
        for ($d = $start->startOf($daily ? 'day' : 'month'); $d <= $end; $d = $daily ? $d->addDay() : $d->addMonth()) $out[$d->format($fmt)] = [$d->format($daily ? 'j M' : 'M Y'), 0, 0];
        foreach ($this->reports->lineCosts($shop, $start->toDateString(), $to, $branches) as $l) {
            $k = H::local((string) $l->created_at)->format($fmt);
            if (!isset($out[$k])) continue;
            $out[$k][1] += (int) $l->net; $out[$k][2] += (int) $l->cost;
        }
        return array_filter($out, fn ($r) => $r[1] || $r[2]) ? array_values($out) : [];
    }

    private function lowStock(int $shop, ?array $branches): array
    {
        $q = $this->in(DB::table('ra_stock_thresholds as t')->join('ra_products as p', 'p.id', '=', 't.ra_product_id')->join('ra_branches as b', 'b.id', '=', 't.ra_branch_id'), 't', $shop, $branches)
            ->leftJoin('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 't.ra_product_id')->on('s.ra_branch_id', '=', 't.ra_branch_id'))->where('t.minimum_quantity', '>', 0)->whereRaw('COALESCE(s.quantity,0) <= t.minimum_quantity');
        return ['count' => (clone $q)->count(), 'rows' => $q->orderByRaw('COALESCE(s.quantity,0)')->orderBy('p.name')->limit(8)->selectRaw('p.name, b.name as branch, COALESCE(s.quantity,0) as n, t.minimum_quantity as least')->get()->all()];
    }

    private function due(int $shop, ?array $branches): array
    {
        $today = CarbonImmutable::now(H::TZ)->toDateString();
        $q = $this->in(DB::table('ra_repairs as r')->leftJoin('ra_customers as c', 'c.id', '=', 'r.ra_customer_id'), 'r', $shop, $branches)->whereNotNull('r.due_date')->whereDate('r.due_date', '<=', $today)->whereNotIn('r.status', ['ready', 'completed', 'collected', 'cancelled']);
        return ['count' => (clone $q)->count(), 'today' => $today, 'rows' => $q->orderBy('r.due_date')->orderBy('r.id')->limit(8)->get(['r.id', 'r.slug', 'r.device_brand', 'r.device_model', 'r.due_date', 'c.name'])->all()];
    }

    /** @return array{order: list<string>, closed: list<string>, hidden: list<string>} */
    public static function layout(int $user): array
    {
        $l = json_decode((string) DB::table('ra_dashboard_views')->where('user_id', $user)->value('layout'), true) ?: [];
        $all = array_keys(self::WIDGETS);
        $keep = fn ($k) => array_values(array_unique(array_intersect(array_filter((array) ($l[$k] ?? []), 'is_string'), $all)));
        return ['order' => array_merge($keep('order'), array_values(array_diff($all, $keep('order')))), 'closed' => $keep('closed'), 'hidden' => $keep('hidden')];
    }

    // ---- Targets --------------------------------------------------------------------------------

    /** What applies in a month: metric => amount. Branch 0 is the whole shop. */
    public static function targets(int $shop, int $branch, string $month): array
    {
        $out = [];
        foreach (DB::table('ra_shop_targets')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereDate('month', '<=', $month)->orderBy('month')->get() as $t) $out[$t->metric] = (int) $t->amount;
        return array_filter(array_replace(array_intersect_key(array_fill_keys(array_keys(self::METRICS), 0), $out), $out));
    }

    public function actuals(int $shop, string $from, string $to, ?array $branches): array
    {
        $this->reports->seller = null;
        $f = $this->reports->figures($shop, $from, $to, $branches);
        $gross = $f['sales_gross'] - $f['credits_gross'];
        return ['sales' => $gross + $f['invoices_gross'], 'profit' => $f['gross_profit'], 'average' => $f['sales_count'] ? intdiv($gross, $f['sales_count']) : 0,
            'repairs_in' => $this->between($this->in(DB::table('ra_repairs as r'), 'r', $shop, $branches), 'r.created_at', $from, $to)->count(), 'repairs_done' => $this->finished($shop, $from, $to, $branches)->count(),
            'customers' => $this->between(DB::table('ra_customers')->where('ra_shop_id', $shop), 'created_at', $from, $to)->count()];
    }

    /** Repairs first marked ready or completed in the period. */
    private function finished(int $shop, string $from, string $to, ?array $branches): Collection
    {
        return $this->between(DB::query()->fromSub($this->in(DB::table('ra_repair_events as e')->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id'), 'r', $shop, $branches)->whereIn('e.new_status', ['ready', 'completed'])->where('r.status', '!=', 'cancelled')
            ->groupBy('r.id', 'r.created_at', 'r.due_date')->selectRaw('r.id, r.created_at as booked, r.due_date, MIN(e.created_at) as done'), 'z'), 'z.done', $from, $to)->get();
    }

    /** How far through the month we are, 0 to 1. Past months are 1, later months 0. */
    public static function pace(string $month): float
    {
        $m = CarbonImmutable::parse($month, H::TZ)->startOfMonth();
        $n = CarbonImmutable::now(H::TZ);
        if ($n < $m) return 0.0;
        return $n >= $m->addMonth() ? 1.0 : round($n->day / $m->daysInMonth, 4);
    }

    // ---- Business figures -----------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: int|float|null, 2: string, 3: string, 4: ?bool}> [label, value, type, how, up is good] */
    public function business(int $shop, string $from, string $to, ?array $branches): array
    {
        $this->reports->seller = null;
        $f = $this->reports->figures($shop, $from, $to, $branches);
        $a = $this->actuals($shop, $from, $to, $branches);
        $sales = fn () => $this->between($this->in(DB::table('ra_sales as s'), 's', $shop, $branches)->where('s.status', 'completed'), 's.created_at', $from, $to);
        $units = (int) $sales()->join('ra_sale_lines as l', 'l.ra_sale_id', '=', 's.id')->sum('l.quantity');
        $who = $sales()->whereNotNull('s.ra_customer_id')->distinct()->pluck('s.ra_customer_id');
        [$start] = H::range($from, $to);
        $again = $who->chunk(500)->sum(fn ($ids) => DB::table('ra_sales')->where('ra_shop_id', $shop)->where('status', 'completed')->whereIn('ra_customer_id', $ids)->where('created_at', '<', $start)->distinct()->count('ra_customer_id'));
        $done = $this->finished($shop, $from, $to, $branches);
        $days = $done->avg(fn ($r) => max(0, CarbonImmutable::parse($r->booked)->diffInHours(CarbonImmutable::parse($r->done)) / 24));
        $dated = $done->filter(fn ($r) => $r->due_date);
        $pct = fn ($x, $y) => $y > 0 ? round($x * 100 / $y, 1) : null;
        return ['average' => ['Average sale', $f['sales_count'] ? $a['average'] : null, 'money', 'Including VAT, after credits', true], 'items' => ['Items per sale', $f['sales_count'] ? round($units / $f['sales_count'], 1) : null, 'num', 'Units sold for each sale', true],
            'margin' => ['Gross margin', $pct($f['gross_profit'], $f['income']), 'pct', 'Gross profit as a share of income before VAT', true], 'returned' => ['Credited back', $pct($f['credits_gross'], $f['sales_gross']), 'pct', 'Credits as a share of sales', false],
            'repairs_in' => ['Repairs booked in', $a['repairs_in'], 'int', '', true], 'repairs_done' => ['Repairs finished', $a['repairs_done'], 'int', 'First marked ready or completed', true],
            'days' => ['Days to finish a repair', $days === null ? null : round($days, 1), 'num', 'From booking in to ready, on average', false], 'on_time' => ['Repairs ready on time', $pct($dated->filter(fn ($r) => H::local((string) $r->done)->toDateString() <= substr((string) $r->due_date, 0, 10))->count(), $dated->count()), 'pct', 'Of repairs with a due date', true],
            'customers' => ['New customers', $a['customers'], 'int', 'Whole shop', true], 'again' => ['Customers who came back', $pct($again, $who->count()), 'pct', 'Of customers who bought, those who bought before', true],
            'known' => ['Sales with a customer', $pct($sales()->whereNotNull('s.ra_customer_id')->count(), $f['sales_count']), 'pct', 'The rest were walk-in sales with no name', true]];
    }
}
