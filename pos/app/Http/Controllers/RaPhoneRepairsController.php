<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, PhoneList, PhonePdf, PhoneRepairs, PhoneRules, PhoneTrade as T, Words};
use App\Services\{RaLabels, RaRepairAftercare};
use App\Support\RaCode128;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A bag of devices in one booking, a scan box for tickets, one handover for many repairs, and the repair lists and reports. */
class RaPhoneRepairsController extends RaPhoneExtrasController
{
    protected function who(Request $r): array
    {
        $w = parent::who($r);
        abort_unless(PhoneRepairs::on(), 404);
        return $w;
    }

    private function ids($branches): array
    {
        return $branches->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    private function people(int $shop)
    {
        return DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_customer_id'))->orderBy('name')->limit(5000)->get(['id', 'name', 'phone']);
    }

    // ---------------------------------------------------------------- booking in

    public function create(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        abort_if($branches->isEmpty(), 403, 'Add a branch first.');
        if ($r->query('guide') === '1') {
            abort_unless(\App\Services\Phones\OldWords::for($r->user()), 404);
            return view('ra.phones.repair_guide');
        }
        return view('ra.phones.repair_new', ['branches' => $branches, 'people' => $this->people($shop), 'key' => (string) Str::uuid(), 'pins' => RaRepairAftercare::passcodesOn(),
            'makes' => DB::table('ra_repairs')->where('ra_shop_id', $shop)->distinct()->orderBy('device_brand')->limit(100)->pluck('device_brand'), 'models' => DB::table('ra_repairs')->where('ra_shop_id', $shop)->distinct()->orderBy('device_model')->limit(500)->pluck('device_model')]);
    }

    public function store(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['branch_id' => 'required|integer', 'customer_id' => 'nullable|integer', 'name' => 'nullable|string|max:160', 'phone' => 'nullable|string|max:40', 'note' => 'nullable|string|max:500', 'request_key' => 'required|uuid', 'items' => 'required|array|min:1|max:'.PhoneRepairs::MAX,
            'items.*.make' => 'nullable|string|max:100', 'items.*.model' => 'nullable|string|max:130', 'items.*.imei' => 'nullable|string|max:120', 'items.*.pin' => 'nullable|string|max:128', 'items.*.fault' => 'nullable|string|max:1000', 'items.*.note' => 'nullable|string|max:1000', 'items.*.cost' => 'nullable|string|max:12', 'items.*.due' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'items.*.warranty' => 'nullable|integer|min:0|max:3650'],
            ['items.*.due.after_or_equal' => 'The ready day must be today or later.']);
        $id = PhoneRepairs::book($r, $shop, $this->at($r, $branches), $d);
        $r->session()->flash('message', 'Booked in.');
        $r->session()->flash('print_repairs', DB::table('ra_phone_repairs')->where('ra_shop_id', $shop)->where('ra_phone_repair_booking_id', $id)->orderBy('ra_repair_id')->pluck('ra_repair_id')->all());
        return response()->json(['url' => route('ra.phones.repairs.booking', $id)]);
    }

    private function bookingRow(Request $r, int $id): array
    {
        [$shop, $branches] = $this->who($r);
        $b = DB::table('ra_phone_repair_bookings')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $this->ids($branches))->where('id', $id)->first() ?? abort(404);
        return [$shop, $b, PhoneRepairs::tickets($shop, $this->ids($branches))->where('x.ra_phone_repair_booking_id', $id)->orderBy('r.id')->get(), DB::table('ra_customers')->where('id', $b->ra_customer_id)->first(['name', 'phone'])];
    }

    public function booking(Request $r, int $id)
    {
        [$shop, $b, $rows, $who] = $this->bookingRow($r, $id);
        return view('ra.phones.repair_booking', ['b' => $b, 'rows' => $rows, 'who' => $who, 'paid' => PhoneRepairs::paid($rows), 'layouts' => RaLabels::layouts($shop)]);
    }

    /** The customer's paper: what was left with the shop. Never the PIN. */
    public function paper(Request $r, int $id)
    {
        [$shop, $b, $rows, $who] = $this->bookingRow($r, $id);
        $p = new PhonePdf('Repair booking '.$id, Words::paper($shop, $b->ra_customer_id));
        $top = \App\Services\Phones\Papers::top($p, $shop);
        $p->text(40, 790 - $top, 'Repair booking '.$id, 20, true);
        $p->text(555, 794 - $top, (string) DB::table('ra_shops')->where('id', $shop)->value('name'), 12, true, 'r');
        $p->text(555, 778 - $top, CarbonImmutable::parse($b->created_at, 'UTC')->setTimezone('Europe/London')->format('d M Y, H:i'), 9, false, 'r');
        $p->y = 752 - $top;
        $p->para('For '.($who->name ?? '').(($who->phone ?? '') ? ', '.$who->phone : ''), 11, true);
        if ($b->note) $p->para($b->note);
        $p->y -= 8;
        $none = \App\Services\Phones\PhoneRules::shop($shop)['no_price'] === 'tbc' ? 'TBC' : 'To quote';
        $p->table([['Repair', 55], ['Device', 150], ['IMEI', 95], ['Fault', 105], ['Ready by', 55], ['Charge', 55, 'r']], $rows->map(fn ($t) => [PhoneRepairs::code((int) $t->id), trim($t->device_brand.' '.$t->device_model), (string) $t->imei_serial, Str::limit($t->fault, 60), $t->due_date ? CarbonImmutable::parse($t->due_date)->format('d M') : '', $t->quote_pence ? T::money((int) $t->quote_pence) : $none])->all());
        $p->room(30);
        $p->text(555, $p->y, $rows->count().($rows->count() === 1 ? ' device, ' : ' devices, ').T::money((int) $rows->sum('quote_pence')), 12, true, 'r');
        $p->y -= 18;
        \App\Services\Phones\Papers::end($p, $shop, 'repair_terms');
        return response($p->out(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="repair-booking-'.$id.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function labels(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['repairs' => 'required|string|max:4000', 'copies' => 'nullable|integer|min:1|max:5', 'layout' => 'required|string|max:40']);
        $layout = RaLabels::layouts($shop)[$d['layout']] ?? T::no('Choose a label size.', 'layout');
        $labels = [];
        foreach (PhoneRepairs::tickets($shop, $this->ids($branches))->whereIn('r.id', array_slice(array_filter(array_map('intval', explode(',', $d['repairs']))), 0, 200))->orderBy('r.id')->get() as $t) for ($i = 0; $i < (int) ($d['copies'] ?? 1); $i++) {
            $code = PhoneRepairs::code((int) $t->id);
            $labels[] = ['title' => trim($t->device_brand.' '.$t->device_model), 'line' => mb_substr(implode(' · ', array_filter([$t->customer, $t->fault])), 0, 70), 'price' => null, 'code' => $code, 'svg' => RaCode128::svg($code)];
        }
        abort_unless($labels, 404);
        return response()->view('ra.labels.print', ['labels' => $labels, 'layout' => $layout, 'layoutKey' => $d['layout']])->header('Cache-Control', 'no-store, private');
    }

    // ---------------------------------------------------------------- scanning

    public function scan(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $q = T::clean($r->validate(['q' => 'nullable|string|max:200'])['q'] ?? '', 200);
        if ($q !== '' && ($t = PhoneRepairs::find($shop, $this->ids($branches), $q))) return redirect()->route('ra.repairs.show', $t->id);
        return view('ra.phones.repair_scan', ['q' => $q]);
    }

    public function handover(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $add = (int) ($r->validate(['add' => 'nullable|integer'])['add'] ?? 0);
        return view('ra.phones.repair_handover', ['add' => $add ? PhoneRepairs::code($add) : '', 'key' => (string) Str::uuid(), 'banks' => Accounts::banks($shop), 'first' => PhoneRules::shop($shop)['pay']]);
    }

    public function handoverFind(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['q' => 'nullable|string|max:200', 'customer' => 'nullable|integer']);
        $rows = collect(); $why = null;
        if ($d['customer'] ?? 0) $rows = DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $this->ids($branches))->where('ra_customer_id', $d['customer'])->whereIn('status', ['ready', 'completed'])->orderBy('id')->limit(PhoneRepairs::MAX)->get()->reject(fn ($t) => PhoneRepairs::problem($t));
        elseif ($t = PhoneRepairs::find($shop, $this->ids($branches), (string) ($d['q'] ?? ''))) { $why = PhoneRepairs::problem($t); if (!$why) $rows = collect([$t]); }
        else $why = 'No repair has this number or IMEI.';
        return response()->json(['rows' => $rows->map(fn ($t) => PhoneRepairs::row($t))->values(), 'why' => $why]);
    }

    public function handoverSave(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['items' => 'required|array|min:1|max:'.PhoneRepairs::MAX, 'items.*.id' => 'required|integer|distinct', 'items.*.charge' => 'nullable|string|max:12', 'items.*.outcome' => 'nullable|in:'.implode(',', array_keys(PhoneRepairs::OUTCOMES)), 'receiver' => 'required|string|max:160', 'method' => 'required|in:'.implode(',', array_keys(PhoneRepairs::WAYS)), 'checked' => 'accepted', 'note' => 'nullable|string|max:500',
            'extra' => 'nullable|string|max:12', 'extra_name' => 'nullable|string|max:100', 'pay' => 'nullable|in:cash,card,bank,split,account', 'cash' => 'nullable|string|max:12', 'card' => 'nullable|string|max:12', 'bank' => 'nullable|string|max:12', 'bank_account_id' => 'nullable|integer', 'back_by' => 'nullable|in:cash,card,bank', 'expect' => 'required|integer|min:0', 'expect_back' => 'required|integer|min:0', 'request_key' => 'required|uuid'],
            ['checked.accepted' => 'Tick that you checked who is collecting.', 'receiver.required' => 'Type who is collecting.']);
        $h = PhoneRepairs::handOver($r->user(), $shop, $this->ids($branches), $d);
        $r->session()->flash('message', $h->devices.($h->devices === 1 ? ' repair' : ' repairs').' handed over to '.$h->receiver.'.'.($h->back_pence ? ' '.T::money((int) $h->back_pence).' given back.' : ''));
        return response()->json(['url' => $h->ra_sale_id ? route('ra.sales.show', $h->ra_sale_id) : route('ra.phones.repairs.handover')]);
    }

    // ---------------------------------------------------------------- lists

    public function index(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $open = ($r->validate(['show' => 'nullable|in:pending,all'])['show'] ?? 'pending') !== 'all';
        $rows = PhoneRepairs::tickets($shop, $this->ids($branches))->when($open, fn ($q) => $q->whereNotIn('r.status', ['collected', 'cancelled']))->orderByDesc('r.id')->limit(PhoneList::MAX)->get();
        $cols = ['id' => ['Repair'], 'at' => ['Booked in', 'time'], 'customer' => ['Customer'], 'phone' => ['Contact'], 'item' => ['Device'], 'fault' => ['Fault']] + ($open ? ['due' => ['Ready by', 'day']] : []) + ['cost' => ['Charge', 'money']] + ($open ? [] : ['repaired' => ['Repaired', 'day']]) + ['status' => ['Status'], 'by' => ['Repairer']] + ($open ? [] : ['handed' => ['Handed over', 'day']]);
        $list = PhoneList::show($r, $open ? 'repairs-pending' : 'repairs', $cols, $rows->map(fn ($t) => ['id' => PhoneRepairs::code((int) $t->id), 'at' => $t->created_at, 'customer' => $t->customer, 'phone' => $t->phone, 'item' => trim($t->device_brand.' '.$t->device_model), 'fault' => Str::limit($t->fault, 80), 'due' => $t->due_date, 'cost' => (int) $t->quote_pence, 'repaired' => $t->repaired_at, 'status' => PhoneRepairs::status($t->status).($t->outcome === 'not_repaired' ? ', not repaired' : ''), 'by' => $t->repairer, 'handed' => $t->handed_at,
            '_small' => ['item' => $t->imei_serial], '_to' => ['id' => $u = route('ra.repairs.show', $t->id)], '_do' => array_values(array_filter([['Open', $u, 'eye', []], $t->booking ? ['Open the whole booking', route('ra.phones.repairs.booking', $t->booking), 'sheet', []] : null, in_array($t->status, ['collected', 'cancelled'], true) ? null : ['Hand over', route('ra.phones.repairs.handover', ['add' => $t->id]), 'send', []]]))]),
            ['keep' => ['show' => $open ? '' : 'all'], 'sum' => ['cost'], 'empty' => $open ? 'No repairs waiting.' : 'No repairs yet.']);
        return is_array($list) ? view('ra.phones.repairs', $list + ['title' => $open ? 'Repairs pending' : 'All repairs', 'sub' => $open ? 'Everything still in the shop.' : 'Every repair ticket, handed over or not.']) : $list;
    }

    public function bookings(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $books = DB::table('ra_phone_repair_bookings as b')->leftJoin('ra_customers as c', 'c.id', '=', 'b.ra_customer_id')->where('b.ra_shop_id', $shop)->whereIn('b.ra_branch_id', $this->ids($branches))->orderByDesc('b.id')->limit(5000)->get(['b.*', 'c.name as customer', 'c.phone']);
        $all = PhoneRepairs::tickets($shop, $this->ids($branches))->whereNotNull('x.ra_phone_repair_booking_id')->get();
        $paid = PhoneRepairs::paid($all); $by = $all->groupBy('booking');
        $list = PhoneList::show($r, 'repair-bookings', ['id' => ['Booking'], 'at' => ['Booked in', 'time'], 'customer' => ['Customer'], 'phone' => ['Contact'], 'items' => ['Devices', 'num'], 'status' => ['Status'], 'cost' => ['Charge', 'money'], 'paid' => ['Paid', 'money'], 'left' => ['Left to pay', 'money'], 'outcome' => ['Outcome']], $books->map(function ($b) use ($by, $paid) {
            $t = $by->get($b->id, collect()); $gone = $t->where('status', 'collected')->count(); $ready = $t->whereIn('status', ['ready', 'completed'])->count(); $cost = (int) $t->where('status', '!=', 'cancelled')->sum('quote_pence'); $got = (int) $t->sum(fn ($x) => $paid[$x->id] ?? 0);
            return ['id' => $b->id, 'at' => $b->created_at, 'customer' => $b->customer, 'phone' => $b->phone, 'items' => $t->count(), 'status' => $gone === $t->count() ? 'Handed over' : ($gone ? $gone.' of '.$t->count().' handed over' : ($ready ? $ready.' of '.$t->count().' ready' : 'In the shop')), 'cost' => $cost, 'paid' => $got, 'left' => max(0, $cost - $got),
                'outcome' => implode(', ', array_filter([($n = $t->where('outcome', 'repaired')->count()) ? "$n repaired" : '', ($n = $t->where('outcome', 'not_repaired')->count()) ? "$n not repaired" : ''])), '_to' => ['id' => $u = route('ra.phones.repairs.booking', $b->id)], '_do' => [['Open', $u, 'eye', []], ['Print on A4', route('ra.phones.repairs.paper', $b->id), 'page', ['new' => 1]]]];
        }), ['sum' => ['items', 'cost', 'paid', 'left'], 'empty' => 'No bookings with more than one device yet. Use "Book in".']);
        return is_array($list) ? view('ra.phones.repairs', $list + ['title' => 'Repairs by customer', 'sub' => 'One line for each booking.']) : $list;
    }

    // ---------------------------------------------------------------- reports

    /** @return array{0: string, 1: string, 2: CarbonImmutable, 3: CarbonImmutable} UK days, the last one included */
    private function days(Request $r): array
    {
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $to = $d['to'] ?? now('Europe/London')->format('Y-m-d'); $from = min($d['from'] ?? $to, $to);
        return [$from, $to, CarbonImmutable::parse($from, 'Europe/London')->utc(), CarbonImmutable::parse($to, 'Europe/London')->addDay()->utc()];
    }

    public function report(Request $r, string $kind)
    {
        [$shop, $branches] = $this->who($r);
        abort_unless(PhoneRules::may($r->user(), 'reports'), 403, 'The shop owner has not given you this. It is under Phone settings.');
        [$from, $to, $a, $b] = $this->days($r);
        $q = fn () => PhoneRepairs::tickets($shop, $this->ids($branches));
        $keep = ['from' => $from, 'to' => $to]; $choices = [];
        $in = fn (?string $at) => $at && $at >= $a->format('Y-m-d H:i:s') && $at < $b->format('Y-m-d H:i:s');
        if ($kind === 'handed') {
            $rows = $q()->where('h.created_at', '>=', $a)->where('h.created_at', '<', $b)->orderBy('c.name')->orderBy('h.created_at')->limit(PhoneList::MAX)->get();
            $paid = PhoneRepairs::paid($rows);
            $cols = ['customer' => ['Customer'], 'id' => ['Repair'], 'at' => ['Booked in', 'day'], 'item' => ['Device'], 'fault' => ['Fault'], 'outcome' => ['Outcome'], 'cost' => ['Charge', 'money'], 'paid' => ['On a receipt', 'money'], 'handed' => ['Handed over', 'time'], 'to' => ['To']];
            $data = $rows->map(fn ($t) => ['customer' => $t->customer, 'id' => PhoneRepairs::code((int) $t->id), 'at' => $t->created_at, 'item' => trim($t->device_brand.' '.$t->device_model), 'fault' => Str::limit($t->fault, 80), 'outcome' => PhoneRepairs::OUTCOMES[$t->outcome] ?? '', 'cost' => (int) $t->quote_pence, 'paid' => $paid[$t->id] ?? 0, 'handed' => $t->handed_at, 'to' => $t->receiver_name, '_small' => ['item' => $t->imei_serial], '_to' => ['id' => route('ra.repairs.show', $t->id)]]);
            $more = ['sum' => ['cost', 'paid'], 'empty' => 'Nothing was handed over on these days.'];
            $by = $rows->groupBy('customer')->map(fn ($g) => [$g->count(), (int) $g->sum('quote_pence')]);
        } elseif ($kind === 'days') {
            $rows = $q()->where(fn ($w) => $w->where('r.created_at', '>=', $a)->orWhere('h.created_at', '>=', $a)->orWhere('r.updated_at', '>=', $a))->get();
            $day = fn (string $at) => CarbonImmutable::parse($at, 'UTC')->setTimezone('Europe/London')->format('Y-m-d'); $out = [];
            foreach ($rows as $t) foreach (['in' => $t->created_at, 'fixed' => $t->repaired_at, 'handed' => $t->handed_at] as $k => $at) if ($in($at)) { $out[$n = $day($at)] ??= ['day' => $n, 'in' => 0, 'booked' => 0, 'fixed' => 0, 'handed' => 0, 'cost' => 0]; $out[$n][$k]++; if ($k === 'in') $out[$n]['booked'] += (int) $t->quote_pence; if ($k === 'handed') $out[$n]['cost'] += (int) $t->quote_pence; }
            if (\App\Services\Phones\OldWords::for($r->user())) {
                $summary = [];
                foreach (['Booked' => 'created_at', 'Repaired' => 'repaired_at', 'Handed over' => 'handed_at'] as $label => $key) {
                    $group = $rows->filter(fn ($ticket) => $in($ticket->$key));
                    $summary[$label] = [$group->count(), $group->sum('quote_pence')];
                }
            }
            krsort($out); $data = array_values($out);
            $cols = ['day' => ['Day', 'day'], 'in' => ['Booked in', 'num'], 'booked' => ['Booked in, charges', 'money'], 'fixed' => ['Repaired', 'num'], 'handed' => ['Handed over', 'num'], 'cost' => ['Handed over, charges', 'money']];
            $more = ['sum' => ['in', 'booked', 'fixed', 'handed', 'cost'], 'empty' => 'No repairs on these days.'];
        } else {
            $of = $r->validate(['of' => 'nullable|in:in,fixed,handed'])['of'] ?? 'in';
            $rows = $q()->where(fn ($w) => $w->where('r.created_at', '>=', $a)->orWhere('h.created_at', '>=', $a)->orWhere('r.updated_at', '>=', $a))->get()->filter(fn ($t) => $in(['in' => $t->created_at, 'fixed' => $t->repaired_at, 'handed' => $t->handed_at][$of]));
            $paid = PhoneRepairs::paid($rows);
            if ($kind === 'people') {
                $data = $rows->groupBy(fn ($t) => (int) $t->assigned_to)->map(fn ($g) => ['who' => $g->first()->repairer ?: 'Nobody chosen', 'n' => $g->count(), 'good' => $g->where('outcome', 'repaired')->count(), 'bad' => $g->where('outcome', 'not_repaired')->count(), 'here' => $g->whereNotIn('status', ['collected', 'cancelled'])->count(), 'cost' => (int) $g->where('status', '!=', 'cancelled')->sum('quote_pence'), 'paid' => (int) $g->sum(fn ($t) => $paid[$t->id] ?? 0)])->sortByDesc('n')->values();
                $cols = ['who' => ['Technician'], 'n' => ['Devices', 'num'], 'good' => ['Repaired', 'num'], 'bad' => ['Not repaired', 'num'], 'here' => ['Still here', 'num'], 'cost' => ['Charges', 'money'], 'paid' => ['On a receipt', 'money']];
            } else {
            $data = $rows->groupBy('ra_customer_id')->map(fn ($g) => ['customer' => $g[array_key_first($g->all())]->customer, 'phone' => $g->first()->phone, 'n' => $g->count(), 'good' => $g->where('outcome', 'repaired')->count(), 'bad' => $g->where('outcome', 'not_repaired')->count(), 'here' => $g->whereNotIn('status', ['collected', 'cancelled'])->count(), 'cost' => (int) $g->where('status', '!=', 'cancelled')->sum('quote_pence'), 'paid' => (int) $g->sum(fn ($t) => $paid[$t->id] ?? 0)])->sortByDesc('n')->values();
            $cols = ['customer' => ['Customer'], 'phone' => ['Contact'], 'n' => ['Devices', 'num'], 'good' => ['Repaired', 'num'], 'bad' => ['Not repaired', 'num'], 'here' => ['Still here', 'num'], 'cost' => ['Charges', 'money'], 'paid' => ['On a receipt', 'money']];
            }
            $choices = ['of' => ['Count by', ['in' => 'Day booked in', 'fixed' => 'Day repaired', 'handed' => 'Day handed over'], $of]];
            $more = ['sum' => ['n', 'good', 'bad', 'here', 'cost', 'paid'], 'empty' => 'No repairs on these days.'];
        }
        $list = PhoneList::show($r, 'repairs-'.$kind, $cols, $data, ['keep' => $keep, 'choices' => $choices] + $more);
        return is_array($list) ? view('ra.phones.repair_report', $list + ['summary' => $summary ?? [], 'kind' => $kind, 'from' => $from, 'to' => $to, 'by' => $by ?? collect()]) : $list;
    }
}
