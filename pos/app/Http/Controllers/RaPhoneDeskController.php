<?php

namespace App\Http\Controllers;

use App\Services\Phones\{PhoneList, PhoneMoves, PhoneStock, PhoneTrade as T};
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
        $top = $in($sales()->join('ra_sale_lines as l', 'l.ra_sale_id', '=', 's.id'), 's.created_at')->whereNotNull('l.ra_product_id')->groupBy('l.product_name')->orderByRaw('SUM(l.quantity) DESC')->orderBy('l.product_name')->limit(10)->get(['l.product_name as name', DB::raw('SUM(l.quantity) as n')]);

        $repairs = fn () => DB::table('ra_repairs as r')->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $ids);
        $did = fn (array $to) => (int) $day($repairs()->join('ra_repair_events as e', 'e.ra_repair_id', '=', 'r.id'), 'e.created_at')->whereIn('e.new_status', $to)->whereRaw('COALESCE(e.old_status, ?) <> e.new_status', [''])->distinct()->count('r.id');
        $paid = (int) $day($sales()->join('ra_repair_sale_links as k', 'k.ra_sale_id', '=', 's.id')->join('ra_payments as p', 'p.ra_sale_id', '=', 's.id'), 'p.created_at')->sum('p.amount_pence');
        $back = (int) $day($sales()->join('ra_repair_sale_links as k', 'k.ra_sale_id', '=', 's.id')->join('ra_sale_refunds as f', 'f.ra_sale_id', '=', 's.id'), 'f.completed_at')->where('f.status', 'completed')->sum('f.amount_pence');

        $place = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->whereIn('status', PhoneMoves::owned())->groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status');
        $serials = DB::table('ra_stocks as k')->join('ra_products as p', 'p.id', '=', 'k.ra_product_id')->where('k.ra_shop_id', $shop)->whereIn('k.ra_branch_id', $ids);
        $other = (int) (clone $serials)->sum('k.quantity') - (int) ($place['in_stock'] ?? 0);
        return view('ra.phones.home', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'over' => array_values($over), 'months' => $months, 'top' => $top, 'branches' => $branches, 'place' => $place, 'other' => max(0, $other),
            'returned' => (int) $in(DB::table('ra_phone_returns')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->where('kind', 'customer'), 'created_at')->sum('unit_count'),
            'repairs' => [['Booked in', (int) $day($repairs(), 'r.created_at')->count(), []], ['Repaired', $did(['ready', 'completed']), []], ['Handed over', $did(['collected']), []],
                ['In progress', (int) $repairs()->whereIn('r.status', ['pending', 'diagnosing', 'waiting_approval', 'waiting_parts', 'in_progress'])->count(), []], ['Ready to collect', (int) $repairs()->whereIn('r.status', ['ready', 'completed'])->count(), ['status' => 'ready']], ['Payments taken', T::money($paid), []], ['Refunds paid', T::money($back), []]]]);
    }

    // ---------------------------------------------------------------- one price for a kind of phone

    /** Phones in stock put together by type, make, model, size and grade. */
    private function kinds(int $shop, array $ids)
    {
        return PhoneStock::dress($shop, PhoneStock::query($shop, $ids)->whereIn('u.status', PhoneMoves::owned())->orderBy('u.id')->get())
            ->groupBy(fn ($u) => substr(hash('sha256', json_encode([(string) $u->type, $u->make, $u->model, (string) $u->capacity, (string) $u->grade])), 0, 20));
    }

    public function rates(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $ids = $branches->pluck('id')->all();
        $rows = $this->kinds($shop, $ids)->map(function ($g, $key) {
            $u = $g[0]; $p = $g->pluck('price')->unique()->sort()->values(); $c = $g->pluck('cost')->filter(fn ($v) => $v !== null);
            return ['price' => $p->count() === 1 ? $p[0] : null, 'type' => $u->type, 'make' => $u->make, 'model' => $u->model, 'capacity' => $u->capacity, 'grade' => $u->grade, 'total' => $g->count(), 'cost' => $c->count() ? intdiv((int) $c->sum(), $c->count()) : null,
                '_small' => ['price' => $p->count() === 1 ? '' : T::money($p[0]).' to '.T::money($p->last())], '_key' => $key];
        })->sortBy(fn ($x) => mb_strtolower($x['make'].' '.$x['model'].' '.$x['capacity'].' '.$x['grade']), SORT_NATURAL)->values();
        $list = PhoneList::show($r, 'phone-prices', ['price' => ['Price', 'money'], 'type' => ['Type'], 'make' => ['Make'], 'model' => ['Model'], 'capacity' => ['Size'], 'grade' => ['Grade'], 'cost' => ['Average cost', 'money'], 'total' => ['In stock', 'num']], $rows, ['sum' => ['total'], 'empty' => 'No phones in stock.']);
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
            return $g->count();
        }, 3);
        return response()->json(['price' => number_format($p / 100, 2, '.', ''), 'message' => T::money($p).' on '.$n.($n === 1 ? ' phone.' : ' phones.')]);
    }

    // ---------------------------------------------------------------- makes, models and grades

    public function names(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $of = $r->validate(['of' => 'nullable|in:make,model,grade'])['of'] ?? 'make';
        $stock = PhoneStock::dress($shop, PhoneStock::query($shop, $branches->pluck('id')->all())->whereIn('u.status', PhoneMoves::owned())->get())->countBy(fn ($u) => mb_strtolower((string) $u->$of));
        $cols = $of === 'model' ? ['k.make', 'k.model'] : ["k.$of"];
        $rows = DB::table('ra_phone_products as k')->leftJoin('ra_serial_units as u', 'u.ra_product_id', '=', 'k.ra_product_id')->where('k.ra_shop_id', $shop)->whereNotNull("k.$of")->where("k.$of", '<>', '')->groupBy($cols)->orderBy($cols[0])->when($of === 'model', fn ($q) => $q->orderBy('k.model'))
            ->get([...$cols, DB::raw('COUNT(DISTINCT k.ra_product_id) as kinds'), DB::raw('COUNT(u.id) as ever'), DB::raw('MIN(k.created_at) as first')]);
        $word = ['make' => 'Make', 'model' => 'Model', 'grade' => 'Grade'][$of];
        $list = PhoneList::show($r, $of.'s', ['name' => [$word]] + ($of === 'model' ? ['make' => ['Make']] : []) + ['first' => ['Added', 'day'], 'now' => ['In stock', 'num'], 'ever' => ['Ever had', 'num'], 'active' => ['Active']],
            $rows->map(fn ($x) => ['name' => $x->$of, 'make' => $x->make ?? '', 'first' => $x->first, 'now' => $n = $stock[mb_strtolower($x->$of)] ?? 0, 'ever' => (int) $x->ever, 'active' => $n ? 'Yes' : 'No', '_to' => ['name' => route('ra.phones.items', ['f' => [$of => $x->$of]])]]),
            ['keep' => ['of' => $of], 'sum' => $of === 'model' ? [] : ['now', 'ever'], 'empty' => 'None yet. They come from the phones you add.']);
        return is_array($list) ? view('ra.phones.names', $list + ['of' => $of, 'word' => $word]) : $list;
    }

    // ---------------------------------------------------------------- end of day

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

        $rows = array_fill_keys(['Cash', 'Card', 'Bank transfer', 'Other'], [0, 0, 0, 0]);
        $way = fn (string $m) => ['cash' => 'Cash', 'card' => 'Card', 'card_recorded' => 'Card', 'bank' => 'Bank transfer', 'bank_transfer_recorded' => 'Bank transfer'][$m] ?? 'Other';
        $sales = fn () => DB::table('ra_sales as s')->where('s.ra_shop_id', $shop)->where('s.ra_branch_id', $branch->id)->where('s.status', 'completed');
        // Money already counted when the customer paid it on account is not counted again when it is used on a sale.
        foreach ($in($sales()->join('ra_payments as p', 'p.ra_sale_id', '=', 's.id'), 'p.created_at')->whereNotIn('p.method', ['on_account', 'store_credit', 'loyalty_points', 'gift_card'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_retail_payment_event_lines as v')->whereColumn('v.ra_payment_id', 'p.id')->where('v.reference', 'like', 'Account payment #%'))->groupBy('p.method')->selectRaw('p.method, SUM(p.amount_pence) as n')->pluck('n', 'method') as $m => $n) $rows[$way($m)][0] += (int) $n;
        foreach ($in($sales()->join('ra_sale_refunds as f', 'f.ra_sale_id', '=', 's.id')->where('f.status', 'completed'), 'f.completed_at')->groupBy('f.method')->selectRaw('f.method, SUM(f.amount_pence) as n')->pluck('n', 'method') as $m => $n) $rows[$way($m)][2] += (int) $n;
        if (\App\Services\Phones\Accounts::on($shop)) foreach (DB::table('ra_account_money')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->whereNull('removed_at')->where('paid_on', $day)->groupBy('direction', 'method')->selectRaw('direction, method, SUM(pence) as n')->get() as $m) $rows[$way($m->method)][$m->direction === 'in' ? 1 : 3] += (int) $m->n;
        if (!array_filter($rows['Other'])) unset($rows['Other']);
        $sold = $in($sales(), 's.created_at')->selectRaw('COUNT(*) as n, COALESCE(SUM(s.total_pence), 0) as p')->first();

        $till = $r->user()->ra_role === 'owner' || $r->user()->ra_role === 'manager' ? DB::table('ra_cash_sessions')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id) : null;
        $open = $till && $day === $today ? (clone $till)->where('status', 'open')->orderByDesc('id')->first() : null;
        $closed = $till ? $in((clone $till)->where('status', 'closed'), 'closed_at')->orderBy('id')->get() : collect();

        $H = \App\Services\RaStaffHours::class;
        $shifts = $H::enabled($shop) ? app($H)->shifts($shop, $day, $day, null, [(int) $branch->id]) : null;
        return view('ra.phones.day', compact('branches', 'branch', 'day', 'today', 'rows', 'sold', 'open', 'closed', 'shifts') + ['expected' => $open ? (int) \App\Support\RaRetailCashLedger::summary($open)['expected_pence'] : null,
            'can' => (bool) config('ra_financial.actions_enabled', false), 'shopName' => (string) DB::table('ra_shops')->where('id', $shop)->value('name')]);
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
