<?php

namespace App\Services\Phones;

use App\Services\RaPriceLists;
use App\Services\Reports\RaSaleCosts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Stock list for buyers, reorder list and the activity report. Reads only. Whole numbers are pence; counts are text. */
final class PhoneReports
{
    public const LEVELS = ['make' => 'Make', 'model' => 'Model', 'capacity' => 'Capacity', 'grade' => 'Grade', 'colour' => 'Colour'];
    /** Only when asked for, because they split one kind of phone into several lines. */
    public const MORE_LEVELS = ['tax' => 'VAT type', 'supplier' => 'Supplier'];
    public const TAX = ['margin' => 'Margin', 'standard' => 'Standard'];
    public const FORMS = ['imeis' => 'IMEIs sold', 'sales' => 'Sales', 'models' => 'Sold and bought by model', 'days' => 'Day by day', 'bought' => 'Phones bought', 'returns' => 'Returns', 'types' => 'By sale type', 'customers' => 'Best customers'];

    public const ABOUT = ['imeis' => 'Every phone sold, with its price, cost and profit.', 'sales' => 'One line for each sale.', 'models' => 'How many of each model came in and went out.', 'days' => 'Sales and profit for each day.',
        'bought' => 'Every phone that came in, with its supplier and cost.', 'returns' => 'Phones that customers brought back.', 'types' => 'Sales added up by sale type.', 'customers' => 'Who bought the most.'];

    // ---------------------------------------------------------------- stock list

    /** One row for each kind of phone in stock. $price: '' none, 'own' sale price, or a price list number. */
    public static function kinds(int $shop, array $branches, string $price = '', array $order = []): Collection
    {
        $units = PhoneStock::dress($shop, PhoneStock::query($shop, $branches)->addSelect(['p.trade_price_pence', 'p.category'])->whereIn('u.status', PhoneMoves::owned())->limit(20000)->get());
        $web = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('status', 'reserved')->whereNotNull('serial')->pluck('serial')->flip();
        $list = ctype_digit($price) ? RaPriceLists::find($shop, (int) $price) : null;
        $prices = $list ? RaPriceLists::prices($shop, $list, $units->unique('ra_product_id')->map(fn ($u) => (object) ['id' => (int) $u->ra_product_id, 'price_pence' => $u->price_pence, 'trade_price_pence' => $u->trade_price_pence, 'category' => $u->category])->values()) : [];
        $trade = $price === 'trade' ? PhoneLevels::trade($shop) : [];
        foreach ($units as $u) $u->kind = $trade ? PhoneLevels::kind($u) : ''; // before the names below change
        foreach ($units as $u) $u->tax = self::TAX[$u->tax] ?? 'Not set';
        $by = array_keys(self::LEVELS + array_intersect_key(self::MORE_LEVELS, array_flip($order)));
        return $units->groupBy(fn ($u) => mb_strtolower(implode('|', array_map(fn ($k) => $u->$k, $by))))->map(function ($g) use ($web, $price, $prices, $by, $trade) {
            $u = $g->first();
            $ready = $g->filter(fn ($x) => $x->status === 'in_stock' && !isset($web[$x->serial]));
            $p = $price === '' ? collect() : $g->map(fn ($x) => $price === 'own' ? $x->price : ($price === 'trade' ? $trade[$x->kind] ?? $x->price : ($prices[$x->ra_product_id] ?? null)))->filter(fn ($v) => $v !== null);
            return ['have' => $g->count(), 'ready' => $ready->count(), 'low' => $p->min(), 'high' => $p->max()] + array_map(fn ($k) => (string) $u->$k, array_combine($by, $by));
        })->values();
    }

    /** @param list<string> $order */
    public static function tree(Collection $kinds, array $order): array
    {
        if (!$order) return [];
        $by = array_shift($order);
        return $kinds->groupBy(fn ($k) => $k[$by])->map(fn ($g, $name) => ['by' => $by, 'name' => (string) $name, 'have' => $g->sum('have'), 'ready' => $g->sum('ready'), 'low' => $g->whereNotNull('low')->min('low'), 'high' => $g->whereNotNull('high')->max('high'), 'in' => self::tree($g, $order)])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    // ---------------------------------------------------------------- reorder

    /** How many of each product were sold and came back. @return array{0: Collection, 1: Collection} product => how many */
    public static function turnover(int $shop, array $branches, string $from, string $to): array
    {
        [$a, $b] = [PhoneMoves::day($from), PhoneMoves::day($to, 1)];
        $sold = DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed')->where('s.created_at', '>=', $a)->where('s.created_at', '<', $b)->groupBy('l.ra_product_id')->selectRaw('l.ra_product_id as id, SUM(l.quantity) as n')->pluck('n', 'id');
        $back = DB::table('ra_sale_return_lines as r')->join('ra_sale_returns as t', 't.id', '=', 'r.ra_sale_return_id')->join('ra_sale_lines as l', 'l.id', '=', 'r.ra_sale_line_id')->where('t.ra_shop_id', $shop)->whereIn('t.ra_branch_id', $branches)->whereIn('t.status', ['approved', 'completed'])->where('t.created_at', '>=', $a)->where('t.created_at', '<', $b)
            ->groupBy('l.ra_product_id')->selectRaw('l.ra_product_id as id, SUM(r.quantity) as n')->pluck('n', 'id');
        return [$sold, $back];
    }

    public static function reorder(int $shop, array $branches, string $from, string $to, string $q): Collection
    {
        [$sold, $back] = self::turnover($shop, $branches, $from, $to);
        $phones = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('status', PhoneMoves::owned())->groupBy('ra_product_id')->selectRaw('ra_product_id as id, COUNT(*) as n')->pluck('n', 'id');
        $rows = DB::table('ra_products as p')->where('p.ra_shop_id', $shop)->where('p.is_active', 1)->where('p.sku', 'not like', 'RA-%')
            ->where(fn ($w) => $w->whereIn('p.id', $sold->keys()->all())->orWhereIn('p.id', $phones->keys()->all())->orWhereIn('p.id', DB::table('ra_phone_products')->where('ra_shop_id', $shop)->select('ra_product_id')));
        foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $w) $rows->where('p.name', 'like', '%'.addcslashes($w, '%_\\').'%');
        $rows = $rows->orderBy('p.name')->limit(3000)->get(['p.id', 'p.name', 'p.sku', 'p.serialized', 'p.cost_pence']);
        $count = DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('ra_product_id', $rows->where('serialized', 0)->pluck('id'))->groupBy('ra_product_id')->selectRaw('ra_product_id as id, SUM(quantity) as n')->pluck('n', 'id');
        $last = DB::table('ra_unit_details as i')->join('ra_serial_units as u', 'u.id', '=', 'i.ra_serial_unit_id')->where('i.ra_shop_id', $shop)->whereNotNull('i.purchase_pence')->orderBy('i.received_on')->orderBy('u.id')->limit(20000)->pluck('i.purchase_pence', 'u.ra_product_id');
        return $rows->map(function ($p) use ($sold, $back, $phones, $count, $last) {
            $p->stock = (int) ($p->serialized ? ($phones[$p->id] ?? 0) : ($count[$p->id] ?? 0));
            $p->sold = (int) ($sold[$p->id] ?? 0); $p->returned = (int) ($back[$p->id] ?? 0);
            $p->last = (int) ($last[$p->id] ?? 0) ?: ((int) $p->cost_pence ?: null);
            $p->want = max(0, $p->sold - $p->returned - $p->stock);
            return $p;
        })->sortBy([['want', 'desc'], ['sold', 'desc'], ['name', 'asc']])->values();
    }

    // ---------------------------------------------------------------- activity

    /** @return array{heads: list<string>, rows: Collection, sum: list<int>, note: string} */
    public static function activity(int $shop, array $branches, string $form, string $from, string $to): array
    {
        [$a, $b] = [PhoneMoves::day($from), PhoneMoves::day($to, 1)];
        $on = fn ($t) => CarbonImmutable::parse((string) $t, 'UTC')->setTimezone('Europe/London');
        $day = fn ($t) => $on($t)->format('d M Y');
        $lines = fn () => self::lines($shop, $branches, $a, $b);
        $bought = fn () => PhoneStock::query($shop, $branches)->whereNotNull('i.ra_phone_batch_id')->where('i.received_on', '>=', $from)->where('i.received_on', '<=', $to);
        return match ($form) {
            // VAT stays last: the check on copied old records reads these columns by their place.
            'imeis' => self::out(['Date', 'Sale', 'Customer', 'Type', 'IMEI', 'Item', 'Price', 'Cost', 'Profit', 'VAT'], $lines()->whereNotNull('serial')->map(fn ($l) => [$day($l->at), '#'.$l->sale, (string) $l->customer, (string) $l->type, $l->serial, $l->name, $l->gross, $l->cost, $l->profit, $l->vat]), [6, 7, 8, 9], 'Profit is after VAT and before returns.'),
            'sales' => self::out(['Date', 'Sale', 'Customer', 'Type', 'Items', 'Total', 'VAT', 'Cost', 'Profit'], $lines()->groupBy('sale')->map(fn ($g) => [$day($g[0]->at), '#'.$g[0]->sale, (string) $g[0]->customer, (string) $g[0]->type, (string) $g->sum('qty'), $g->sum('gross'), $g->sum('vat'), $g->sum('cost'), $g->sum('profit')])->values(), [4, 5, 6, 7, 8], 'Profit is after VAT and before returns.'),
            'types' => self::out(['Sale type', 'Sales', 'Items', 'Total', 'Cost', 'Profit'], $lines()->groupBy(fn ($l) => $l->type ?: 'Till sale')->map(fn ($g, $t) => [(string) $t, (string) $g->pluck('sale')->unique()->count(), (string) $g->sum('qty'), $g->sum('gross'), $g->sum('cost'), $g->sum('profit')])->sortByDesc(fn ($r) => $r[3])->values(), [1, 2, 3, 4, 5], 'Till sale means a sale made at the normal till. Profit is after VAT and before returns.'),
            'customers' => self::out(['Customer', 'Sales', 'Items kept', 'Total after returns', 'Cost', 'Profit', 'Last sale'], self::facts($shop, $branches, $from, $to)->whereNotNull('customer_id')->groupBy('customer_id')
                ->map(fn ($g) => [(string) $g[0]->customer, (string) $g->where('qty', '>', 0)->pluck('sale')->unique()->count(), (string) $g->sum('qty'), $g->sum('gross'), $g->sum('cost'), $g->sum('profit'), $g->max('on')->format('d M Y')])->sortByDesc(fn ($r) => $r[5])->values(), [1, 2, 3, 4, 5], 'Profit is after VAT, discounts and returns. Sales with no customer name are left out.'),
            'models' => (function () use ($shop, $lines, $bought) {
                $t = [];
                foreach ($lines() as $l) { $r = &$t[$l->name]; $r ??= [$l->name, 0, 0, 0, 0]; $r[1] += $l->qty; $r[2] += $l->gross; unset($r); }
                foreach (PhoneStock::dress($shop, $bought()->get()) as $u) { $r = &$t[$u->name]; $r ??= [$u->name, 0, 0, 0, 0]; $r[3]++; $r[4] += (int) $u->purchase; unset($r); }
                return self::out(['Item', 'Sold', 'Sales total', 'Bought', 'Bought for'], collect(array_values($t))->sortBy(fn ($r) => $r[0], SORT_NATURAL | SORT_FLAG_CASE)->map(fn ($r) => [$r[0], (string) $r[1], $r[2], (string) $r[3], $r[4]])->values(), [1, 2, 3, 4], 'Bought counts phones added on Stock in.');
            })(),
            'bought' => self::out(['Date', 'Delivery', 'Supplier', 'IMEI', 'Item', 'Place now', 'Purchase', 'Extra costs', 'Total cost'], PhoneStock::dress($shop, $bought()->orderBy('i.received_on')->orderBy('u.id')->get())->map(fn ($u) => [CarbonImmutable::parse($u->since)->format('d M Y'), (string) $u->batch, (string) $u->supplier, $u->serial, $u->name, $u->place, $u->purchase, $u->extra ?: null, $u->cost]), [6, 7, 8], ''),
            'returns' => self::out(['Date', 'Return', 'From or to', 'IMEI', 'Item', 'Went to', 'Amount'], self::returned($shop, $branches, $from, $to)->map(fn ($r) => [CarbonImmutable::parse($r->returned_on)->format('d M Y'), (string) $r->id, $r->kind === 'supplier' ? 'To '.$r->supplier : ($r->customer ?? 'Walk-in'), $r->serial, $r->name, $r->kind === 'supplier' ? 'Supplier' : PhoneMoves::name($r->place), (int) $r->pence]), [6], 'Returns made on the Returns page one sale at a time are not listed here.'),
            'days' => (function () use ($shop, $branches, $from, $to, $a, $b, $lines, $bought, $on) {
                $t = [];
                for ($d = CarbonImmutable::parse($from); $d->format('Y-m-d') <= $to; $d = $d->addDay()) $t[$d->format('Y-m-d')] = [$d->format('D d M Y'), 0, 0, 0, 0, 0, 0, 0];
                $key = fn ($x) => $on($x)->format('Y-m-d');
                foreach ($lines() as $l) { $k = $key($l->at); $t[$k][1] += $l->qty; $t[$k][2] += $l->gross; $t[$k][7] += $l->profit; }
                foreach (self::backLines($shop, $branches, $a, $b) as $r) { $k = $key($r->at); $t[$k][3] += (int) $r->gross; $t[$k][7] -= (int) $r->gross - (int) $r->vat - ($r->restock || $r->owned ? (int) $r->cost * (int) $r->qty : 0); }
                foreach (PhoneStock::dress($shop, $bought()->get()) as $u) { $t[$u->since][4]++; $t[$u->since][5] += (int) $u->purchase; }
                $in = function (string $table, string $at, string $pence, int $sign) use (&$t, $shop, $branches, $a, $b, $key) { DB::table("$table as y")->join('ra_sales as s', 's.id', '=', 'y.ra_sale_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed')->whereNotIn('y.method', ['gift_card', 'loyalty_points', 'store_credit', 'on_account'])->when($table === 'ra_sale_refunds', fn ($q) => $q->where('y.status', 'completed'))
                    ->where("y.$at", '>=', $a)->where("y.$at", '<', $b)->get(["y.$at as at", "y.$pence as p"])->each(function ($r) use (&$t, $key, $sign) { $t[$key($r->at)][6] += $sign * (int) $r->p; }); };
                $in('ra_payments', 'created_at', 'amount_pence', 1); $in('ra_sale_refunds', 'completed_at', 'amount_pence', -1);
                return self::out(['Day', 'Items sold', 'Sales total', 'Returned', 'Phones bought', 'Bought for', 'Money in, less refunds', 'Profit'], collect(array_values($t))->map(fn ($r) => [$r[0], (string) $r[1], $r[2], $r[3], (string) $r[4], $r[5], $r[6], $r[7]]), [1, 2, 3, 4, 5, 6, 7], 'Profit is after VAT and returns. Rent, wages and other expenses are on Profit and loss.');
            })(),
        };
    }

    private static function out(array $heads, Collection $rows, array $sum, string $note): array
    {
        return ['heads' => $heads, 'rows' => $rows->values(), 'sum' => $sum, 'note' => $note];
    }

    /** How many sale lines one report reads. A report that reaches it would be short, so OldActivity shows nothing then. */
    public const MOST = 50000;

    /** Every line of the completed sales between two moments, with its cost and profit. $a and $b are PhoneMoves::day() times. */
    public static function lines(int $shop, array $branches, string $a, string $b): Collection
    {
        RaSaleCosts::stamp($shop);
        return DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->leftJoin('ra_sale_extras as e', 'e.ra_sale_id', '=', 's.id')->leftJoin('ra_serial_units as u', 'u.id', '=', 'l.ra_serial_unit_id')->leftJoin('ra_sale_line_costs as k', 'k.ra_sale_line_id', '=', 'l.id')
            ->leftJoin('users as w', 'w.id', '=', 's.user_id')
            ->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed')->where('s.created_at', '>=', $a)->where('s.created_at', '<', $b)->orderBy('s.id')->orderBy('l.id')->limit(self::MOST)
            ->get(['s.id as sale', 's.created_at as at', 'c.name as customer', 'e.sale_type as type', 'u.serial', 'l.product_name as name', 'l.quantity as qty', 'l.line_pence', 'l.vat_pence', 'k.unit_cost_pence', 'l.sku', 'l.ra_serial_unit_id as unit', 'w.name as staff'])
            ->map(function ($l) { $l->qty = (int) $l->qty; $l->gross = (int) $l->line_pence; $l->vat = (int) $l->vat_pence; $l->cost = (int) $l->unit_cost_pence * $l->qty; $l->profit = $l->gross - $l->vat - $l->cost; return $l; });
    }

    /** Sale lines, and returned lines as minus ones, each with everything a question can be about. */
    public static function facts(int $shop, array $branches, string $from, string $to): Collection
    {
        [$a, $b] = [PhoneMoves::day($from), PhoneMoves::day($to, 1)];
        RaSaleCosts::stamp($shop);
        $q = fn () => DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->leftJoin('ra_sale_extras as e', 'e.ra_sale_id', '=', 's.id')->leftJoin('ra_sale_line_costs as k', 'k.ra_sale_line_id', '=', 'l.id')
            ->leftJoin('users as w', 'w.id', '=', 's.user_id')->leftJoin('ra_phone_products as p', 'p.ra_product_id', '=', 'l.ra_product_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed')->limit(100000);
        $cols = ['s.id as sale', 's.ra_customer_id as customer_id', 'c.name as customer', 'e.sale_type as type', 'w.name as staff', 'l.product_name', 'p.make', 'p.model', 'p.capacity', 'p.grade', 'p.colour', 'k.unit_cost_pence'];
        $in = $q()->where('s.created_at', '>=', $a)->where('s.created_at', '<', $b)->get([...$cols, 's.created_at as at', 'l.quantity as qty', 'l.line_pence as gross', 'l.vat_pence as vat'])->each(function ($f) { $f->back = true; });
        $out = $q()->join('ra_sale_return_lines as r', 'r.ra_sale_line_id', '=', 'l.id')->join('ra_sale_returns as t', 't.id', '=', 'r.ra_sale_return_id')->leftJoin('ra_phone_return_units as x', fn ($j) => $j->on('x.ra_sale_return_id', '=', 't.id')->on('x.ra_serial_unit_id', '=', 'l.ra_serial_unit_id'))
            ->whereIn('t.status', ['approved', 'completed'])->where('t.approved_at', '>=', $a)->where('t.approved_at', '<', $b)->get([...$cols, 't.approved_at as at', DB::raw('-r.quantity as qty'), DB::raw('-r.amount_pence as gross'), DB::raw('-r.vat_pence as vat'), 'r.restock', 'x.id as kept'])
            ->each(function ($f) { $f->back = $f->restock || $f->kept; });
        return $in->concat($out)->map(function ($f) {
            foreach (['qty', 'gross', 'vat'] as $k) $f->$k = (int) $f->$k;
            $f->on = CarbonImmutable::parse($f->at, 'UTC')->setTimezone('Europe/London');
            $f->model = $f->model !== null ? trim($f->make.' '.$f->model) : $f->product_name;
            $f->cost = $f->back ? (int) $f->unit_cost_pence * $f->qty : 0; // a phone that came back broken still cost its money
            $f->profit = $f->gross - $f->vat - $f->cost;
            return $f;
        });
    }

    /** Every line that customers brought back between two moments, by the time the return was approved. */
    public static function backLines(int $shop, array $branches, string $a, string $b): Collection
    {
        return DB::table('ra_sale_return_lines as r')->join('ra_sale_returns as t', 't.id', '=', 'r.ra_sale_return_id')->leftJoin('ra_sale_line_costs as k', 'k.ra_sale_line_id', '=', 'r.ra_sale_line_id')->leftJoin('ra_sale_lines as sl', 'sl.id', '=', 'r.ra_sale_line_id')->leftJoin('ra_phone_return_units as x', fn ($j) => $j->on('x.ra_sale_return_id', '=', 't.id')->whereRaw('x.ra_serial_unit_id = (SELECT l.ra_serial_unit_id FROM ra_sale_lines l WHERE l.id = r.ra_sale_line_id)'))
            ->where('t.ra_shop_id', $shop)->whereIn('t.ra_branch_id', $branches)->whereIn('t.status', ['approved', 'completed'])->where('t.approved_at', '>=', $a)->where('t.approved_at', '<', $b)
            ->get(['t.approved_at as at', 'r.quantity as qty', 'r.amount_pence as gross', 'r.vat_pence as vat', 'r.restock', 'k.unit_cost_pence as cost', 'x.id as owned', 'sl.sku', 'sl.ra_sale_id as sale']);
    }

    private static function returned(int $shop, array $branches, string $from, string $to): Collection
    {
        return DB::table('ra_phone_return_units as x')->join('ra_phone_returns as r', 'r.id', '=', 'x.ra_phone_return_id')->join('ra_serial_units as u', 'u.id', '=', 'x.ra_serial_unit_id')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('ra_sales as s', 's.id', '=', 'x.ra_sale_id')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->leftJoin('ra_po_suppliers as w', 'w.id', '=', 'r.ra_po_supplier_id')
            ->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $branches)->where('r.returned_on', '>=', $from)->where('r.returned_on', '<=', $to)->orderBy('x.id')->get(['r.id', 'r.kind', 'r.returned_on', 'x.pence', 'x.place', 'u.serial', 'p.name', 'c.name as customer', 'w.name as supplier']);
    }
}
