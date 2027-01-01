<?php

namespace App\Http\Controllers;

use App\Services\Phones\{PhoneLevels, PhoneList, PhoneMoves, PhoneNames, PhoneRules, PhoneStock, PhoneTrade as T};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The phone trader's own first page, one price for every phone of a kind, and the names used on phones. */
class RaPhoneDeskController extends RaPhoneTradeController
{
    public function home(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $ids = $branches->pluck('id')->all();
        $today = CarbonImmutable::now('Europe/London')->startOfDay();
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $from = !empty($d['from']) ? CarbonImmutable::parse($d['from'], 'Europe/London') : $today->subDays(13);
        $to = !empty($d['to']) ? CarbonImmutable::parse($d['to'], 'Europe/London') : $today->max($from);
        if ($from->diffInDays($to) > 366) T::no('Choose a year or less.', 'from');
        $in = fn ($q, string $c) => $q->where($c, '>=', $from->utc()->format('Y-m-d H:i:s'))->where($c, '<', $to->addDay()->utc()->format('Y-m-d H:i:s'));
        $day = fn ($q, string $c) => $q->where($c, '>=', $today->utc()->format('Y-m-d H:i:s'))->where($c, '<', $today->addDay()->utc()->format('Y-m-d H:i:s'));

        // Long ranges are shown by month, so the bars stay wide enough to read.
        $months = $from->diffInDays($to) > 62;
        $over = [];
        for ($x = $months ? $from->startOfMonth() : $from; $x <= $to; $x = $months ? $x->addMonth() : $x->addDay()) $over[$x->format($months ? 'Y-m' : 'Y-m-d')] = [$x->format($months ? 'M Y' : 'D d M'), 0, 0];
        $sales = fn () => DB::table('ra_sales as s')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $ids)->where('s.status', 'completed');
        foreach ($in($sales(), 's.created_at')->orderBy('s.id')->select('s.id', 's.created_at', 's.total_pence')->lazyById(5000, 's.id', 'id') as $s) {
            $k = CarbonImmutable::parse($s->created_at, 'UTC')->setTimezone('Europe/London')->format($months ? 'Y-m' : 'Y-m-d');
            if (isset($over[$k])) { $over[$k][1] += (int) $s->total_pence; $over[$k][2]++; }
        }
        $refunds = \App\Services\Phones\OldDashboard::on($r->user()) && PhoneRules::may($r->user(), 'reports')
            && PhoneRules::may($r->user(), 'repairs') && \App\Services\Phones\PhoneRepairs::on();
        if ($refunds) {
            foreach ($over as $period => $values) $over[$period][3] = 0;
            $query = \App\Services\Phones\MatchedRecords::repairRefunds($shop, $ids);
            foreach ($in($query, 'f.completed_at')->lazyById(1000, 'f.id', 'id') as $refund) {
                $period = CarbonImmutable::parse($refund->completed_at, 'UTC')->setTimezone('Europe/London')->format($months ? 'Y-m' : 'Y-m-d');
                if (isset($over[$period])) $over[$period][3] += (int) $refund->amount_pence;
            }
        }
        $chart = $r->query('chart');
        if (in_array($chart, ['sales', 'items'], true)) {
            abort_unless(\App\Services\Phones\OldDashboard::on($r->user()), 404);
            abort_unless(PhoneRules::may($r->user(), 'reports'), 403);
            if ($chart === 'sales') return \App\Services\Phones\PhoneSheet::download('dashboard-sales', ['Period', 'Before returns (GBP)', 'Sales', ...($refunds ? ['Repair-only refunds (GBP)'] : [])],
                collect($over)->map(fn ($x, $period) => [$period, $x[1], (string) $x[2], ...($refunds ? [$x[3]] : [])]), 'csv');
        }
        $top = $in($sales()->join('ra_sale_lines as l', 'l.ra_sale_id', '=', 's.id'), 's.created_at')->whereNotNull('l.ra_product_id')->groupBy('l.product_name')->orderByRaw('SUM(l.quantity) DESC')->orderBy('l.product_name')->limit(10)->get(['l.product_name as name', DB::raw('SUM(l.quantity) as n')]);
        if ($chart === 'items') return \App\Services\Phones\PhoneSheet::download('dashboard-items', ['Product', 'Quantity'],
            $top->map(fn ($x) => [$x->name, (string) $x->n]), 'csv');

        $repairs = fn () => DB::table('ra_repairs as r')->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $ids);
        $did = fn (array $to) => (int) $day($repairs()->join('ra_repair_events as e', 'e.ra_repair_id', '=', 'r.id'), 'e.created_at')->whereIn('e.new_status', $to)->whereRaw('COALESCE(e.old_status, ?) <> e.new_status', [''])->distinct()->count('r.id');
        $paid = (int) $day($sales()->join('ra_repair_sale_links as k', 'k.ra_sale_id', '=', 's.id')->join('ra_payments as p', 'p.ra_sale_id', '=', 's.id'), 'p.created_at')->sum('p.amount_pence');
        $back = (int) $day($sales()->join('ra_repair_sale_links as k', 'k.ra_sale_id', '=', 's.id')->join('ra_sale_refunds as f', 'f.ra_sale_id', '=', 's.id'), 'f.completed_at')->where('f.status', 'completed')->sum('f.amount_pence');

        $place = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->whereIn('status', PhoneMoves::owned())->groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status');
        $serials = DB::table('ra_stocks as k')->join('ra_products as p', 'p.id', '=', 'k.ra_product_id')->where('k.ra_shop_id', $shop)->whereIn('k.ra_branch_id', $ids);
        $other = (int) (clone $serials)->sum('k.quantity') - (int) ($place['in_stock'] ?? 0);
        return view('ra.phones.home', ['low' => PhoneRules::shop($shop)['low_alert'] === 'yes' ? PhoneLevels::low($shop, $ids) : 0, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'over' => array_values($over), 'months' => $months, 'top' => $top, 'branches' => $branches, 'place' => $place, 'other' => max(0, $other),
            'returned' => (int) $in(DB::table('ra_phone_returns')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->where('kind', 'customer'), 'created_at')->sum('unit_count'),
            'repairs' => [['Booked in', (int) $day($repairs(), 'r.created_at')->count(), []], ['Repaired', $did(['ready', 'completed']), []], ['Handed over', $did(['collected']), []],
                ['In progress', (int) $repairs()->whereIn('r.status', ['pending', 'diagnosing', 'waiting_approval', 'waiting_parts', 'in_progress'])->count(), []], ['Ready to collect', (int) $repairs()->whereIn('r.status', ['ready', 'completed'])->count(), ['status' => 'ready']], ['Payments taken', T::money($paid), []], ['Refunds paid', T::money($back), []]]]);
    }

    // ---------------------------------------------------------------- one price for a kind of phone

    /** Phones in stock put together by type, make, model, size and grade. */
    public function kinds(int $shop, array $ids)
    {
        return PhoneStock::dress($shop, PhoneStock::query($shop, $ids)->whereIn('u.status', PhoneMoves::owned())->orderBy('u.id')->get())
            ->groupBy(fn ($u) => PhoneLevels::kind($u));
    }

    public function rates(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $ids = $branches->pluck('id')->all();
        $trade = PhoneLevels::trade($shop);
        $rows = $this->kinds($shop, $ids)->map(function ($g, $key) use ($trade) {
            $u = $g[0]; $p = $g->pluck('price')->unique()->sort()->values(); $c = $g->pluck('cost')->filter(fn ($v) => $v !== null);
            return ['price' => $p->count() === 1 ? $p[0] : null, 'trade' => $trade[$key] ?? null, 'type' => $u->type, 'make' => $u->make, 'model' => $u->model, 'capacity' => $u->capacity, 'grade' => $u->grade, 'total' => $g->count(), 'cost' => $c->count() ? intdiv((int) $c->sum(), $c->count()) : null,
                '_small' => ['price' => $p->count() === 1 ? '' : T::money($p[0]).' to '.T::money($p->last())], '_key' => $key];
        })->sortBy(fn ($x) => mb_strtolower($x['make'].' '.$x['model'].' '.$x['capacity'].' '.$x['grade']), SORT_NATURAL)->values();
        $list = PhoneList::show($r, 'phone-prices', ['price' => ['Price', 'money']] + (PhoneNames::on() ? ['trade' => ['Trade price', 'money']] : []) + ['type' => ['Type'], 'make' => ['Make'], 'model' => ['Model'], 'capacity' => ['Size'], 'grade' => ['Grade'], 'cost' => ['Average cost', 'money'], 'total' => ['In stock', 'num']], $rows, ['sum' => ['total'], 'empty' => 'No phones in stock.']);
        return is_array($list) ? view('ra.phones.rates', $list) : $list;
    }

    public function ratesSave(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['key' => 'required|string|size:20', 'price' => 'required|string|max:16', 'count' => 'required|integer']);
        $p = T::pence($d['price'], 'the price', 'price');
        $n = DB::transaction(function () use ($r, $shop, $branches, $d, $p) {
            $g = $this->kinds($shop, $branches->pluck('id')->all())[$d['key']] ?? T::no('These phones are not in stock any more. Reload the page.', 'price');
            // The person agreed to a number of phones, so a list that has changed is shown to them again first.
            if ($g->count() !== (int) $d['count']) T::no('There are '.$g->count().' of these now. Reload the page and set the price again.', 'price');
            DB::table('ra_serial_units')->whereIn('id', $g->pluck('id'))->orderBy('id')->lockForUpdate()->get('id');
            foreach ($g as $u) PhoneStock::set($shop, (int) $u->id, (int) $r->user()->id, 'sale', $p);
            T::audit($shop, (int) $r->user()->id, 'phones.price_set', ['kind' => $g[0]->group, 'pence' => $p, 'phones' => $g->count()]);
            \App\Services\Phones\GridPhones::lead($shop, (int) $r->user()->id, $g->pluck('ra_product_id')->unique()->map(fn ($v) => (int) $v)->values()->all(), true);
            return $g->count();
        }, 3);
        return response()->json(['price' => number_format($p / 100, 2, '.', ''), 'message' => T::money($p).' on '.$n.($n === 1 ? ' phone.' : ' phones.')]);
    }

    // ---------------------------------------------------------------- makes, models and grades

    public function names(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $of = $r->validate(['of' => 'nullable|in:make,model,grade'.(PhoneNames::on() ? ',place' : '')])['of'] ?? 'make';
        $matched = \App\Services\Phones\OldWords::for($r->user());
        $key = fn ($x) => mb_strtolower((string) $x->$of).($matched && $of === 'model' ? '|'.mb_strtolower((string) $x->make) : '');
        $stock = PhoneStock::dress($shop, PhoneStock::query($shop, $branches->pluck('id')->all())->whereIn('u.status', PhoneMoves::owned())->get())->countBy($key);
        $own = PhoneNames::list($shop, $of)->keyBy(fn ($x) => mb_strtolower($x->name).($of === 'model' ? '|'.mb_strtolower($x->make) : ''));
        $mine = PhoneRules::may($r->user(), 'prices') && PhoneNames::on();
        $do = fn (string $name, string $make, bool $off) => $mine ? [[$off ? 'Offer it again' : 'Stop offering it', route('ra.phones.names.save'), $off ? 'open' : 'shut', ['post' => ['of' => $of, 'name' => $name, 'make' => $make, 'do' => $off ? 'on' : 'off']]], ['Rename '.$name, null, 'pen', ['data-rename' => $name, 'data-make' => $make]]] : [];
        // For a shop matched to its old POS: that one's names and order for a row's buttons.
        if (\App\Services\Phones\OldStockPages::on($r->user())) { $ours = $do; $do = fn (string $name, string $make, bool $off) => \App\Services\Phones\OldStockPages::nameRow($r->user(), $of, $name, $ours($name, $make, $off)); }
        if ($of === 'place') return $this->placeNames($r, $shop, $branches->pluck('id')->all(), $own, $do);
        $extra = $matched ? ['id' => ['ID']] + ($of === 'make' ? ['models' => ['Models', 'num']] : []) : [];
        $linked = collect();
        if ($matched && $of === 'model' && \App\Services\RaSearchIndex::may('ra.products', $r->user(), \App\Support\RaShopFeatures::states($shop))) {
            $extra += ['linked' => ['Linked non-IMEI products']];
            $linked = \App\Services\Phones\MatchedRecords::linkedProducts($shop, $key);
        }
        $variants = collect();
        if ($matched && $of === 'model') {
            $extra += ['colour' => ['Colour'], 'capacity' => ['Capacity'], 'type' => ['Type']];
            $variants = DB::table('ra_phone_products')->where('ra_shop_id', $shop)
                ->get(['make', 'model', 'colour', 'capacity', 'type'])->groupBy($key)
                ->map(fn ($group) => collect(['colour', 'capacity', 'type'])->mapWithKeys(fn ($field) =>
                    [$field => $group->pluck($field)->filter()->unique()->sort()->implode(', ')])->all());
        }
        $cols = $of === 'model' ? ['k.make', 'k.model'] : ["k.$of"];
        $rows = DB::table('ra_phone_products as k')->leftJoin('ra_serial_units as u', function ($join) use ($matched, $branches, $shop) {
            $join->on('u.ra_product_id', '=', 'k.ra_product_id');
            if ($matched) $join->where('u.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $branches->pluck('id')->all());
        })->where('k.ra_shop_id', $shop)->whereNotNull("k.$of")->where("k.$of", '<>', '')->groupBy($cols)->orderBy($cols[0])->when($of === 'model', fn ($q) => $q->orderBy('k.model'))
            ->get([...$cols, DB::raw('COUNT(DISTINCT k.model) as models'), DB::raw('COUNT(DISTINCT k.ra_product_id) as kinds'), DB::raw('COUNT(u.id) as ever'), DB::raw('MIN(k.created_at) as first')]);
        $word = PhoneNames::OF[$of];
        // The shop's own names that no phone has had yet.
        $have = $rows->map(fn ($x) => mb_strtolower($x->$of).($of === 'model' ? '|'.mb_strtolower((string) $x->make) : ''))->flip();
        foreach ($own as $k => $x) if (!isset($have[$k])) $rows->push((object) [$of => $x->name, 'make' => $of === 'model' ? $x->make : ($of === 'make' ? $x->name : ''), 'ever' => 0, 'first' => $x->created_at]);
        $off = fn ($x) => (bool) ($own[mb_strtolower($x->$of).($of === 'model' ? '|'.mb_strtolower((string) $x->make) : '')]->off ?? false);
        $list = PhoneList::show($r, $of.'s', $extra + ['name' => [$word]] + ($of === 'model' ? ['make' => ['Make']] : []) + ['first' => ['Added', 'day'], 'now' => ['In stock', 'num'], 'ever' => [$matched && $of !== 'make' ? 'IMEI items in scope' : 'Ever had', 'num'], 'active' => ['Active']] + (PhoneNames::on() ? ['offer' => ['Offered on forms']] : []),
            $rows->map(fn ($x) => ($variants[$key($x)] ?? []) + ['linked' => $linked[$key($x)] ?? 'Unavailable', 'id' => (string) ($own[mb_strtolower($x->$of).($of === 'model' ? '|'.mb_strtolower((string) $x->make) : '')]->id ?? ''), 'models' => $x->models ?? 0, 'name' => $x->$of, 'make' => $x->make ?? '', 'first' => $x->first, 'now' => $n = $stock[$key($x)] ?? 0, 'ever' => (int) $x->ever, 'active' => $n ? 'Yes' : 'No', 'offer' => $off($x) ? 'No' : 'Yes', '_do' => $do($x->$of, (string) ($x->make ?? ''), $off($x)), '_to' => ['name' => route('ra.phones.items', ['f' => [$of => $x->$of]])]]),
            ['keep' => ['of' => $of], 'sum' => $of === 'model' ? [] : ['now', 'ever'], 'empty' => 'None yet. They come from the phones you add.']);
        return is_array($list) ? view('ra.phones.names', $list + ['of' => $of, 'word' => $word, 'mine' => $mine]) : $list;
    }

    /** The usual places, and the shop's own ones, with how many phones are in each. */
    private function placeNames(Request $r, int $shop, array $ids, $own, \Closure $do)
    {
        $n = DB::table('ra_serial_units as u')->leftJoin('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->where('u.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $ids)->whereIn('u.status', PhoneMoves::owned())->groupBy('u.status', 'i.spot')->selectRaw('u.status, i.spot, COUNT(*) as n')->get();
        $at = fn (string $status, ?string $spot) => (int) $n->where('status', $status)->filter(fn ($x) => (in_array($status, PhoneMoves::SPOTS, true) ? (string) $x->spot : '') === (string) $spot)->sum('n');
        $rows = collect(PhoneMoves::PLACES)->map(fn ($w, $k) => ['id' => '', 'category' => 'Built-in', 'name' => $w, 'sells' => $k === 'in_stock' ? 'Yes' : 'No', 'now' => $at($k, null), 'offer' => 'Yes', '_to' => ['name' => route('ra.phones', ['place' => $k])]])->values()
            ->merge($own->values()->map(fn ($x) => ['id' => (string) $x->id, 'category' => 'Shop', 'name' => $x->name, 'sells' => $x->sells ? 'Yes' : 'No', 'now' => $at($x->sells ? 'in_stock' : 'held', $x->name), 'offer' => $x->off ? 'No' : 'Yes', '_to' => ['name' => route('ra.phones', ['f' => ['place' => $x->name]])], '_do' => $do($x->name, '', (bool) $x->off)]));
        $list = PhoneList::show($r, 'places', (\App\Services\Phones\OldWords::for($r->user()) ? ['id' => ['ID'], 'category' => ['Category']] : []) + ['name' => ['Place'], 'sells' => ['Phones here can be sold'], 'now' => ['Phones', 'num'], 'offer' => ['Offered on forms']], $rows, ['keep' => ['of' => 'place'], 'sum' => ['now']]);
        return is_array($list) ? view('ra.phones.names', $list + ['of' => 'place', 'word' => 'Place', 'mine' => PhoneRules::may($r->user(), 'prices')]) : $list;
    }

    // ---------------------------------------------------------------- end of day

    /** Cash, card, bank and other for one branch on one day: sales, account payments, refunds, paid out. */
    private function taken(int $shop, int $branch, string $day): array
    {
        $a = CarbonImmutable::parse($day, 'Europe/London')->startOfDay();
        $in = fn ($q, string $c) => $q->where($c, '>=', $a->utc()->format('Y-m-d H:i:s'))->where($c, '<', $a->addDay()->utc()->format('Y-m-d H:i:s'));
        $rows = array_fill_keys(['Cash', 'Card', 'Bank transfer', 'Other'], [0, 0, 0, 0]);
        $way = fn (string $m) => ['cash' => 'Cash', 'card' => 'Card', 'card_recorded' => 'Card', 'bank' => 'Bank transfer', 'bank_transfer_recorded' => 'Bank transfer'][$m] ?? 'Other';
        $sales = fn () => DB::table('ra_sales as s')->where('s.ra_shop_id', $shop)->where('s.ra_branch_id', $branch)->where('s.status', 'completed');
        // Money already counted when the customer paid it on account is not counted again when it is used on a sale.
        foreach ($in($sales()->join('ra_payments as p', 'p.ra_sale_id', '=', 's.id'), 'p.created_at')->whereNotIn('p.method', ['on_account', 'store_credit', 'loyalty_points', 'gift_card'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_retail_payment_event_lines as v')->whereColumn('v.ra_payment_id', 'p.id')->where('v.reference', 'like', 'Account payment #%'))->groupBy('p.method')->selectRaw('p.method, SUM(p.amount_pence) as n')->pluck('n', 'method') as $m => $n) $rows[$way($m)][0] += (int) $n;
        foreach ($in($sales()->join('ra_sale_refunds as f', 'f.ra_sale_id', '=', 's.id')->where('f.status', 'completed'), 'f.completed_at')->groupBy('f.method')->selectRaw('f.method, SUM(f.amount_pence) as n')->pluck('n', 'method') as $m => $n) $rows[$way($m)][2] += (int) $n;
        if (\App\Services\Phones\Accounts::on($shop)) foreach (DB::table('ra_account_money')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereNull('removed_at')->where('paid_on', $day)->groupBy('direction', 'method')->selectRaw('direction, method, SUM(pence) as n')->get() as $m) $rows[$way($m->method)][$m->direction === 'in' ? 1 : 3] += (int) $m->n;
        return $rows;
    }

    /** What one branch took on one day, the drawer count, and who worked. */
    public function day(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        abort_if($branches->isEmpty(), 403, 'Add a branch first.');
        $today = CarbonImmutable::now('Europe/London')->format('Y-m-d');
        $d = $r->validate(['day' => 'nullable|date_format:Y-m-d|after:2010-01-01|before_or_equal:'.$today, 'branch' => 'nullable|integer']);
        $day = $d['day'] ?? $today;
        $branch = $branches->firstWhere('id', (int) ($d['branch'] ?? 0) ?: (int) $branches->first()->id) ?? abort(404);
        $a = CarbonImmutable::parse($day, 'Europe/London')->startOfDay();
        $in = fn ($q, string $c) => $q->where($c, '>=', $a->utc()->format('Y-m-d H:i:s'))->where($c, '<', $a->addDay()->utc()->format('Y-m-d H:i:s'));

        $rows = $this->taken($shop, (int) $branch->id, $day);
        if (!array_filter($rows['Other'])) unset($rows['Other']);
        $sold = $in(DB::table('ra_sales as s')->where('s.ra_shop_id', $shop)->where('s.ra_branch_id', $branch->id)->where('s.status', 'completed'), 's.created_at')->selectRaw('COUNT(*) as n, COALESCE(SUM(s.total_pence), 0) as p')->first();

        $till = $r->user()->ra_role === 'owner' || $r->user()->ra_role === 'manager' ? DB::table('ra_cash_sessions')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id) : null;
        $open = $till && $day === $today ? (clone $till)->where('status', 'open')->orderByDesc('id')->first() : null;
        $closed = $till ? $in((clone $till)->where('status', 'closed'), 'closed_at')->orderBy('id')->get() : collect();

        $H = \App\Services\RaStaffHours::class;
        $shifts = $H::enabled($shop) ? app($H)->shifts($shop, $day, $day, null, [(int) $branch->id]) : null;
        $more = \App\Services\Phones\Accounts::more();
        // The times of each break, for shifts whose breaks were clocked or typed with times.
        $breaks = $more && $shifts?->isNotEmpty() ? DB::table('ra_staff_shift_breaks')->where('ra_shop_id', $shop)->whereIn('ra_staff_shift_id', $shifts->pluck('id'))->orderBy('started_at')->get()->groupBy('ra_staff_shift_id') : collect();
        $counts = $more ? DB::table('ra_day_counts as c')->leftJoin('users as u', 'u.id', '=', 'c.created_by')->where('c.ra_shop_id', $shop)->where('c.ra_branch_id', $branch->id)->where('c.day', $day)->orderBy('c.id')->get(['c.*', 'u.name as person']) : collect();
        $name = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $words = [trim($name.', '.$branch->name), $a->format('l j F Y'), ''];
        foreach ($rows as $n => $x) $words[] = $n.': '.T::money($x[0] + $x[1] - $x[2] - $x[3]);
        $words[] = 'Total: '.T::money(array_sum(array_map(fn ($x) => $x[0] + $x[1] - $x[2] - $x[3], $rows)));
        $words[] = $sold->n.((int) $sold->n === 1 ? ' sale' : ' sales').' worth '.T::money((int) $sold->p);
        foreach ($closed as $c) $words[] = 'Till '.$c->id.' counted '.T::money((int) $c->counted_pence).', difference '.T::money((int) $c->variance_pence);
        foreach ($counts as $c) $words[] = 'Cash counted '.T::money((int) $c->counted_pence).', difference '.T::money($c->counted_pence - $c->expected_pence);
        return view('ra.phones.day', ['more' => $more, 'breaks' => $breaks, 'counts' => $counts, 'cashIn' => $rows['Cash'][0] + $rows['Cash'][1] - $rows['Cash'][2] - $rows['Cash'][3], 'whatsapp' => 'https://wa.me/?text='.rawurlencode(implode("\n", $words))] + compact('branches', 'branch', 'day', 'today', 'rows', 'sold', 'open', 'closed', 'shifts') + ['expected' => $open ? (int) \App\Support\RaRetailCashLedger::summary($open)['expected_pence'] : null,
            'can' => (bool) config('ra_financial.actions_enabled', false), 'shopName' => (string) DB::table('ra_shops')->where('id', $shop)->value('name')]);
    }

    /** Writes down a drawer count for a day when no till was open. Nothing is moved or closed. */
    public function dayCount(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        abort_unless(\App\Services\Phones\Accounts::more(), 404);
        $d = $r->validate(['branch_id' => 'required|integer', 'day' => 'required|date_format:Y-m-d|after:2010-01-01|before_or_equal:'.CarbonImmutable::now('Europe/London')->format('Y-m-d'), 'counted' => 'required|string|max:20', 'envelope' => 'nullable|string|max:20', 'note' => 'nullable|string|max:600', 'counts' => 'nullable|array:'.implode(',', array_keys(\App\Services\Till\RaTillCare::CASH)), 'counts.*' => 'nullable|integer|min:0|max:100000', 'request_key' => 'required|uuid'], ['counted.required' => 'Count the drawer first.']);
        $branch = $this->at($r, $branches);
        $n = T::pence($d['counted'], 'the drawer total', 'counted') ?? T::no('Count the drawer first.', 'counted');
        $out = T::pence($d['envelope'] ?? '', 'the envelope', 'envelope') ?? 0;
        if ($out > $n) T::no('The envelope can\'t hold more than was counted.', 'envelope');
        if ($d['day'] === CarbonImmutable::now('Europe/London')->format('Y-m-d') && DB::table('ra_cash_sessions')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('status', 'open')->exists()) T::no('A till is open now. Close it with this count instead.', 'counted');
        $cash = $this->taken($shop, $branch, $d['day'])['Cash'];
        // Pressed twice is one count.
        if (DB::table('ra_day_counts')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'day' => $d['day'], 'counted_pence' => $n, 'expected_pence' => $cash[0] + $cash[1] - $cash[2] - $cash[3], 'envelope_pence' => $out ?: null, 'note' => T::clean($d['note'] ?? '', 600) ?: null,
            'counts' => json_encode(array_filter($d['counts'] ?? [])) ?: null, 'request_key' => $d['request_key'], 'created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()])) T::audit($shop, (int) $r->user()->id, 'phones.day_counted', ['branch_id' => $branch, 'day' => $d['day'], 'counted_pence' => $n]);
        return redirect()->route('ra.phones.day', ['branch' => $branch, 'day' => $d['day']])->with('message', 'Count saved.');
    }

    /** Closes the open till with what was counted. The envelope and the float are kept in its closing note. */
    public function dayClose(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Till actions are locked.');
        $d = $r->validate(['till' => 'required|integer', 'counted' => 'required|string|max:20', 'envelope' => 'nullable|string|max:20', 'note' => 'nullable|string|max:600', 'counts' => 'nullable|array', 'counts.*' => 'nullable|integer|min:0|max:100000']);
        $s = DB::table('ra_cash_sessions')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches->pluck('id'))->where('id', $d['till'])->first() ?? abort(404);
        $n = T::pence($d['counted'], 'the drawer total', 'counted') ?? T::no('Count the drawer first.', 'counted');
        $out = T::pence($d['envelope'] ?? '', 'the envelope', 'envelope') ?? 0;
        if ($out > $n) T::no('The envelope can\'t hold more than was counted.', 'envelope');
        $r->merge(['counted_amount' => sprintf('%d.%02d', intdiv($n, 100), $n % 100), 'notes' => trim('Envelope '.T::money($out).', float left '.T::money($n - $out).'. '.T::clean($d['note'] ?? '', 600))]);
        app(RaFinancialController::class)->closeCash($r, (int) $s->id);
        return redirect()->route('ra.phones.day', ['branch' => $s->ra_branch_id])->with('message', 'Till closed.');
    }
}
