<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, Invoices, PhoneList, PhoneRules, PhoneSheet, PhoneTrade as T, Words};
use App\Services\Switching\RaSwitchImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB, URL};
use Illuminate\Support\Str;

/** One account list, money in and out, statements, the trial balance, and invoices sent from the sales list. */
class RaPhoneAccountsController extends RaPhoneTradeController
{
    protected function who(Request $r): array
    {
        [$shop, $branches] = parent::who($r);
        abort_unless(Accounts::on($shop), 404);
        Accounts::sync($shop);
        return [$shop, $branches];
    }

    private function like(string $v): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v).'%';
    }

    public function accounts(Request $r)
    {
        $matched = \App\Services\Phones\OldWords::for($r->user());
        if ($r->query('merge') === '1') {
            // This chooser only lists existing accounts. It must not trigger account creation.
            [$shop] = parent::who($r);
            abort_unless(Accounts::on($shop), 404);
            abort_unless($matched, 404);
            abort_unless($r->user()->ra_role === 'owner', 403);
            $accounts = Accounts::query($shop)->where('a.active', 1)->orderBy('name')->orderBy('a.id')->paginate(50)->withQueryString();
            return view('ra.accounts.merge_list', compact('accounts'));
        }
        [$shop] = $this->who($r);
        $d = $r->validate(['show' => 'nullable|in:owe_us,we_owe,off,'.($matched ? 'balances,' : '').implode(',', array_keys(Accounts::KINDS)), 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $show = $d['show'] ?? '';
        // With dates, the balance is the one at the end of the last day, and three more columns say how it got there.
        $dated = !empty($d['from']) || !empty($d['to']);
        Accounts::wake($shop, $now = Accounts::balances($shop));
        $moves = $dated ? Accounts::between($shop, $d['from'] ?? null, $d['to'] ?? null) : [];
        $bal = $dated ? array_map(fn ($x) => $x[0] + $x[1] - $x[2], $moves) : $now;
        $all = Accounts::query($shop)->where('a.active', $show === 'off' ? 0 : 1)->get()->each(function ($a) use ($bal) { $a->balance = $bal[(int) $a->id] ?? 0; });
        $owed = (int) $all->whereNotIn('kind', Accounts::OWN)->where('balance', '>', 0)->sum('balance');
        $owe = -(int) $all->whereNotIn('kind', Accounts::OWN)->where('balance', '<', 0)->sum('balance');
        $sold = DB::table('ra_sales')->where('ra_shop_id', $shop)->whereNotNull('ra_customer_id')->groupBy('ra_customer_id')->selectRaw('ra_customer_id as c, MAX(created_at) as d')->pluck('d', 'c');
        $paid = DB::table('ra_account_money')->where('ra_shop_id', $shop)->whereNull('removed_at')->groupBy('account_id')->selectRaw('account_id as c, MAX(paid_on) as d')->pluck('d', 'c');
        $rows = $all->filter(fn ($a) => match ($show) { 'balances' => $a->balance != 0 && !in_array($a->kind, Accounts::OWN, true), '', 'off' => true, 'owe_us' => $a->balance > 0 && !in_array($a->kind, Accounts::OWN, true), 'we_owe' => $a->balance < 0 && !in_array($a->kind, Accounts::OWN, true), 'supplier' => (bool) $a->ra_po_supplier_id, 'customer' => (bool) $a->ra_customer_id, default => $a->kind === $show })
            ->sortBy($show === 'owe_us' ? fn ($a) => -$a->balance : ($show === 'we_owe' ? 'balance' : fn ($a) => mb_strtolower($a->name)))->values();
        $cols = ['name' => ['Name'], 'created' => ['Added', 'day'], 'contact' => ['Contact'], 'number' => ['Company number'], 'visit' => ['Buys within', 'num'], 'last' => ['Last used', 'day'], 'vat' => ['VAT number'], 'phone' => ['Phone'], 'email' => ['Email'], 'type' => ['Type'], 'currency' => ['Currency']] + (Accounts::more() ? ['mobile' => ['Mobile']] : []) + ($dated ? ['before' => ['Balance before', 'money'], 'plus' => ['Added', 'money'], 'minus' => ['Paid or credited', 'money']] : []) + ['balance' => [empty($d['to']) ? 'Balance' : 'Balance on '.\Carbon\Carbon::parse($d['to'])->format('d M Y'), 'money']];
        if ($dated) $cols = array_intersect_key($cols, array_flip(['name', 'contact', 'phone', 'type', 'before', 'plus', 'minus', 'balance']));
        $list = PhoneList::show($r, 'accounts', $cols, $rows->map(fn ($a) => ['name' => $a->name, 'created' => $a->created_at, 'contact' => $a->contact, 'number' => $a->company_number, 'visit' => ($a->visit_days ?? null) ? $a->visit_days.' days' : '', 'last' => max(substr((string) ($sold[$a->ra_customer_id] ?? ''), 0, 10), substr((string) ($paid[$a->id] ?? ''), 0, 10)), 'vat' => $a->vat_number, 'phone' => $a->phone, 'email' => $a->email, 'type' => Accounts::kind($a), 'mobile' => $a->mobile ?? '', 'before' => $moves[(int) $a->id][0] ?? 0, 'plus' => $moves[(int) $a->id][1] ?? 0, 'minus' => $moves[(int) $a->id][2] ?? 0, 'currency' => ($a->currency ?? null) ?: 'GBP', 'balance' => $a->balance,
            '_small' => ['balance' => !$a->balance ? '' : ($a->kind === 'bank' ? ($a->balance < 0 ? 'overdrawn' : '') : (in_array($a->kind, Accounts::OWN, true) ? '' : ($a->balance > 0 ? 'owes you' : 'you owe')))], '_to' => ['name' => $u = route('ra.accounts.show', $a->id)],
            '_do' => array_values(array_filter([['Statement', $u, 'sheet', []], $a->kind === 'bank' ? null : ['Receive or make a payment', route('ra.accounts.pay', ['way' => $a->ra_po_supplier_id && !$a->ra_customer_id ? 'out' : 'in', 'account' => $a->id]), 'cost', []], ['Edit', $u.'#details', 'pen', []], $a->ra_customer_id ? ['Invoices sent to them', route('ra.accounts.sent', ['f' => ['customer' => $a->name]]), 'chat', []] : null]))]),
            ['choices' => ['show' => ['Show', ['' => 'Everyone', 'owe_us' => 'They owe you', 'we_owe' => 'You owe them'] + ($matched ? ['balances' => 'Debtors & Creditors'] : []) + collect(Accounts::KINDS)->map(fn ($n, $k) => Accounts::many($k))->all() + ['off' => 'Deleted'], $show], 'from' => ['From', 'date', $d['from'] ?? ''], 'to' => ['To', 'date', $d['to'] ?? '']], 'sum' => $dated || in_array($show, ['owe_us', 'we_owe'], true) ? array_merge($dated ? ['before', 'plus', 'minus'] : [], ['balance']) : [], 'empty' => 'No accounts yet.']);
        return is_array($list) ? view('ra.accounts.list', $list + ['show' => $show, 'owed' => $owed, 'owe' => $owe, 'banks' => $all->where('kind', 'bank')]) : $list;
    }

    /** Money in and out by kind of account, month by month, with what is owed and what is in each bank. */
    public function dashboard(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $today = \Carbon\CarbonImmutable::now('Europe/London');
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d|after:2010-01-01', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'format' => 'nullable|in:xlsx,csv']);
        $to = $d['to'] ?? $today->format('Y-m-d');
        $from = $d['from'] ?? \Carbon\CarbonImmutable::parse($to)->startOfMonth()->subMonths(5)->format('Y-m-d');
        if ($from > $to) $from = $to;
        if (\Carbon\CarbonImmutable::parse($from)->diffInMonths($to) > 60) T::no('Choose five years or less.', 'from');
        $flow = Accounts::flow($shop, $branches->pluck('id')->all(), $from, $to);
        $name = fn (string $k) => $k === 'sales' ? 'Sales and refunds' : Accounts::many($k);
        $month = fn (string $m) => \Carbon\CarbonImmutable::parse($m.'-01')->format('M Y');
        if (!empty($d['format'])) return PhoneSheet::download('accounts-dashboard', ['What', 'Money in', 'Money out', 'Difference'], array_merge(array_map(fn ($k, $x) => [$name($k), $x[0], $x[1], $x[0] - $x[1]], array_keys($flow['kinds']), $flow['kinds']),
            array_map(fn ($m, $x) => [$month($m), $x[0], $x[1], $x[0] - $x[1]], array_keys($flow['months']), $flow['months'])), $d['format']);
        Accounts::wake($shop, $bal = Accounts::balances($shop));
        $all = Accounts::query($shop)->where('a.active', 1)->get()->each(function ($a) use ($bal) { $a->balance = $bal[(int) $a->id] ?? 0; });
        $not = $all->whereNotIn('kind', Accounts::OWN);
        $movement = [];
        if ($r->user()->ra_role === 'owner' && \App\Services\Phones\OldWords::for($r->user())) {
            // Shop-wide like the owner's trial balance. Separate from branch cash flow.
            $types = Accounts::query($shop)->get()->pluck('kind', 'id');
            foreach (Accounts::between($shop, $from, $to) as $id => [, $debit, $credit]) {
                if (!isset($types[$id]) || (!$debit && !$credit)) continue;
                $group = Accounts::many($types[$id]);
                $movement[$group] ??= [0, 0];
                $movement[$group][0] += $debit;
                $movement[$group][1] += $credit;
            }
            ksort($movement);
        }
        return view('ra.accounts.dashboard', ['movement' => $movement, 'charts' => PhoneRules::shop($shop), 'from' => $from, 'to' => $to, 'kinds' => collect($flow['kinds'])->mapWithKeys(fn ($x, $k) => [$k => [$name($k), ...$x]])->all(), 'months' => collect($flow['months'])->map(fn ($x, $m) => [$month($m), ...$x])->values()->all(),
            'owed' => (int) $not->where('balance', '>', 0)->sum('balance'), 'owe' => -(int) $not->where('balance', '<', 0)->sum('balance'), 'banks' => $all->where('kind', 'bank')->values()]);
    }

    /** One form for money in, money out and a journal, for any account. It saves through the account's own page. */
    public function pay(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['way' => 'nullable|in:in,out,journal', 'account' => 'nullable|integer']);
        abort_if(($d['way'] ?? '') === 'journal' && $r->user()->ra_role !== 'owner', 403, 'Only the owner can do this.');
        $bal = Accounts::balances($shop);
        $all = Accounts::query($shop)->where('a.active', 1)->orderBy('name')->limit(5000)->get()->each(function ($a) use ($bal) { $a->balance = $bal[(int) $a->id] ?? 0; });
        return view('ra.accounts.pay', ['rates' => \App\Services\Phones\Currency::rates($shop), 'way' => $d['way'] ?? 'in', 'one' => $all->firstWhere('id', (int) ($d['account'] ?? 0)), 'accounts' => $all, 'banks' => Accounts::banks($shop), 'branches' => $branches]);
    }

    private function fields(Request $r, bool $new): array
    {
        return $r->validate(['currency' => 'nullable|in:USD,EUR,INR,AED,PKR', 'language' => 'nullable|in:es', 'name' => 'required|string|max:160', 'contact' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:60', 'email' => 'nullable|email|max:190', 'address' => 'nullable|string|max:500', 'company_number' => 'nullable|string|max:20',
            'vat_number' => 'nullable|string|max:24', 'terms_days' => 'nullable|integer|min:0|max:365', 'note' => 'nullable|string|max:500', 'whatsapp_group' => 'nullable|string|max:200', 'visit_days' => 'nullable|integer|min:1|max:365', 'mobile' => 'nullable|string|max:60'] + array_map(fn ($x) => 'nullable|string|max:'.$x[1], Accounts::ADDRESS) + ($new ? ['kind' => 'required|in:both,'.implode(',', array_keys(Accounts::KINDS))] : []));
    }

    public function create(Request $r)
    {
        $this->who($r);
        return view('ra.accounts.new', ['kind' => (string) $r->query('kind', 'customer'), 'pick' => array_slice(Accounts::KINDS, 0, 2) + ['both' => 'Customer and supplier'] + Accounts::KINDS]);
    }

    public function store(Request $r)
    {
        [$shop] = $this->who($r);
        $id = Accounts::save((int) $r->user()->id, $shop, null, $this->fields($r, true));
        if ($r->expectsJson()) { $a = Accounts::find($shop, $id); return response()->json(['id' => $id, 'customer' => (int) $a->ra_customer_id, 'name' => $a->name, 'phone' => (string) $a->phone]); }
        if (PhoneRules::shop($shop)['after'] === 'clear') return redirect()->route('ra.accounts.new', ['kind' => $r->input('kind')])->with('message', T::clean($r->input('name'), 160).' is added. You can add the next one.');
        return redirect()->route('ra.accounts.show', $id)->with('message', 'Account added.');
    }

    public function update(Request $r, int $id)
    {
        [$shop] = $this->who($r);
        Accounts::save((int) $r->user()->id, $shop, $id, $this->fields($r, false));
        return back()->with('message', 'Saved.');
    }

    public function show(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'format' => 'nullable|in:xlsx,csv']);
        $a = Accounts::find($shop, $id);
        $lines = Accounts::lines($shop, $a);
        $balance = $lines ? end($lines)[7] : 0;
        $before = 0;
        $lines = array_values(array_filter($lines, function ($l) use ($d, &$before) {
            if (!empty($d['from']) && substr((string) $l[0], 0, 10) < $d['from']) { $before = $l[7]; return false; }
            return empty($d['to']) || substr((string) $l[0], 0, 10) <= $d['to'];
        }));
        if (!empty($d['format'])) return PhoneSheet::download('statement-'.Str::slug($a->name), ['Date', 'What', 'Details', 'Plus', 'Minus', 'Balance'], array_merge(!empty($d['from']) ? [[$d['from'], 'Balance before', '', null, null, $before]] : [],
            array_map(fn ($l) => [substr((string) $l[0], 0, 10), $l[1], $l[2], $l[3] ?: null, $l[4] ?: null, $l[7]], $lines)), $d['format']);
        $advance = (int) DB::table('ra_account_money')->where('ra_shop_id', $shop)->where('account_id', $id)->where('direction', 'in')->whereNull('removed_at')->sum('left_pence');
        $others = Accounts::query($shop)->where('a.active', 1)->where('a.id', '!=', $id)->orderBy('name')->limit(3000)->get()->map(fn ($o) => (object) ['id' => $o->id, 'name' => $o->name, 'kind' => $o->kind]);
        return view('ra.accounts.show', ['a' => $a, 'lines' => $lines, 'balance' => $balance, 'before' => $before, 'from' => $d['from'] ?? '', 'to' => $d['to'] ?? '', 'advance' => $advance, 'open' => $a->ra_customer_id && $advance ? max(0, $balance + $advance) : 0, 'banks' => Accounts::banks($shop), 'branches' => $branches, 'others' => $others, 'shop' => DB::table('ra_shops')->where('id', $shop)->first()]);
    }

    private function day(): string
    {
        return 'required|date_format:Y-m-d|after:2010-01-01|before_or_equal:'.now('Europe/London')->format('Y-m-d');
    }

    public function money(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(\App\Services\Phones\Currency::FIELDS + ['direction' => 'required|in:in,out', 'amount' => 'required|string|max:16', 'method' => 'required|string|max:8', 'bank_account_id' => 'nullable|integer', 'paid_on' => $this->day(), 'note' => 'nullable|string|max:300', 'request_key' => 'required|uuid', 'branch_id' => 'required|integer']);
        $mine = Accounts::money($r->user(), $shop, $this->at($r, $branches), $id, $d['direction'], $d);
        $m = DB::table('ra_account_money')->where('id', $mine)->first();
        $used = (int) $m->pence - (int) $m->left_pence;
        // From the page for many payments, a shop can stay there for the next one.
        $next = $r->boolean('again') && PhoneRules::shop($shop)['after'] === 'clear';
        return ($next ? redirect()->route('ra.accounts.pay', ['way' => $d['direction']]) : redirect()->route('ra.accounts.show', $id))->with('receipt', $mine)->with('message', T::money((int) $m->pence).($m->direction === 'in' ? ' received.' : ' paid.').($used && $m->left_pence ? ' '.T::money($used).' went on open sales and '.T::money((int) $m->left_pence).' is kept as paid in advance.' : ($m->direction === 'in' && !$used ? ' It is kept as paid in advance.' : '')));
    }

    public function useAdvance(Request $r, int $id)
    {
        [$shop] = $this->who($r);
        $n = Accounts::use($r->user(), $shop, $id);
        return back()->with('message', $n ? T::money($n).' used on open sales.' : 'There is nothing to use it on yet.');
    }

    public function moneyRemove(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        return redirect()->route('ra.accounts.show', Accounts::removeMoney($r->user(), $shop, $branches->pluck('id')->all(), $id))->with('message', 'Payment taken off.');
    }

    public function entry(Request $r, int $id)
    {
        [$shop] = $this->who($r);
        $d = $r->validate(['kind' => 'required|in:opening,journal,bill,credit', 'way' => 'nullable|in:owe_us,we_owe', 'amount' => 'required|string|max:16', 'entry_on' => $this->day(), 'reference' => 'nullable|string|max:100', 'note' => 'nullable|string|max:300', 'other_id' => 'nullable|integer', 'request_key' => 'required|uuid']);
        // Opening figures and journals change what everyone owes, so they stay with the owner.
        abort_if(in_array($d['kind'], ['opening', 'journal'], true) && $r->user()->ra_role !== 'owner', 403, 'Only the owner can do this.');
        $p = (int) T::pence($d['amount'], 'the amount', 'amount');
        Accounts::entry((int) $r->user()->id, $shop, $id, $d['kind'], $d['kind'] === 'bill' || ($d['way'] ?? '') === 'we_owe' ? -$p : $p, $d);
        return redirect()->route('ra.accounts.show', $id)->with('message', 'Saved.');
    }

    public function entryRemove(Request $r, int $id)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403, 'Only the owner can do this.');
        return redirect()->route('ra.accounts.show', Accounts::removeEntry((int) $r->user()->id, $shop, $id))->with('message', 'Taken off.');
    }

    public function merge(Request $r, int $id)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403, 'Only the owner can do this.');
        $d = $r->validate(['into' => 'required|integer', 'sure' => 'accepted'], ['sure.accepted' => 'Tick the box to merge them.']);
        Accounts::merge((int) $r->user()->id, $shop, $id, (int) $d['into']);
        return redirect()->route('ra.accounts.show', $d['into'])->with('message', 'Merged. Everything is on this account now.');
    }

    public function trial(Request $r)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403);
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d|after:2000-01-01', 'to' => 'nullable|date_format:Y-m-d|before:2100-01-01']);
        [$from, $to] = [$d['from'] ?? null, $d['to'] ?? null];
        if ($from && $to && $from > $to) [$from, $to] = [$to, $from];
        $rows = $from || $to ? Accounts::trialBetween($shop, $from, $to) : Accounts::trial($shop);
        $sort = \App\Services\Phones\OldWords::for($r->user()) ? ($r->validate(['sort' => 'nullable|in:type,high,low'])['sort'] ?? 'type') : 'type';
        if ($sort !== 'type') usort($rows, fn ($a, $b) => ($a[2] <=> $b[2]) * ($sort === 'high' ? -1 : 1));
        if ($r->query('output') === 'pdf') {
            abort_unless(\App\Services\Phones\OldWords::for($r->user()), 404);
            $lines = array_map(fn ($x) => [$x[0], $x[1], $x[2] > 0 ? T::money($x[2]) : '', $x[2] < 0 ? T::money(-$x[2]) : ''], $rows);
            $lines[] = ['', 'Total', T::money(array_sum(array_map(fn ($x) => max(0, $x[2]), $rows))),
                T::money(array_sum(array_map(fn ($x) => max(0, -$x[2]), $rows)))];
            return \App\Services\Phones\PhonePdf::report('trial-balance', 'Trial balance', ($from ?: 'Start').' to '.($to ?: 'today'),
                [['Group', 110], ['Name', 205], ['Debit', 100, 'r'], ['Credit', 100, 'r']], $lines);
        }
        if (in_array($r->query('format'), ['xlsx', 'csv'], true)) return PhoneSheet::download('trial-balance', ['Group', 'Name', 'Debit', 'Credit'], array_map(fn ($x) => [$x[0], $x[1], $x[2] > 0 ? $x[2] : null, $x[2] < 0 ? -$x[2] : null], $rows), $r->query('format'));
        return view('ra.accounts.trial', ['sort' => $sort, 'rows' => $rows, 'from' => $from, 'to' => $to]);
    }

    /** What was earned and spent, week by week, month by month or year by year. The figures are the shop's own profit report, once for each period. */
    public function profit(Request $r, \App\Services\Reports\RaShopReports $reports)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403);
        $d = $r->validate(['by' => 'nullable|in:week,month,year', 'to' => 'nullable|date_format:Y-m-d|after:2010-01-01|before:2100-01-01', 'format' => 'nullable|in:xlsx,csv']);
        $by = $d['by'] ?? 'month';
        $today = \Carbon\CarbonImmutable::now('Europe/London')->startOfDay();
        $end = isset($d['to']) ? min($today, \Carbon\CarbonImmutable::parse($d['to'], 'Europe/London')) : $today;
        $start = null;
        $periods = ['week' => 12, 'month' => 12, 'year' => 5][$by];
        if (\App\Services\Phones\OldWords::for($r->user()) && $r->filled('from')) {
            $raw = $r->validate(['from' => 'required|date_format:Y-m-d|after:2010-01-01'])['from'];
            $start = \Carbon\CarbonImmutable::parse($raw, 'Europe/London');
            if ($start > $end || $start->diffInDays($end) > 366) T::no('Select up to one year ending today or earlier.', 'from');
            $periods = match ($by) {
                'week' => 1 + (int) $start->startOfWeek()->diffInWeeks($end->startOfWeek()),
                'month' => 1 + (int) $start->startOfMonth()->diffInMonths($end->startOfMonth()),
                'year' => 1 + $end->year - $start->year,
            };
        }
        $rows = [];
        for ($n = $periods - 1; $n >= 0; $n--) {
            $a = match ($by) { 'week' => $end->startOfWeek()->subWeeks($n), 'month' => $end->startOfMonth()->subMonths($n), 'year' => $end->startOfYear()->subYears($n) };
            $z = min($end, match ($by) { 'week' => $a->endOfWeek(), 'month' => $a->endOfMonth(), 'year' => $a->endOfYear() });
            if ($start) $a = max($a, $start);
            $f = $reports->figures($shop, $a->toDateString(), $z->toDateString(), null);
            $rows[] = [$start ? $a->format('j M Y').' to '.$z->format('j M Y') : match ($by) { 'week' => $a->format('j M').' to '.$z->format('j M Y'), 'month' => $a->format('M Y'), 'year' => $a->format('Y') }, $f['income'], -$f['cost'] - $f['parts'], $f['gross_profit'], -$f['expenses_total'], -$f['pay'], $f['net_profit']];
        }
        $heads = ['When', 'Income', 'Cost of what you sold', 'Gross profit', 'Shop costs', 'Staff pay', 'Profit'];
        if (!empty($d['format'])) return PhoneSheet::download("profit-by-$by", $heads, $rows, $d['format']);
        return view('ra.accounts.profit', ['from' => $start?->toDateString(), 'rows' => $rows, 'heads' => $heads, 'by' => $by, 'to' => $end->toDateString()]);
    }

    public function wording(Request $r)
    {
        [$shop] = $this->who($r);
        return view('ra.accounts.wording', ['s' => Invoices::settings($shop), 'rules' => \App\Services\Phones\PhoneRules::shop($shop), 'logo' => \App\Services\Phones\Papers::dataUri($shop), 'more' => \App\Services\Phones\PhoneRules::on()]);
    }

    public function wordingSave(Request $r)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403, 'Only the owner can change this.');
        $d = $r->validate(['bank_details' => 'nullable|string|max:600', 'payment_note' => 'nullable|string|max:600', 'invoice_terms' => 'nullable|string|max:4000', 'receipt_terms' => 'nullable|string|max:1500', 'show_balance' => 'nullable|boolean', 'logo' => 'nullable|file|max:2048', 'no_logo' => 'nullable|boolean'] + array_map(fn ($n) => "nullable|string|max:$n", \App\Services\Phones\PhoneRules::WORDS), ['logo.max' => 'The logo must be under 2 MB.']);
        $P = \App\Services\Phones\Papers::class; $R = \App\Services\Phones\PhoneRules::class;
        $some = array_map(fn ($v) => trim(str_replace("\r\n", "\n", (string) $v)), array_intersect_key($d, $R::WORDS));
        $was = (string) $R::shop($shop)['logo'];
        if ($R::on() && $r->hasFile('logo')) $some['logo'] = $P::keep($shop, $r->file('logo')); elseif ($r->boolean('no_logo')) $some['logo'] = '';
        DB::table('ra_trade_settings')->updateOrInsert(['ra_shop_id' => $shop], array_map(fn ($v) => trim((string) $v) ?: null, array_intersect_key($d, array_flip(['bank_details', 'payment_note', 'invoice_terms', 'receipt_terms']))) + ['show_balance' => $r->boolean('show_balance'), 'updated_by' => $r->user()->id, 'updated_at' => now()]);
        if ($some) $R::put($shop, (int) $r->user()->id, $some);
        if (isset($some['logo']) && $was !== $some['logo']) $P::drop($shop, $was);
        T::audit($shop, (int) $r->user()->id, 'accounts.wording', []); // bank details changed: who and when, never the details
        return back()->with('message', 'Saved. New invoices use this straight away.');
    }

    // ---------------------------------------------------------------- accounts from Excel

    public function import(Request $r)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403);
        return view('ra.accounts.import', ['rows' => null]);
    }

    public function example(Request $r)
    {
        $this->who($r);
        if ($r->query('blank') === '1') {
            abort_unless($r->user()->ra_role === 'owner' && \App\Services\Phones\OldWords::for($r->user()), 403);
            return PhoneSheet::download('accounts-template', Accounts::more()
                ? ['Name', 'Type', 'Contact', 'Phone', 'Mobile', 'Email', 'Address line 1', 'Address line 2', 'City', 'Postcode', 'Country', 'Company number', 'VAT number', 'Balance']
                : ['Name', 'Type', 'Contact', 'Phone', 'Email', 'Address', 'Company number', 'VAT number', 'Balance'], []);
        }
        if (!Accounts::more()) return PhoneSheet::download('accounts-example', ['Name', 'Type', 'Contact', 'Phone', 'Email', 'Address', 'Company number', 'VAT number', 'Balance'], [['Example Phones Ltd', 'Customer', 'Sam', '0161 000 0000', 'sales@example.test', '1 High Street, Manchester', '12345678', 'GB123456789', 12050], ['Example Supplies', 'Supplier', '', '', '', '', '', '', -50000]]);
        return PhoneSheet::download('accounts-example', ['Name', 'Type', 'Contact', 'Phone', 'Mobile', 'Email', 'Address line 1', 'Address line 2', 'City', 'Postcode', 'Country', 'Company number', 'VAT number', 'Balance'], [['Example Phones Ltd', 'Customer', 'Sam', '0161 000 0000', '07700 900000', 'sales@example.test', 'Unit 1', '1 High Street', 'Manchester', 'M1 1AA', 'United Kingdom', '12345678', 'GB123456789', 12050], ['Example Supplies', 'Supplier', '', '', '', '', '', '', '', '', '', '', '', -50000]]);
    }

    public function importCheck(Request $r, RaSwitchImport $files)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403);
        $r->validate(['file' => 'required|file|max:5120', 'entry_on' => $this->day()]);
        $t = $files->read($r->file('file'));
        if (count($t['rows']) > 2000) T::no('One file can hold up to 2,000 accounts.', 'file');
        $rows = Accounts::fromFile($shop, $t['headings'], $t['rows']);
        if (!$rows) T::no('There are no rows in this file.', 'file');
        $key = (string) Str::uuid();
        Cache::put("ra-accounts-in:$shop:{$r->user()->id}:$key", ['rows' => $rows, 'on' => $r->input('entry_on')], 3600);
        return view('ra.accounts.import', ['rows' => $rows, 'key' => $key, 'on' => $r->input('entry_on')]);
    }

    public function importSave(Request $r)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403);
        $r->validate(['key' => 'required|uuid']);
        $x = Cache::pull("ra-accounts-in:$shop:{$r->user()->id}:".$r->input('key'));
        if (!$x) return redirect()->route('ra.accounts.import')->withErrors(['file' => 'This list was already saved, or it is over an hour old. Choose the file again.']);
        $n = Accounts::import((int) $r->user()->id, $shop, $x['rows'], $x['on']);
        return redirect()->route('ra.accounts')->with('message', $n === 1 ? '1 account added.' : "$n accounts added.");
    }

    // ---------------------------------------------------------------- the sales list

    private const SALES = ['id' => ['Sale', 'x.id'], 'created_at' => ['Date', 'x.created_at'], 'company' => ['Customer', 'c.name'], 'phone' => ['Phone', 'c.phone'], 'items' => ['Quantity', null], 'amount' => ['Amount', null], 'discount' => ['Discount', null], 'total' => ['Grand total', null], 'due' => ['Left to pay', null],
        'note' => ['Note', 'e.note'], 'type' => ['Type', 'e.sale_type'], 'person' => ['User', 'u.name'], 'pay' => ['Payment', 'x.payment_method']];

    public function sales(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['f' => 'nullable|array', 'f.*' => 'nullable|string|max:80', 'imei' => 'nullable|string|max:40', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'rows' => 'nullable|integer|in:25,50,100,200,500,1000', 'format' => 'nullable|in:xlsx,csv']);
        $q = DB::table('ra_sales as x')->leftJoin('ra_customers as c', 'c.id', '=', 'x.ra_customer_id')->leftJoin('ra_sale_extras as e', 'e.ra_sale_id', '=', 'x.id')->leftJoin('users as u', 'u.id', '=', 'x.user_id')->leftJoin('ra_retail_payment_accounts as p', 'p.ra_sale_id', '=', 'x.id')
            ->where('x.ra_shop_id', $shop)->whereIn('x.ra_branch_id', $branches->pluck('id'))
            ->when($d['from'] ?? null, fn ($w, $v) => $w->where('x.created_at', '>=', $v))->when($d['to'] ?? null, fn ($w, $v) => $w->where('x.created_at', '<', \Carbon\Carbon::parse($v)->addDay()->toDateString()))
            ->when(trim((string) ($d['imei'] ?? '')), fn ($w, $v) => $w->whereExists(fn ($s) => $s->selectRaw('1')->from('ra_sale_lines as l')->join('ra_serial_units as n', 'n.id', '=', 'l.ra_serial_unit_id')->whereColumn('l.ra_sale_id', 'x.id')->whereRaw("n.serial LIKE ? ESCAPE '!'", [$this->like($v)])))
            ->when(PhoneRules::on(), fn ($w) => $w->addSelect(DB::raw('(SELECT MAX(t.whatsapp_group) FROM ra_trade_accounts t WHERE t.ra_customer_id = x.ra_customer_id AND t.ra_shop_id = x.ra_shop_id) as grp'), Words::on() ? DB::raw('(SELECT MAX(l.language) FROM ra_trade_accounts l WHERE l.ra_customer_id = x.ra_customer_id AND l.ra_shop_id = x.ra_shop_id AND l.merged_into IS NULL) as language') : DB::raw('NULL as language'), DB::raw("(SELECT COUNT(*) FROM ra_serial_units z WHERE z.ra_sale_id = x.id AND z.status = 'sold') as phones")))
            ->addSelect('x.id', 'x.created_at', 'x.total_pence as total', 'x.payment_method', 'x.status', 'c.name as company', 'c.phone', 'c.email', 'e.note', 'e.sale_type as type', 'e.discount_pence as discount', 'u.name as person', 'p.id as acct',
                DB::raw('(SELECT SUM(l.quantity) FROM ra_sale_lines l WHERE l.ra_sale_id = x.id) as items'), DB::raw("(SELECT SUM(v.applied_pence) FROM ra_retail_payment_events v WHERE v.ra_sale_id = x.id AND v.status = 'recorded') as paid"),
                DB::raw("(SELECT SUM(k.total_pence) FROM ra_retail_account_credits k WHERE k.ra_sale_id = x.id AND k.status = 'issued') as credited"));
        foreach ($d['f'] ?? [] as $k => $v) if (($v = trim((string) $v)) !== '' && (self::SALES[$k][1] ?? null)) $k === 'id' ? $q->where('x.id', (int) preg_replace('/\D/', '', $v)) : $q->whereRaw(self::SALES[$k][1]." LIKE ? ESCAPE '!'", [$this->like($k === 'pay' ? str_replace(' ', '_', $v) : $v)]);
        $q->orderByDesc('x.id');
        $dress = function ($s) {
            $s->amount = (int) $s->total + (int) $s->discount;
            $s->due = $s->acct && $s->status === 'completed' ? max(0, (int) $s->total - (int) $s->paid - (int) $s->credited) : 0;
            $s->pay = $s->acct ? ($s->due ? ($s->paid ? 'Part paid' : 'On account') : 'Paid') : ['cash' => 'Cash', 'card_recorded' => 'Card', 'bank_transfer_recorded' => 'Bank transfer'][$s->payment_method] ?? ucfirst(str_replace('_', ' ', $s->payment_method));
            return $s;
        };
        $columns = \App\Services\Phones\OldWords::columns($r->user(), 'sales', self::SALES);
        if (!empty($d['format'])) return PhoneSheet::download('sales', array_column($columns, 0), (clone $q)->limit(20000)->get()->map($dress)->map(fn ($s) => array_map(fn ($key) => match ($key) {
            'id', 'items' => (string) $s->$key, 'created_at' => substr($s->created_at, 0, 16),
            'company' => $s->company ?? 'Walk-in', 'discount' => (int) $s->discount ?: null,
            'total' => (int) $s->total, 'due' => $s->due ?: null, default => $s->$key,
        }, array_keys($columns))), $d['format']);
        $page = $q->paginate((int) ($d['rows'] ?? 50))->withQueryString();
        $page->getCollection()->transform($dress);
        $sent = DB::table('ra_sale_sends')->where('ra_shop_id', $shop)->whereIn('ra_sale_id', $page->pluck('id'))->whereIn('status', ['sent', 'opened'])->orderBy('id')->get()->groupBy('ra_sale_id');
        return view('ra.accounts.sales', ['page' => $page, 'columns' => $columns, 'f' => $d['f'] ?? [], 'imei' => $d['imei'] ?? '', 'from' => $d['from'] ?? '', 'to' => $d['to'] ?? '', 'rows' => (int) ($d['rows'] ?? 50), 'sent' => $sent, 'fix' => PhoneRules::on() && PhoneRules::may($r->user(), 'correct')]);
    }

    /** A sale this person may see. */
    private function mine(Request $r, int $id): int
    {
        [$shop, $branches] = $this->who($r);
        abort_unless(DB::table('ra_sales')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches->pluck('id'))->where('id', $id)->exists(), 404);
        return $shop;
    }

    private function file(string $pdf, int $id)
    {
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"invoice-$id.pdf\"", 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    public function pdf(Request $r, int $id)
    {
        return $this->file(Invoices::pdf($this->mine($r, $id), $id), $id);
    }

    public function excel(Request $r, int $id)
    {
        [$heads, $rows] = Invoices::rows($this->mine($r, $id), $id);
        return PhoneSheet::download("invoice-$id", $heads, $rows);
    }

    public function email(Request $r, int $id)
    {
        $shop = $this->mine($r, $id);
        $d = $r->validate(['to' => 'required|email|max:190', 'words' => 'required|string|max:2000', 'files' => 'required|in:pdf,excel,both', 'request_key' => 'required|uuid']);
        $s = Invoices::email($r->user(), $shop, $id, $d['to'], $d['words'], $d['files'], $d['request_key']);
        return $s === 'failed' ? back()->withErrors(['to' => 'The email could not be sent. Check the address and try again.']) : back()->with('message', 'Invoice emailed to '.$d['to'].'.');
    }

    public function whatsapp(Request $r, int $id)
    {
        $shop = $this->mine($r, $id);
        $d = $r->validate(['phone' => 'required|string|max:30', 'request_key' => 'required|uuid']);
        return redirect()->away(Invoices::whatsapp($r->user(), $shop, $id, $d['phone'], $d['request_key']));
    }

    /** The link in a WhatsApp message. Signed, so only someone who was sent it can open it, for 60 days. */
    public function link(Request $r, int $sale)
    {
        abort_unless(URL::hasValidSignature($r), 404);
        $s = DB::table('ra_sales')->where('id', $sale)->first();
        abort_unless($s && Accounts::on((int) $s->ra_shop_id), 404);
        return $this->file(Invoices::pdf((int) $s->ra_shop_id, $sale), $sale);
    }
}
