<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Currency, OldActivity, OldWords, PhoneList, PhoneMoves, PhoneNames, PhoneReports, PhoneRules, PhoneReturns, PhoneSheet, PhoneStock, PhoneTrade as T, ReturnPaper};
use App\Services\RaPriceLists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Where phones are, moving them, sending them back, the stock list for buyers, reordering and the activity report. Owners and managers. */
class RaPhonePlacesController extends RaPhoneTradeController
{
    private function ids($branches): array
    {
        return $branches->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    private function key(Request $r): string
    {
        return $r->validate(['request_key' => 'required|uuid'])['request_key'];
    }

    // ---------------------------------------------------------------- moving

    public function moveForm(Request $r)
    {
        [$shop] = $this->who($r);
        $known = fn (string $c) => DB::table('ra_phone_products')->where('ra_shop_id', $shop)->whereNotNull($c)->distinct()->orderBy($c)->limit(400)->pluck($c);
        return view('ra.phones.move', ['imeis' => implode("\n", array_slice(PhoneStock::serials((string) $r->query('imeis')), 0, 200)), 'to' => isset((PhoneMoves::PLACES + PhoneNames::places($shop))[(string) $r->query('to')]) ? $r->query('to') : '', 'own' => PhoneNames::places($shop), 'grades' => PhoneNames::offer($shop, 'grade', $known('grade')), 'colours' => $known('colour'),
            'staff' => DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'ra_role'])]);
    }

    public function move(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['imeis' => 'required|string|max:20000', 'to' => 'nullable|in:'.implode(',', array_keys(PhoneMoves::PLACES + PhoneNames::places($shop))), 'technician_id' => 'nullable|integer', 'grade' => 'nullable|string|max:80', 'colour' => 'nullable|string|max:80', 'cost' => 'nullable|string|max:20', 'what' => 'nullable|string|max:120',
            'info' => 'nullable|string|max:300', 'note' => 'nullable|string|max:250', 'result' => 'nullable|in:'.implode(',', PhoneMoves::RESULTS), 'notes' => 'nullable|array|max:500', 'notes.*' => 'nullable|string|max:200'], ['imeis.required' => 'Scan or type at least one IMEI.']);
        [$n, $other] = PhoneMoves::move($shop, $this->ids($branches), (int) $r->user()->id, PhoneStock::serials($d['imeis']), ['pence' => T::pence($d['cost'] ?? '', 'the cost', 'cost')] + $d);
        $say = array_filter([$n ? $n.($n === 1 ? ' phone' : ' phones').' moved to '.(PhoneNames::places($shop)[$d['to']] ?? PhoneMoves::name($d['to'])) : null, $other ? $other.($other === 1 ? ' phone' : ' phones').' changed' : null]);
        return redirect()->route('ra.phones.move')->with('message', $say ? implode(', ', $say).'.' : 'They were already there. Nothing changed.');
    }

    public function moves(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $places = PhoneMoves::PLACES + PhoneNames::places($shop);
        if (in_array($r->query('view'), ['pending', 'completed'], true)) {
            abort_unless(OldWords::for($r->user()), 404);
            $pending = $r->query('view') === 'pending';
            $q = PhoneMoves::log($shop, $this->ids($branches), [])->where('u.ra_shop_id', $shop)->where('p.ra_shop_id', $shop)
                ->where($pending ? 'e.now' : 'e.was', PhoneMoves::PLACES['technician']);
            if ($pending) {
                $q->where('u.status', 'technician')->whereNotExists(fn ($next) => $next->from('ra_unit_events as later')
                    ->whereColumn('later.ra_serial_unit_id', 'u.id')->where('later.ra_shop_id', $shop)
                    ->where('later.kind', 'move')->whereColumn('later.id', '>', 'e.id'));
            } else {
                $q->where('e.now', '<>', PhoneMoves::PLACES['technician']);
            }
            $events = $q->orderByDesc('e.id')->limit(PhoneList::MAX)->get(['e.id', 'e.created_at', 'u.serial', 'e.now', 'e.note', 'w.name as person']);
            $cols = ['id' => ['Event ID'], 'date' => ['Date', 'time'], 'imei' => ['IMEI'], 'location' => ['Destination'], 'note' => ['Note'], 'by' => ['Moved by']];
            $list = PhoneList::show($r, 'technician-movements', $cols, $events->map(fn ($x) => ['id' => $x->id,
                'date' => $x->created_at, 'imei' => $x->serial, 'location' => $x->now, 'note' => $x->note, 'by' => $x->person,
                '_to' => ['imei' => route('ra.phones.find', ['q' => $x->serial])]]), ['keep' => ['view' => $r->query('view')]]);
            return is_array($list) ? view('ra.phones.matched_list', $list + [
                'title' => $pending ? 'Phones with technicians' : 'Returned by technicians',
                'description' => $pending ? 'Latest recorded move for each phone still with a technician.' : 'One line per phone leaving a technician. A move does not confirm a successful repair.']) : $list;
        }
        if ($r->query('view') === 'batches') {
            abort_unless(OldWords::for($r->user()), 404);
            abort_unless($r->user()->ra_role === 'owner', 403);
            abort_if(DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNotIn('id', $this->ids($branches))->exists(), 403);
            $dates = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'until' => 'nullable|date_format:Y-m-d']);
            $log = DB::table('ra_audit_logs as a')
                ->leftJoin('users as w', fn ($j) => $j->on('w.id', '=', 'a.actor_id')->where('w.ra_shop_id', $shop))
                ->where('a.ra_shop_id', $shop)->where('a.action', 'phones.moved')
                ->when($dates['from'] ?? null, fn ($q, $date) => $q->where('a.created_at', '>=', PhoneMoves::day($date)))
                ->when($dates['until'] ?? null, fn ($q, $date) => $q->where('a.created_at', '<', PhoneMoves::day($date, 1)))
                ->orderByDesc('a.id')->limit(PhoneList::MAX)->get(['a.id', 'a.created_at', 'a.details', 'w.name']);
            $data = $log->map(function ($row) {
                $details = json_decode((string) $row->details, true);
                $moved = $details['moved'] ?? null;
                return ['id' => $row->id, 'at' => $row->created_at, 'by' => $row->name ?? 'Unavailable',
                    'moved' => is_int($moved) && $moved >= 0 ? $moved : 'Unavailable'];
            });
            $list = PhoneList::show($r, 'movement-batches', ['id' => ['Audit ID'], 'at' => ['When', 'time'],
                'by' => ['By'], 'moved' => ['Total items moved']], $data, ['keep' => ['view' => 'batches'],
                'choices' => ['from' => ['From', 'date', $dates['from'] ?? ''], 'until' => ['Until', 'date', $dates['until'] ?? '']]]);
            return is_array($list) ? view('ra.phones.matched_list', $list + ['title' => 'Movement operations',
                'description' => 'Shop-wide updates from the move form. Zero means the update did not move any devices. Individual events have separate IDs.']) : $list;
        }
        $d = $r->validate(['view' => 'nullable|in:day,model,place,tech', 'to' => 'nullable|in:'.implode(',', array_keys($places)), 'from' => 'nullable|date_format:Y-m-d', 'until' => 'nullable|date_format:Y-m-d']);
        $q = PhoneMoves::log($shop, $this->ids($branches), $d)->where('u.ra_shop_id', $shop)->where('p.ra_shop_id', $shop);
        $detail = OldWords::for($r->user()) && ($d['view'] ?? '') === 'model';
        if ($detail) $q->leftJoin('ra_phone_products as k', fn ($join) => $join->on('k.ra_product_id', '=', 'p.id')->where('k.ra_shop_id', $shop));
        $rows = (clone $q)->orderByDesc('e.id')->limit(PhoneList::MAX)->get(['e.id', 'e.created_at', 'e.was', 'e.now', 'e.note', 'u.serial', 'p.name', 'w.name as person', ...($detail ? ['k.capacity', 'k.colour', 'k.grade'] : [])]);
        $view = $d['view'] ?? '';
        $choices = ['view' => ['Show', ['' => 'Every move', 'day' => 'Count by day', 'model' => 'Count by day and model', 'place' => 'Count by place', 'tech' => 'Count by technician'], $view], 'to' => ['Moved to', ['' => 'Anywhere'] + $places, $d['to'] ?? ''], 'from' => ['From', 'date', $d['from'] ?? ''], 'until' => ['Until', 'date', $d['until'] ?? '']];
        if ($view === 'tech') {
            unset($choices['to']);
            $list = PhoneList::show($r, 'moves-by-technician', ['name' => ['Technician'], 'given' => ['Given to them', 'num'], 'back' => ['Came back', 'num']] + collect(PhoneMoves::RESULTS)->mapWithKeys(fn ($x) => [$x => [$x, 'num']])->all(), PhoneMoves::technicians($shop, $this->ids($branches), $d), ['choices' => $choices, 'sum' => ['given', 'back', ...PhoneMoves::RESULTS], 'empty' => 'No phones went to a technician.']);
            if (!is_array($list)) return $list;
            if (OldWords::for($r->user())) {
                $list['pendingNow'] = DB::table('ra_serial_units as u')
                    ->leftJoin('ra_unit_details as i', fn ($j) => $j->on('i.ra_serial_unit_id', '=', 'u.id')->where('i.ra_shop_id', $shop))
                    ->leftJoin('users as w', fn ($j) => $j->on('w.id', '=', 'i.technician_id')->where('w.ra_shop_id', $shop))
                    ->where('u.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $this->ids($branches))->where('u.status', 'technician')
                    ->groupBy('w.id', 'w.name')->orderBy('w.name')->get(['w.id', 'w.name', DB::raw('COUNT(*) as units')]);
            }
            return view('ra.phones.moves', $list + ['totals' => collect()]);
        }
        if ($view === 'place') {
            $n = []; foreach ($rows as $m) { $n[$m->now]['in'] = ($n[$m->now]['in'] ?? 0) + 1; $n[$m->was]['out'] = ($n[$m->was]['out'] ?? 0) + 1; }
            $list = PhoneList::show($r, 'moves-by-place', ['name' => ['Place'], 'in' => ['Moved in', 'num'], 'out' => ['Moved out', 'num']], collect($n)->map(fn ($x, $p) => ['name' => (string) $p, 'in' => $x['in'] ?? 0, 'out' => $x['out'] ?? 0])->sortByDesc('in')->values(), ['choices' => $choices, 'sum' => ['in', 'out'], 'empty' => 'No moves yet.']);
            return is_array($list) ? view('ra.phones.moves', $list + ['totals' => collect()]) : $list;
        }
        if ($view !== '') {
            $day = fn ($m) => \Carbon\CarbonImmutable::parse($m->created_at, 'UTC')->setTimezone('Europe/London')->format('Y-m-d');
            $rows = $rows->groupBy(fn ($m) => implode('|', [$day($m), $view === 'model' ? $m->name : '', $m->was, $m->now, ...($detail ? [$m->capacity, $m->colour, $m->grade] : [])]))->map(fn ($g) => ($detail ? ['capacity' => $g[0]->capacity, 'colour' => $g[0]->colour, 'grade' => $g[0]->grade] : []) + ['on' => $day($g[0]), 'name' => $g[0]->name, 'was' => $g[0]->was, 'now' => $g[0]->now, 'n' => $g->count()])->values();
            $list = PhoneList::show($r, 'moves-by-'.$view, ['on' => ['Date', 'day']] + ($view === 'model' ? ['name' => ['Item']] : []) + ($detail ? ['capacity' => ['Capacity'], 'colour' => ['Colour'], 'grade' => ['Grade']] : []) + ['was' => ['From'], 'now' => ['To'], 'n' => ['Phones', 'num']], $rows,
                ['choices' => $choices, 'sum' => ['n'], 'empty' => 'No moves yet.']);
            return is_array($list) ? view('ra.phones.moves', $list + ['totals' => collect()]) : $list;
        }
        $matched = OldWords::for($r->user());
        $list = PhoneList::show($r, 'phone-moves', ($matched ? ['id' => ['Event ID'], 'units' => ['Items per event', 'num']] : []) + ['at' => ['Date', 'time'], 'serial' => ['IMEI'], 'name' => ['Item'], 'was' => ['From'], 'now' => ['To'], 'note' => ['Note'], 'person' => ['By']],
            $rows->map(fn ($m) => ['id' => (string) $m->id, 'units' => 1,
                '_do' => $matched ? [['View IMEI history', route('ra.phones.find', ['q' => $m->serial]), 'eye', []]] : [], 'at' => $m->created_at, 'serial' => $m->serial, 'name' => $m->name, 'was' => $m->was, 'now' => $m->now, 'note' => $m->note, 'person' => $m->person, '_to' => ['serial' => route('ra.phones.find', ['q' => $m->serial])]]),
            ['choices' => $choices, 'empty' => 'No moves yet.']);
        return is_array($list) ? view('ra.phones.moves', $list + ['operations' => $matched && $r->user()->ra_role === 'owner'
            && !DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNotIn('id', $this->ids($branches))->exists(),
            'totals' => (clone $q)->groupBy('e.was', 'e.now')->orderByRaw('COUNT(*) DESC')->limit(20)->selectRaw('e.was, e.now, COUNT(*) as n')->get()]) : $list;
    }

    // ---------------------------------------------------------------- deliveries that take several goes

    private function own(Request $r, int $id): array
    {
        [$shop, $branches] = $this->who($r);
        return [$shop, $this->ids($branches), $this->batch($r, $shop, $branches, $id)];
    }

    public function deliverySave(Request $r, int $id)
    {
        [$shop, $ids, $b] = $this->own($r, $id);
        $d = $r->validate(['supplier_id' => 'nullable|integer', 'new_supplier' => 'nullable|string|max:180', 'reference' => 'nullable|string|max:100', 'received_on' => 'required|date_format:Y-m-d|before_or_equal:'.now('Europe/London')->format('Y-m-d').'|after:2010-01-01', 'note' => 'nullable|string|max:500', 'expected' => 'nullable|integer|min:1|max:100000', 'other' => 'nullable|integer|min:0|max:100000']);
        DB::transaction(function () use ($r, $shop, $id, $d) {
            $b = DB::table('ra_phone_batches')->where('id', $id)->lockForUpdate()->first();
            $new = ['ra_po_supplier_id' => PhoneStock::supplier($shop, (int) ($d['supplier_id'] ?? 0) ?: null, $d['new_supplier'] ?? null), 'reference' => T::clean($d['reference'] ?? '', 100) ?: null, 'received_on' => $d['received_on']];
            $was = ['ra_po_supplier_id' => $b->ra_po_supplier_id === null ? null : (int) $b->ra_po_supplier_id, 'reference' => $b->reference, 'received_on' => substr((string) $b->received_on, 0, 10)];
            $units = DB::table('ra_unit_details')->where('ra_shop_id', $shop)->where('ra_phone_batch_id', $id);
            if ($new !== $was) {
                if (DB::table('ra_margin_evidence')->where('ra_shop_id', $shop)->where('notes', 'like', "Delivery $id%")->where('eligibility_status', '!=', 'rejected')->whereIn('serial', DB::table('ra_serial_units')->whereIn('id', (clone $units)->select('ra_serial_unit_id'))->select('serial'))->exists())
                    T::no('This delivery has margin VAT records with its supplier, invoice number and date, so those stay as they are.', 'received_on');
                if ($new['ra_po_supplier_id'] !== $was['ra_po_supplier_id'] && DB::table('ra_phone_return_units as x')->join('ra_phone_returns as t', 't.id', '=', 'x.ra_phone_return_id')->where('t.kind', 'supplier')->whereIn('x.ra_serial_unit_id', (clone $units)->select('ra_serial_unit_id'))->exists())
                    T::no('Some of these phones were already returned to that supplier, so the supplier stays.', 'supplier_id');
                (clone $units)->update(['ra_po_supplier_id' => $new['ra_po_supplier_id'], 'received_on' => $new['received_on'], 'updated_at' => now()]);
            }
            $expected = (int) ($d['expected'] ?? 0) ?: null;
            DB::table('ra_phone_batches')->where('id', $id)->update($new + ['note' => T::clean($d['note'] ?? '', 500) ?: null, 'expected_count' => $expected, 'finished' => $expected && $expected > $b->unit_count ? ((int) $b->expected_count === $expected ? $b->finished : false) : ($expected ? true : $b->finished), 'updated_at' => now()]);
            // Accessories that went into stock with a trade-in keep their own count.
            if (array_key_exists('other', $d) && \App\Services\Phones\Accounts::more() && !DB::table('ra_phone_batch_items')->where('ra_phone_batch_id', $id)->exists()) DB::table('ra_phone_batches')->where('id', $id)->update(['other_count' => (int) $d['other'] ?: null]);
            T::audit($shop, (int) $r->user()->id, 'phones.delivery_changed', ['delivery' => $id, 'was' => $was, 'now' => $new, 'expected' => $expected]);
        }, 3);
        return redirect()->route('ra.phones.delivery', $id)->with('message', 'Delivery saved.');
    }

    public function deliveryState(Request $r, int $id)
    {
        [$shop, , $b] = $this->own($r, $id);
        $on = $r->validate(['finished' => 'required|boolean'])['finished'];
        DB::table('ra_phone_batches')->where('id', $id)->update(['finished' => (bool) $on, 'updated_at' => now()]);
        T::audit($shop, (int) $r->user()->id, 'phones.delivery_'.($on ? 'finished' : 'opened'), ['delivery' => $id, 'phones' => (int) $b->unit_count]);
        return redirect()->route('ra.phones.delivery', $id)->with('message', $on ? 'Delivery finished.' : 'Delivery is open. You can add the late phones.');
    }

    public function deliveryDelete(Request $r, int $id)
    {
        [$shop] = $this->own($r, $id);
        $n = PhoneStock::undo($shop, $id, (int) $r->user()->id);
        return redirect()->route('ra.phones.deliveries')->with('message', "Delivery $id deleted. ".$n.($n === 1 ? ' phone' : ' phones').' left your stock.');
    }

    /** One cost, such as courier, shared between the phones of a delivery that the shop still has. */
    public function deliveryCost(Request $r, int $id)
    {
        [$shop, $ids] = $this->own($r, $id);
        $d = $r->validate(['cost' => 'required|string|max:20', 'what' => 'required|string|max:120', 'request_key' => 'required|uuid'], ['what.required' => 'Say what the cost was for, such as Courier.']);
        $pence = T::pence($d['cost'], 'the cost', 'cost') ?: T::no('Type the cost.', 'cost');
        if (!\Illuminate\Support\Facades\Cache::add("ra-phones-share:$shop:".$d['request_key'], 1, 86400)) return redirect()->route('ra.phones.delivery', $id);
        $n = DB::transaction(function () use ($r, $shop, $ids, $id, $pence, $d) {
            $units = DB::table('ra_serial_units as u')->join('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->where('u.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $ids)->where('i.ra_phone_batch_id', $id)->whereIn('u.status', PhoneMoves::owned())->orderBy('u.id')->lockForUpdate()->pluck('u.id');
            if ($units->isEmpty()) T::no('None of these phones are in stock any more, so their cost stays as it was.', 'cost');
            $left = $pence;
            foreach ($units as $i => $u) { $part = intdiv($pence, $units->count()) + ($i < $pence % $units->count() ? 1 : 0); $left -= $part; if ($part) PhoneStock::cost($shop, (int) $u, (int) $r->user()->id, $part, T::clean($d['what'], 120)); }
            T::audit($shop, (int) $r->user()->id, 'phones.delivery_cost', ['delivery' => $id, 'pence' => $pence, 'phones' => $units->count()]);
            return $units->count();
        }, 3);
        return redirect()->route('ra.phones.delivery', $id)->with('message', T::money($pence).' shared between '.$n.($n === 1 ? ' phone.' : ' phones.'));
    }

    // ---------------------------------------------------------------- returns

    public function returns(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $kind = $r->validate(['kind' => 'nullable|in:customer,supplier'])['kind'] ?? '';
        $rows = DB::table('ra_phone_returns as t')->leftJoin('ra_customers as c', 'c.id', '=', 't.ra_customer_id')->leftJoin('ra_po_suppliers as s', 's.id', '=', 't.ra_po_supplier_id')->leftJoin('users as u', 'u.id', '=', 't.created_by')->where('t.ra_shop_id', $shop)->whereIn('t.ra_branch_id', $this->ids($branches))
            ->when($kind, fn ($w) => $w->where('t.kind', $kind))->orderByDesc('t.id')->limit(PhoneList::MAX)->get(['t.*', DB::raw('(SELECT MIN(x.place) FROM ra_phone_return_units x WHERE x.ra_phone_return_id = t.id) as place'), 'c.name as customer', 's.name as supplier', 's.phone as supplier_phone', 's.email as supplier_email', 'u.name as person']);
        $adjustments = [];
        if (OldWords::for($r->user()) && $kind !== '') {
            $adjustments = $kind === 'supplier'
                ? ['contact' => ['Contact'], 'goods' => ['Goods', 'money'], 'less' => ['Discount', 'money'], 'plus' => ['Extra charges', 'money']]
                : ['less' => ['Retained', 'money'], 'net' => ['Net', 'money']];
        }
        $categories = [];
        $reasons = [];
        if (OldWords::for($r->user()) && $kind === 'customer') {
            $categories = ['category' => ['Return reason category'], 'refund' => ['Refund method']];
            $reasons = \App\Services\Phones\MatchedRecords::reasons($shop, $rows);
        }
        $list = PhoneList::show($r, 'phone-returns', $adjustments + $categories + ['id' => ['Return'], 'on' => ['Date', 'day'], 'who' => ['From or to'], 'units' => ['Phones', 'num'], 'other' => ['Accessories', 'num'], 'pence' => ['Amount', 'money'], 'place' => ['Went to'], 'reason' => ['Reason'], 'person' => ['User']],
            $rows->map(fn ($t) => [
                'category' => $reasons[$t->id] ?? 'Unavailable',
                'refund' => PhoneReturns::MONEY[$t->money] ?? 'Unavailable',
                'contact' => $t->supplier_phone ?: $t->supplier_email,
                'goods' => $t->pence + ($t->less_pence ?? 0) - ($t->plus_pence ?? 0),
                'less' => $t->kind === 'supplier' ? ($t->less_pence ?? 0) : ($t->kept_pence ?? 0),
                'plus' => $t->plus_pence ?? 0, 'net' => $t->pence - ($t->kept_pence ?? 0),
                'id' => $t->id, 'on' => $t->returned_on, 'who' => $t->kind === 'supplier' ? 'To '.$t->supplier : 'From '.($t->customer ?? 'customers'), 'units' => $t->unit_count, 'other' => $t->other_count ?? null, 'pence' => (int) $t->pence, 'place' => $t->kind === 'supplier' ? 'Supplier' : ($t->place || $t->unit_count ? PhoneMoves::name($t->place ?? 'in_stock') : ''), 'reason' => $t->reason, 'person' => $t->person,
                '_to' => ['id' => $u = route('ra.phones.returned', $t->id)], '_do' => [['View', $u, 'eye', []], ['Print on A4', $u.'?print=1', 'page', ['new' => 1]]]]), ['keep' => ['kind' => $kind], 'sum' => ['units', 'pence', ...array_keys(array_diff_key($adjustments, ['contact' => true]))], 'empty' => 'No returns yet.']);
        return is_array($list) ? view('ra.phones.returns', $list + ['kind' => $kind]) : $list;
    }

    public function returned(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $t = DB::table('ra_phone_returns as t')->leftJoin('ra_customers as c', 'c.id', '=', 't.ra_customer_id')->leftJoin('ra_po_suppliers as s', 's.id', '=', 't.ra_po_supplier_id')->leftJoin('users as u', 'u.id', '=', 't.created_by')->where('t.ra_shop_id', $shop)->whereIn('t.ra_branch_id', $this->ids($branches))->where('t.id', $id)->first(['t.*', 'c.name as customer', 's.name as supplier', 'u.name as person']) ?? abort(404);
        $units = DB::table('ra_phone_return_units as x')->join('ra_serial_units as u', 'u.id', '=', 'x.ra_serial_unit_id')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->where('x.ra_phone_return_id', $id)->orderBy('x.id')->get(['x.*', 'u.serial', 'p.name', DB::raw('(SELECT e.sale_type FROM ra_sale_extras e WHERE e.ra_sale_id = x.ra_sale_id) as sale_type')]);
        $who = \App\Services\Phones\ReturnPaper::who($shop, $t);
        return view('ra.phones.returned', ['items' => ReturnPaper::items($id), 'who' => $who, 't' => $t, 'units' => $units, 'shopName' => DB::table('ra_shops')->where('id', $shop)->value('name')]);
    }

    public function returnPdf(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        return \App\Services\Phones\ReturnPaper::file(\App\Services\Phones\ReturnPaper::find($shop, $id, $this->ids($branches)));
    }

    public function returnEmail(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $t = \App\Services\Phones\ReturnPaper::find($shop, $id, $this->ids($branches));
        $d = $r->validate(['to' => 'required|email|max:190', 'words' => 'required|string|max:2000', 'request_key' => 'required|uuid']);
        return \App\Services\Phones\ReturnPaper::email($r->user(), $t, $d['to'], $d['words'], $d['request_key']) ? back()->with('message', 'Return emailed to '.$d['to'].'.') : back()->withErrors(['to' => 'The email could not be sent. Check the address and try again.']);
    }

    public function returnWhatsapp(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $t = \App\Services\Phones\ReturnPaper::find($shop, $id, $this->ids($branches));
        return redirect()->away(\App\Services\Phones\ReturnPaper::whatsapp($r->user(), $t, $r->validate(['phone' => 'required|string|max:30'])['phone']));
    }

    /** The link in a WhatsApp message. Signed, so only someone who was sent it can open it, for 60 days. */
    public function returnLink(Request $r, int $id)
    {
        abort_unless(\Illuminate\Support\Facades\URL::hasValidSignature($r), 404);
        $t = DB::table('ra_phone_returns')->where('id', $id)->first();
        abort_unless($t && T::shop((int) $t->ra_shop_id), 404);
        return \App\Services\Phones\ReturnPaper::file(\App\Services\Phones\ReturnPaper::find((int) $t->ra_shop_id, $id));
    }

    public function returnForm(Request $r, string $kind)
    {
        [$shop, $branches] = $this->who($r);
        if ($kind === 'supplier' && $r->query('single') === '1') {
            abort_unless(OldWords::for($r->user()), 404);
            if (!$r->has('serial')) return view('ra.phones.single_return');
            $serial = $r->validate(['serial' => ['required', 'string', 'max:100', 'regex:/^[a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*$/D']])['serial'];
            return redirect()->route('ra.phones.return', ['kind' => 'supplier', 'imeis' => $serial]);
        }
        if ($kind === 'customer' && $r->query('sale')) $r->query->set('imeis', DB::table('ra_serial_units as u')->join('ra_sales as s', 's.id', '=', 'u.ra_sale_id')->where('u.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $this->ids($branches))->where('s.id', (int) $r->query('sale'))->where('u.status', 'sold')->orderBy('u.id')->limit(200)->pluck('u.serial')->implode(' '));
        return $this->returnPage($shop, $kind, ['place' => \App\Services\Phones\PhoneRules::shop($shop)['return_place'], 'imeis' => implode("\n", array_slice(PhoneStock::serials((string) $r->query('imeis')), 0, 200))]);
    }

    private function mineOnly(Request $r): array
    {
        return $this->ids($this->who($r)[1]);
    }

    private function returnPage(int $shop, string $kind, array $d, ?array $check = null)
    {
        return view('ra.phones.return_new', ['rates' => Currency::rates($shop), 'dates' => PhoneReturns::more() && \App\Services\Phones\PhoneRules::may(request()->user(), 'correct'), 'shelf' => $kind === 'supplier' && PhoneReturns::more() ? PhoneStock::shelf($shop) : collect(), 'branches' => DB::table('ra_branches')->where('ra_shop_id', $shop)->whereIn('id', $this->mineOnly(request()))->get(['id', 'name']), 'kind' => $kind, 'd' => $d, 'check' => $check, 'people' => $kind === 'supplier' ? collect() : DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_customer_id'))->orderBy('name')->limit(5000)->get(['id', 'name', 'phone']), 'suppliers' => $kind === 'supplier' ? DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_po_supplier_id'))->orderBy('name')->get(['id', 'name']) : collect()]);
    }

    private function returnInput(Request $r, string $kind): array
    {
        $new = PhoneReturns::more(); $today = now('Europe/London')->format('Y-m-d');
        $some = !$new ? [] : ($kind === 'customer'
            ? ['reason' => 'nullable|string|max:300', 'returned_on' => 'nullable|date_format:Y-m-d|after:2010-01-01|before_or_equal:'.$today, 'sale_no' => 'nullable|string|max:12', 'given' => 'nullable|array|max:500', 'given.*' => 'nullable|string|max:20', 'item_q' => 'nullable|array|max:200', 'item_q.*' => 'nullable|integer|min:0|max:10000', 'item_e' => 'nullable|array|max:200', 'item_e.*' => 'nullable|string|max:20', 'item_place' => 'nullable|in:in_stock,damaged', 'swap' => 'nullable|boolean'] + Currency::FIELDS
            : ['credit' => 'nullable|array|max:500', 'credit.*' => 'nullable|string|max:20', 'branch_id' => 'nullable|integer'] + PhoneStock::THINGS);
        $d = $r->validate($some + ['imeis' => ($new ? 'nullable' : 'required').'|string|max:20000'] + ($kind === 'customer'
            ? ['place' => 'required|in:'.implode(',', array_keys(PhoneReturns::PLACES)), 'keep' => 'nullable|string|max:20', 'cash' => 'nullable|string|max:20', 'card' => 'nullable|string|max:20', 'bank' => 'nullable|string|max:20', 'money' => 'required|in:'.implode(',', array_keys(PhoneReturns::MONEY)), 'category' => 'required|in:faulty,damaged,unwanted,wrong_item,other', 'reason' => 'required|string|min:5|max:300', 'customer' => 'nullable|string|max:300']
            : ['way' => 'nullable|in:account,cash,card,bank', 'bank_account_id' => 'nullable|integer', 'less' => 'nullable|string|max:20', 'plus' => 'nullable|string|max:20', 'supplier_id' => 'required|integer', 'each' => 'nullable|string|max:20', 'reference' => 'nullable|string|max:100', 'reason' => 'nullable|string|max:300', 'returned_on' => 'required|date_format:Y-m-d|before_or_equal:'.now('Europe/London')->format('Y-m-d').'|after:2010-01-01']),
            ['imeis.required' => 'Scan or type at least one IMEI.', 'reason.min' => 'Write a few words about why.', 'supplier_id.required' => 'Choose the supplier.']);
        $d['imeis'] ??= '';
        if (!empty($d['swap'])) $d['money'] = 'account'; // what they are owed waits there for the new sale
        return $d;
    }

    public function returnCheck(Request $r, string $kind)
    {
        [$shop, $branches] = $this->who($r);
        $d = $this->returnInput($r, $kind);
        $s = PhoneStock::serials($d['imeis']);
        $ids = $this->ids($branches); $none = ['rows' => [], 'bad' => [], 'pence' => 0, 'usual' => 0];
        $items = $kind === 'supplier' ? PhoneStock::things($d['items'] ?? [], 'the credit', false) : [];
        $sale = (int) preg_replace('/\D/', '', (string) ($d['sale_no'] ?? ''));
        // Accessories alone can come back too, when there is something to find them by.
        $check = !$s && ($items || $sale || ($kind === 'customer' && trim((string) ($d['customer'] ?? '')) !== '')) ? $none
            : ($kind === 'customer' ? PhoneReturns::fromCustomer($shop, $ids, $s) : PhoneReturns::forSupplier($shop, $ids, (int) $d['supplier_id'], $s, T::pence($d['each'] ?? '', 'the credit', 'each')));
        if ($kind === 'supplier') {
            $d['items'] = array_values(array_filter($d['items'] ?? [], fn ($x) => trim((string) ($x['n'] ?? '')) !== ''));
            $at = (int) ($check['rows'][0]->ra_branch_id ?? $d['branch_id'] ?? $ids[0] ?? 0);
            abort_unless(in_array($at, $ids, true), 403);
            $check['things'] = $items ? PhoneReturns::goods($shop, $at, $items) : [];
        }
        // Chosen a customer: anything sold to somebody else is pointed out, not returned.
        if ($kind === 'customer' && trim((string) ($d['customer'] ?? '')) !== '') {
            if (!preg_match('/#(\d+)$/', trim($d['customer']), $m)) T::no('Pick the customer from the list, or leave it empty.', 'customer');
            [$mine, $not] = collect($check['rows'])->partition(fn ($u) => (int) $u->ra_customer_id === (int) $m[1]);
            foreach ($not as $u) $check['bad'][$u->serial] = "It was sold to somebody else, on sale #$u->sale.";
            $check['rows'] = $mine->values()->all(); $check['pence'] = $mine->sum(fn ($u) => (int) $u->line_pence);
        }
        if ($kind === 'customer') {
            $of = (int) ($m[1] ?? 0) ?: null;
            if ($sale && !DB::table('ra_sales')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->where('id', $sale)->exists()) T::no("Sale #$sale was not found.", 'sale_no');
            $check['things'] = PhoneReturns::accessories($shop, $ids, array_values(array_filter(array_unique([$sale, ...array_map(fn ($u) => (int) $u->sale, $check['rows'])]))), $sale || $check['rows'] ? null : $of)->filter(fn ($l) => !$of || (int) $l->ra_customer_id === $of)->values()->all();
            $check['cur'] = Currency::chosen($shop, $d);
            if (!$s && !$check['things']) T::no('No accessories from '.($sale ? "sale #$sale" : 'this customer').' can come back.', 'imeis');
        }
        return $this->returnPage($shop, $kind, $d, $check);
    }

    /** The check page answers a posted form, so going back to it starts the form again with what was typed and what was wrong. */
    public function returnAgain(Request $r, string $kind)
    {
        $r->session()->reflash();
        return redirect()->route('ra.phones.return', $kind);
    }

    public function returnSave(Request $r, string $kind)
    {
        [$shop, $branches] = $this->who($r);
        $d = $this->returnInput($r, $kind) + ['request_key' => $this->key($r)] + $r->validate(['expect' => 'required|integer|min:0']);
        $s = PhoneStock::serials($d['imeis']);
        $cur = $kind === 'customer' ? Currency::chosen($shop, $d) : null;
        if ($kind === 'customer') {
            foreach (['keep', 'cash', 'card', 'bank'] as $k) if (isset($d[$k])) $d[$k] = Currency::typed($d[$k], $cur);
            $d['given'] = array_map(fn ($p) => T::pence(Currency::typed($p, $cur) ?? '', 'what you give back', 'given'), $d['given'] ?? []);
            $d = ['cur' => $cur, 'on' => $d['returned_on'] ?? null, 'items' => $d['item_q'] ?? [], 'item_each' => array_map(fn ($p) => T::pence(Currency::typed($p, $cur) ?? '', 'what you give back', 'items'), $d['item_e'] ?? [])] + $d;
            $d['reason'] = (string) ($d['reason'] ?? '');
            if (!$s && !array_filter($d['items'])) T::no('Say how many of the accessories came back.', 'items');
        } else $d['credits'] = array_map(fn ($p) => T::pence($p ?? '', 'the credit', 'credit'), $d['credit'] ?? []);
        if ($kind === 'customer') foreach (['keep' => 'what you keep', 'cash' => 'the cash', 'card' => 'the card amount', 'bank' => 'the bank transfer'] as $k => $what) $d[$k] = (int) T::pence($d[$k] ?? '', $what, $k === 'keep' ? 'keep' : 'money');
        $t = $kind === 'customer' ? PhoneReturns::takeBack($r->user(), $shop, $this->ids($branches), $s, $d)
            : PhoneReturns::sendBack($r->user(), $shop, $this->ids($branches), $s, ['way' => $d['way'] ?? 'account', 'less' => (int) T::pence($d['less'] ?? '', 'what they take off', 'less'), 'plus' => (int) T::pence($d['plus'] ?? '', 'the extra', 'plus'), 'each' => T::pence($d['each'] ?? '', 'the credit', 'each'), 'reference' => $d['reference'] ?? '', 'reason' => $d['reason'] ?? '', 'items' => PhoneStock::things($d['items'] ?? [], 'the credit', false), 'branch' => (int) ($d['branch_id'] ?? 0) ?: ($this->ids($branches)[0] ?? 0)] + $d);
        $said = ReturnPaper::count($t).' returned.';
        // A swap goes on to the new sale. What they are owed is waiting there.
        if (!empty($d['swap']) && $kind === 'customer') return redirect()->route('ra.phones.sale', ['customer' => $t->ra_customer_id])->with('message', $said.' Now scan what they take instead. What you owe them comes off it.');
        return redirect()->route('ra.phones.returned', $t->id)->with('message', $said);
    }

    // ---------------------------------------------------------------- lists

    public function tree(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['by' => 'nullable|array|max:5', 'by.*' => 'nullable|in:'.implode(',', array_keys(PhoneReports::LEVELS + PhoneReports::MORE_LEVELS)), 'price' => 'nullable|string|max:12', 'branch' => 'nullable|integer', 'format' => 'nullable|in:buyers,full']);
        $ids = $this->ids($branches);
        if (!empty($d['branch'])) { abort_unless(in_array((int) $d['branch'], $ids, true), 403); $ids = [(int) $d['branch']]; }
        // A shop matched to its old POS starts with that one's grouping: grade before capacity.
        $order = array_values(array_unique(array_filter($d['by'] ?? []))) ?: (\App\Services\Phones\OldStockPages::on($r->user()) ? \App\Services\Phones\OldStockPages::GROUPING : array_keys(PhoneReports::LEVELS));
        $lists = RaPriceLists::available() ? RaPriceLists::lists($shop) : collect();
        $price = (string) ($d['price'] ?? 'own');
        if ($price !== '' && $price !== 'own' && !($price === 'trade' && PhoneNames::on()) && !$lists->contains('id', (int) $price)) abort(404);
        $kinds = PhoneReports::kinds($shop, $ids, $price === 'none' ? '' : $price, ($d['format'] ?? '') === 'buyers' ? [] : $order);
        if (!empty($d['format'])) {
            $full = $d['format'] === 'full';
            if (!$full) $order = array_values(array_diff($order, array_keys(PhoneReports::MORE_LEVELS))) ?: array_keys(PhoneReports::LEVELS); // buyers never see a supplier
            $rows = $kinds->when(!$full, fn ($k) => $k->where('ready', '>', 0))->sortBy(fn ($k) => mb_strtolower(implode('|', array_map(fn ($o) => str_pad($k[$o], 12, ' ', STR_PAD_LEFT), $order))))->values();
            return PhoneSheet::download($full ? 'stock-list' : 'stock-for-buyers', [...array_map(fn ($o) => (PhoneReports::LEVELS + PhoneReports::MORE_LEVELS)[$o], $order), ...($full ? ['In stock', 'Set aside'] : []), 'Ready to sell', 'Price'],
                $rows->map(fn ($k) => [...array_map(fn ($o) => $k[$o], $order), ...($full ? [(string) $k['have'], (string) ($k['have'] - $k['ready'])] : []), (string) $k['ready'], $k['low']]));
        }
        return view('ra.phones.tree', ['open' => PhoneRules::shop($shop)['tree'], 'trade' => PhoneNames::on(), 'tree' => PhoneReports::tree($kinds, $order), 'order' => $order, 'lists' => $lists, 'price' => $price, 'branches' => $branches, 'branch' => (int) ($d['branch'] ?? 0), 'have' => $kinds->sum('have'), 'ready' => $kinds->sum('ready')]);
    }

    private function dates(Request $r, int $back): array
    {
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d|after:2010-01-01', 'to' => 'nullable|date_format:Y-m-d|after:2010-01-01|before:2100-01-01']);
        $to = $d['to'] ?? now('Europe/London')->format('Y-m-d');
        $from = $d['from'] ?? \Carbon\CarbonImmutable::parse($to)->subDays($back)->format('Y-m-d');
        if ($from > $to) [$from, $to] = [$to, $from];
        if (\Carbon\CarbonImmutable::parse($from)->diffInDays($to) > 800) T::no('Choose two years or less.', 'from');
        return [$from, $to];
    }

    public function reorder(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        [$from, $to] = $this->dates($r, 29);
        $q = T::clean($r->query('q'), 80);
        $comparison = OldWords::for($r->user()) && $r->query('view') === 'comparison';
        $rows = PhoneReports::reorder($shop, $this->ids($branches), $from, $to, $comparison ? '' : $q);
        if (OldWords::for($r->user())) {
            $grades = DB::table('ra_phone_products')->where('ra_shop_id', $shop)->pluck('grade', 'ra_product_id');
            $ready = DB::table('ra_serial_units as u')->where('u.ra_shop_id', $shop)
                ->whereIn('u.ra_branch_id', $this->ids($branches))->where('u.status', 'in_stock')
                ->whereNotExists(fn ($q) => $q->from('ra_stripe_stock_reservations as r')->where('r.ra_shop_id', $shop)
                    ->whereColumn('r.serial', 'u.serial')->where('r.status', 'reserved'))
                ->groupBy('u.ra_product_id')->selectRaw('u.ra_product_id, COUNT(*) as units')->pluck('units', 'ra_product_id');
            foreach ($rows as $product) {
                $product->grade = $grades[$product->id] ?? '';
                $product->sellable = $product->serialized ? (int) ($ready[$product->id] ?? 0) : null;
            }
        }
        if ($comparison) {
            $cols = ['name' => ['Item'], 'sold' => ['Sold', 'num'], 'returned' => ['Returned', 'num'], 'stock' => ['Stock held', 'num'], 'grade' => ['Grade'], 'sellable' => ['Sellable IMEIs', 'num']];
            $list = PhoneList::show($r, 'stock-comparison', $cols, $rows->map(fn ($p) => (array) $p), [
                'keep' => ['view' => 'comparison'], 'choices' => ['from' => ['From', 'date', $from], 'to' => ['To', 'date', $to]],
                'sum' => ['sold', 'returned', 'stock']]);
            return is_array($list) ? view('ra.phones.matched_list', $list + ['title' => 'Sold vs Stock',
                'description' => 'Sales and returns in this period compared with stock held today, including phones set aside.']) : $list;
        }
        if ($r->query('format') === 'xlsx' && OldWords::for($r->user())) {
            return PhoneSheet::download('reorder', ['Description', 'Grade', 'Sellable IMEIs', 'In stock', 'Sold', 'Returned', 'Price or product cost'],
                $rows->map(fn ($p) => [$p->name, $p->grade, (string) $p->sellable, (string) $p->stock, (string) $p->sold, (string) $p->returned, $p->last]));
        }
        if ($r->query('format') === 'xlsx') return PhoneSheet::download('reorder', ['Item', 'In stock', 'Sold', 'Returned', 'Last price'], $rows->map(fn ($p) => [$p->name, (string) $p->stock, (string) $p->sold, (string) $p->returned, $p->last]));
        return view('ra.phones.reorder', ['rows' => $rows->take(500), 'more' => max(0, $rows->count() - 500), 'from' => $from, 'to' => $to, 'q' => $q, 'branches' => $branches, 'suppliers' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_po_supplier_id'))->orderBy('name')->get(['id', 'name'])]);
    }

    /** The ticked rows become a draft purchase order, made by the same code as the Purchase orders page. */
    public function reorderSave(Request $r, RaPurchaseOrdersController $orders)
    {
        [$shop, $branches] = $this->who($r);
        $branch = $this->at($r, $branches);
        $d = $r->validate(['supplier_id' => 'nullable|integer', 'new_supplier' => 'nullable|string|max:180', 'pick' => 'required|array|min:1|max:50', 'pick.*' => 'integer', 'qty' => 'required|array', 'cost' => 'nullable|array'], ['pick.required' => 'Tick at least one item.', 'pick.max' => 'An order can hold up to 50 items.']);
        $id = DB::transaction(function () use ($r, $shop, $branch, $d, $orders) {
            $supplier = PhoneStock::supplier($shop, (int) ($d['supplier_id'] ?? 0) ?: null, $d['new_supplier'] ?? null) ?? T::no('Choose the supplier.', 'supplier_id');
            $lines = array_map(fn ($p) => ['product_id' => $p, 'quantity' => max(1, min(100000, (int) ($d['qty'][$p] ?? 1))), 'unit_cost' => number_format((T::pence((string) ($d['cost'][$p] ?? ''), 'the price', 'pick') ?? 0) / 100, 2, '.', '')], array_values(array_unique($d['pick'])));
            $in = Request::create('/internal/reorder', 'POST', ['ra_branch_id' => $branch, 'supplier_id' => $supplier, 'lines' => $lines]);
            $in->setUserResolver(fn () => $r->user());
            $orders->create($in);
            return (int) DB::table('ra_purchase_orders')->where('ra_shop_id', $shop)->where('created_by', $r->user()->id)->max('id');
        }, 3);
        return redirect()->route('ra.po.show', $id)->with('message', 'Draft purchase order made. Check it, then submit it.');
    }

    public function activity(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $show = $r->hasAny(['form', 'from', 'to', 'format']); // opened from the menu it asks what to show first
        // A phone trader matched to its old POS gets that POS's report types first, then ours that it doesn't have.
        $old = OldWords::for($r->user());
        $form = $r->validate(['form' => 'nullable|in:'.implode(',', $old ? [...array_keys(OldActivity::FORMS), ...OldActivity::OURS] : array_keys(PhoneReports::FORMS)), 'format' => 'nullable|in:xlsx,csv,slip'])['form'] ?? ($old ? array_key_first(OldActivity::FORMS) : 'imeis');
        [$from, $to] = $form === 'days' && !$r->filled('from') && !$r->filled('to') ? [now('Europe/London')->startOfMonth()->format('Y-m-d'), now('Europe/London')->format('Y-m-d')] : $this->dates($r, 0);
        $ranking = $old && $form === 'customers' && $r->query('ranking') === '1';
        if ($ranking) {
            $filters = $r->validate(['months' => 'nullable|in:3,6,12', 'limit' => 'nullable|in:10,25,50,100', 'minimum' => 'nullable|in:0,1000,5000,10000']);
            if (isset($filters['months'])) $from = \Carbon\CarbonImmutable::parse($to)->subMonthsNoOverflow((int) $filters['months'])->addDay()->toDateString();
        }
        if ($old && isset(OldActivity::FORMS[$form])) return $this->oldActivity($r, $shop, $this->ids($branches), $form, $from, $to, $show);
        $x = $show ? PhoneReports::activity($shop, $this->ids($branches), $form, $from, $to) : ['heads' => [], 'rows' => collect(), 'sum' => [], 'note' => ''];
        if ($ranking) {
            $x['rows'] = $x['rows']->filter(fn ($line) => $line[3] >= (int) ($filters['minimum'] ?? 0) * 100)->take((int) ($filters['limit'] ?? 100))->values();
            if ($r->query('output') === 'pdf') {
                $widths = [137, 36, 49, 88, 66, 66, 73];
                $columns = array_map(fn ($i) => [$x['heads'][$i], $widths[$i], $i ? 'r' : 'l'], array_keys($widths));
                $lines = $x['rows']->map(fn ($row) => [$row[0], $row[1], $row[2], T::money($row[3]), T::money($row[4]), T::money($row[5]), $row[6]]);
                return \App\Services\Phones\PhonePdf::report('customer-profit', 'Most profitable customers',
                    $from.' to '.$to.' · Top '.($filters['limit'] ?? 100).' · Minimum revenue '.T::money((int) ($filters['minimum'] ?? 0) * 100), $columns, $lines);
            }
        }
        if ($r->query('format') === 'slip') return response()->view('ra.phones.activity_slip', $x + ['form' => $form, 'from' => $from, 'to' => $to, 'shop' => (string) DB::table('ra_shops')->where('id', $shop)->value('name')]);
        if ($f = $r->query('format')) return PhoneSheet::download('activity-'.$form, $x['heads'], $x['rows'], $f);
        // The totals as a message, for a WhatsApp chat or group the person picks.
        $say = [(string) DB::table('ra_shops')->where('id', $shop)->value('name'), PhoneReports::FORMS[$form].', '.\Carbon\Carbon::parse($from)->format('d M Y').($to !== $from ? ' to '.\Carbon\Carbon::parse($to)->format('d M Y') : ''), '', count($x['rows']).(count($x['rows']) === 1 ? ' line' : ' lines')];
        foreach ($x['sum'] as $i) $say[] = $x['heads'][$i].': '.(collect($x['rows'])->contains(fn ($l) => is_int($l[$i])) ? T::money((int) collect($x['rows'])->sum(fn ($l) => (int) $l[$i])) : collect($x['rows'])->sum(fn ($l) => (int) $l[$i]));
        return view('ra.phones.activity', $x + ['ranking' => $ranking, 'whatsapp' => 'https://wa.me/?text='.rawurlencode(implode("\n", $say)), 'charts' => PhoneRules::shop($shop), 'chosen' => $show, 'form' => $form, 'from' => $from, 'to' => $to, 'old' => $old, 'given' => $r->filled('from') || $r->filled('to')]);
    }

    /** One of the old POS's report types, in its words and order. The sums are in OldActivity. */
    private function oldActivity(Request $r, int $shop, array $ids, string $form, string $from, string $to, bool $show)
    {
        $day = fn (string $d) => \Carbon\Carbon::parse($d)->format('d/m/Y');
        $name = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $page = ['old' => true, 'chosen' => $show, 'form' => $form, 'from' => $from, 'to' => $to, 'given' => $r->filled('from') || $r->filled('to'), 'title' => OldActivity::TITLES[$form], 'dates' => $day($from).' to '.$day($to), 'charts' => PhoneRules::shop($shop), 'shop' => $name];
        $none = ['heads' => [], 'rows' => collect(), 'sum' => [], 'note' => ''];
        if ($form !== 'imeis') {
            $cards = $show ? OldActivity::cards($shop, $ids, $form, $from, $to) : null;
            // "Print Receipt" is our 80mm print. Only the Simple report has it in the old POS.
            if ($cards && $form === 'simple' && $r->query('format') === 'slip') return response()->view('ra.phones.activity_old_slip', $page + ['cards' => $cards]);
            return view('ra.phones.activity', $none + $page + ['cards' => $cards, 'whatsapp' => '']);
        }
        $x = $show ? OldActivity::imeis($shop, $ids, $from, $to) : $none;
        $page += ['title' => OldActivity::TITLES[$form], 'totalWord' => 'Page Total'];
        if ($r->query('format') === 'slip') return response()->view('ra.phones.activity_slip', $x + $page);
        if ($f = $r->query('format')) return PhoneSheet::download('sold-imeis', $x['heads'], $x['rows'], $f);
        // The money columns of every line, as a message. A column with a gap in it has no total.
        $say = [$name, $page['title'].' '.$page['dates'], '', count($x['rows']).(count($x['rows']) === 1 ? ' line' : ' lines')];
        foreach ($x['sum'] as $i) if (!collect($x['rows'])->contains(fn ($l) => $l[$i] === null)) $say[] = $x['heads'][$i].': '.T::money((int) collect($x['rows'])->sum(fn ($l) => (int) $l[$i]));
        return view('ra.phones.activity', $x + $page + ['cards' => null, 'whatsapp' => 'https://wa.me/?text='.rawurlencode(implode("\n", $say))]);
    }
}
