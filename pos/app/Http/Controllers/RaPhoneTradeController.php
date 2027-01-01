<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, Currency, PhoneDrafts, PhoneOrders, PhoneList, PhoneNames, PhoneRules, PhoneMoves, PhoneSale, PhoneSheet, PhoneStock, PhoneTrade as T};
use App\Services\RaLabels;
use App\Services\Switching\RaSwitchImport;
use App\Support\RaCode128;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Phones by IMEI: stock list, stock in, extra costs, IMEI history, labels and the bulk sale. Owners and managers. */
class RaPhoneTradeController extends RaOperationsController
{
    /** column => [heading, database expression to search, kind] */
    private const COLUMNS = [
        'since' => ['Date', 'COALESCE(i.received_on, u.created_at)'], 'place' => ['Place', 'u.status'], 'days' => ['Days here', null], 'serial' => ['IMEI', 'u.serial'], 'type' => ['Type', 'k.type'], 'make' => ['Make', 'COALESCE(k.make, d.brand)'],
        'model' => ['Model', 'COALESCE(k.model, p.name)'], 'grade' => ['Grade', 'COALESCE(k.grade, d.condition)'], 'capacity' => ['Capacity', 'k.capacity'], 'colour' => ['Colour', 'COALESCE(k.colour, d.colour)'],
        'extra_info' => ['Extra info', 'i.extra_info'], 'purchase' => ['Purchase', null], 'extra' => ['Extra costs', null], 'price' => ['Sale price', null], 'supplier' => ['Supplier', 's.name'], 'branch' => ['Branch', 'b.name'],
    ];

    /** @return array{0: int, 1: \Illuminate\Support\Collection} the shop and the branches this person works at */
    protected function who(Request $r): array
    {
        $shop = $this->member($r, T::ROLES);
        abort_unless(T::shop($shop), 404);
        PhoneRules::gate($r->user(), $r->route()?->getName());
        return [$shop, $this->branches($r, T::ROLES)];
    }

    protected function at(Request $r, $branches): int
    {
        $id = (int) $r->input('branch_id');
        abort_unless($id && $branches->contains('id', $id), 403, 'Choose one of your branches.');
        return $id;
    }

    // ---------------------------------------------------------------- lists

    public function stock(Request $r)
    {
        return $this->list($r, false);
    }

    public function items(Request $r)
    {
        return $this->list($r, true);
    }

    private function list(Request $r, bool $all)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['f' => 'nullable|array', 'f.*' => 'nullable|string|max:80', 'rows' => 'nullable|integer|in:25,50,100,200,500,1000', 'branch' => 'nullable|integer', 'place' => 'nullable|in:'.implode(',', PhoneMoves::owned()), 'format' => 'nullable|in:xlsx,csv']);
        $ids = $branches->pluck('id')->all();
        if (!empty($d['branch'])) { abort_unless(in_array((int) $d['branch'], $ids, true), 403); $ids = [(int) $d['branch']]; }
        $columns = \App\Services\Phones\OldWords::columns($r->user(), $all ? 'imei-items' : 'imei-stock', array_diff_key(self::COLUMNS, $branches->count() > 1 ? [] : ['branch' => 1]));
        $q = PhoneStock::query($shop, $ids)->when(!$all, fn ($w) => $w->whereIn('u.status', PhoneMoves::owned()))->when($d['place'] ?? null, fn ($w, $v) => $w->where('u.status', $v));
        if (\App\Services\Phones\OldWords::for($r->user())) {
            if ($all) {
                $columns = ['id' => ['ID', null]] + $columns + ['product_active' => ['Product active', null]];
                $q->where('p.ra_shop_id', $shop)->selectRaw("CASE WHEN p.is_active = 1 THEN 'Yes' ELSE 'No' END AS product_active");
            }
            elseif (in_array($d['place'] ?? '', ['qc', 'technician', 'unprocessed'], true)) {
                // Only show the most recent move into this location. No event means no provenance.
                $last = DB::table('ra_unit_events as e')->where('e.ra_shop_id', $shop)
                    ->whereColumn('e.ra_serial_unit_id', 'u.id')->where('e.kind', 'move')
                    ->where('e.now', PhoneMoves::PLACES[$d['place']])
                    ->whereNotExists(fn ($later) => $later->from('ra_unit_events as next_move')->where('next_move.ra_shop_id', $shop)
                        ->whereColumn('next_move.ra_serial_unit_id', 'e.ra_serial_unit_id')->where('next_move.kind', 'move')
                        ->whereColumn('next_move.id', '>', 'e.id'))->orderByDesc('e.id')->limit(1);
                $q->selectSub((clone $last)->select('e.was'), 'origin')
                    ->selectSub((clone $last)->select('e.note'), 'move_note')
                    ->selectSub((clone $last)->join('users as actor', fn ($j) => $j->on('actor.id', '=', 'e.user_id')->where('actor.ra_shop_id', $shop))->select('actor.name'), 'moved_by');
                $columns += ['origin' => ['From', null], 'moved_by' => ['By', null], 'move_note' => ['Note', null]];
            }
        }
        foreach ($d['f'] ?? [] as $k => $v) if (($v = trim((string) $v)) !== '' && isset($columns[$k]) && $columns[$k][1])
            if ($k === 'place') $q->where(fn ($p) => $p->whereIn('u.status', array_keys(array_filter(PhoneMoves::PLACES + ['sold' => 'Sold', 'returned_to_supplier' => 'Returned to supplier', 'refurbishing' => 'Refurbishing', 'in_transit' => 'In transit'], fn ($n) => stripos($n, $v) !== false)) ?: ['?'])->when(PhoneNames::on(), fn ($p) => $p->orWhere(fn ($s) => $s->whereIn('u.status', PhoneMoves::SPOTS)->where('i.spot', 'like', '%'.addcslashes($v, '%_\\').'%'))));
            else foreach (preg_split('/\s+/', $v) as $w) $q->whereRaw($columns[$k][1]." LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_', ' '], ['!!', '!%', '!_', '%'], $w).'%']);
        $q->orderByDesc('u.id');
        if (!empty($d['format'])) {
            $rows = PhoneStock::dress($shop, (clone $q)->limit(20000)->get());
            return PhoneSheet::download($all ? 'imei-items' : 'imei-stock', array_column($columns, 0), $rows->map(fn ($u) => array_map(fn ($k) => $this->cell($u, $k), array_keys($columns))), $d['format']);
        }
        $page = (clone $q)->paginate((int) ($d['rows'] ?? 50))->withQueryString();
        $page->setCollection(PhoneStock::dress($shop, $page->getCollection()));
        return view('ra.phones.stock', ['new' => PhoneRules::shop($shop)['detail'] === 'new', 'page' => $page, 'columns' => $columns, 'all' => $all, 'branches' => $branches, 'branch' => (int) ($d['branch'] ?? 0), 'f' => $d['f'] ?? [], 'rows' => (int) ($d['rows'] ?? 50), 'place' => $d['place'] ?? '', 'places' => $all ? [] : DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->whereIn('status', PhoneMoves::owned())->groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status')->all(), 'layouts' => RaLabels::layouts($shop)]);
    }

    /** One value for a list or a download. Whole numbers are money; days are text. */
    private function cell(object $u, string $k): mixed
    {
        return match ($k) {
            'days' => (string) max(0, (int) \Carbon\CarbonImmutable::parse($u->here)->diffInDays(now('Europe/London')->startOfDay(), false)),
            'purchase' => $u->purchase, 'extra' => $u->extra ?: null, 'price' => $u->price, 'branch' => $u->branch, 'supplier' => $u->supplier, 'type' => $u->type, 'extra_info' => $u->extra_info,
            default => (string) $u->$k,
        };
    }

    public function edit(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['what' => 'required|in:sale,purchase,info', 'value' => 'nullable|string|max:300']);
        PhoneStock::edit($shop, $branches->pluck('id')->all(), (int) $r->user()->id, $id, $d['what'], (string) ($d['value'] ?? ''));
        $u = PhoneStock::dress($shop, PhoneStock::query($shop, $branches->pluck('id')->all())->where('u.id', $id)->get())->first();
        return response()->json(['sale' => number_format($u->price / 100, 2, '.', ''), 'purchase' => $u->purchase === null ? '' : number_format($u->purchase / 100, 2, '.', ''), 'info' => (string) $u->extra_info]);
    }

    // ---------------------------------------------------------------- stock in

    public function add(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $into = $r->query('delivery') ? $this->batch($r, $shop, $branches, (int) $r->query('delivery')) : null;
        if ($into && $into->finished) return redirect()->route('ra.phones.delivery', $into->id)->withErrors(['phones' => 'This delivery is finished. Open it again first.']);
        return $this->form($shop, $branches, ['into' => $into]);
    }

    private function form(int $shop, $branches, array $more = [])
    {
        $known = DB::table('ra_phone_products')->where('ra_shop_id', $shop);
        $pick = fn (string $c, array $also = []) => PhoneNames::offer($shop, $c, (clone $known)->whereNotNull($c)->distinct()->orderBy($c)->limit(400)->pluck($c)->merge($also));
        if ($more === [] || !isset($more['d'])) $more['d'] = ['place' => PhoneRules::shop($shop)['place']];
        return view('ra.phones.add', $more + ['rates' => Currency::rates($shop), 'into' => null, 'branches' => $branches, 'suppliers' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_po_supplier_id'))->orderBy('name')->get(['id', 'name']), 'things' => \App\Services\Phones\Accounts::more() ? PhoneStock::shelf($shop) : null, 'items' => [], 'vat' => T::vat($shop), 'check' => null, 'd' => [],
            'lists' => ['make' => $pick('make', DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->whereNotNull('brand')->distinct()->orderBy('brand')->limit(100)->pluck('brand')->all()),
                'model' => $pick('model', DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->distinct()->orderBy('model')->limit(600)->pluck('model')->all()), 'grade' => $pick('grade'), 'colour' => $pick('colour'), 'capacity' => $pick('capacity', ['64GB', '128GB', '256GB', '512GB', '1TB'])]]);
    }

    private function details(Request $r): array
    {
        return $r->validate(['branch_id' => 'required|integer', 'supplier_id' => 'nullable|integer', 'new_supplier' => 'nullable|string|max:180', 'reference' => 'nullable|string|max:100', 'received_on' => 'required|date_format:Y-m-d|before_or_equal:'.now('Europe/London')->format('Y-m-d').'|after:2010-01-01',
            'note' => 'nullable|string|max:500', 'supplier_type' => 'nullable|in:'.implode(',', array_keys(PhoneStock::SUPPLIER_TYPES)),
            'expected' => 'nullable|integer|min:1|max:100000', 'other' => 'nullable|integer|min:0|max:100000', 'place' => 'nullable|in:in_stock,qc,unprocessed', 'delivery_id' => 'nullable|integer', 'known_only' => 'nullable|boolean'] + Currency::FIELDS);
    }

    public function check(Request $r, RaSwitchImport $files)
    {
        [$shop, $branches] = $this->who($r);
        $d = $this->details($r);
        $this->at($r, $branches);
        $more = \App\Services\Phones\Accounts::more(); $cur = Currency::chosen($shop, $d);
        $typed = $more ? $r->validate(PhoneStock::THINGS)['items'] ?? [] : [];
        if ($cur) foreach ($typed as &$t) if (($m = Currency::minor((string) ($t['p'] ?? ''))) !== null) $t = ['p' => Currency::typed((string) $t['p'], $cur), 'foreign' => $m] + $t;
        unset($t);
        $items = PhoneStock::things($typed, 'what you paid');
        $r->validate(['how' => 'required|in:type,file', 'imeis' => ($items ? 'nullable' : 'nullable|required_if:how,type').'|string|max:20000', 'file' => 'nullable|required_if:how,file|file|max:5120', 'same' => 'nullable|array', 'same.*' => 'nullable|string|max:300']);
        if ($r->input('how') === 'file') {
            $in = $files->read($r->file('file'));
            $rows = PhoneStock::fromFile($in['headings'], $in['rows']);
        } else $rows = PhoneStock::fromPaste((string) $r->input('imeis'), (array) $r->input('same', []));
        $rows = PhoneStock::convert($rows, $cur);
        if ($more && $r->input('how') === 'file') { [$rows, $also] = PhoneStock::split($rows); $items = array_merge($items, $also); }
        $check = $rows || !$items ? PhoneStock::check($shop, $rows, !empty($d['known_only'])) : ['rows' => [], 'ready' => 0, 'problems' => 0, 'cost' => 0];
        // The list waits on the server for an hour, so a long one isn't cut short by the browser.
        $key = (string) Str::uuid();
        Cache::put("ra-phones-in:$shop:".$r->user()->id.":$key", ['rows' => $rows, 'items' => $items], 3600);
        return $this->form($shop, $branches, ['items' => $items, 'check' => $check, 'key' => $key, 'd' => $d, 'into' => empty($d['delivery_id']) ? null : $this->batch($r, $shop, $branches, (int) $d['delivery_id'])]);
    }

    public function save(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $this->details($r);
        $branch = $this->at($r, $branches);
        $key = $r->validate(['key' => 'required|uuid', 'leave_out' => 'nullable|boolean'])['key'];
        $got = Cache::get("ra-phones-in:$shop:".$r->user()->id.":$key");
        $rows = $got['rows'] ?? null; $items = $got['items'] ?? [];
        if (!$rows && !$items) return redirect()->route('ra.phones.add')->withErrors(['phones' => 'This list waited too long. Add it again. Nothing was saved.']);
        if ($r->boolean('leave_out') && !DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('request_key', $key)->exists()) {
            $check = PhoneStock::check($shop, $rows, !empty($d['known_only']));
            $rows = array_values(array_intersect_key($rows, array_flip(array_keys(array_filter($check['rows'], fn ($x) => $x['why'] === '')))));
            Cache::put("ra-phones-in:$shop:".$r->user()->id.":$key", ['rows' => $rows, 'items' => $items], 3600);
        }
        $batch = PhoneStock::save($shop, $branch, (int) $r->user()->id, $rows, $d + ['request_key' => $key] + ($items ? ['items' => $items] : []));
        if ($ids = PhoneStock::ids($shop, $rows)) $r->session()->flash('print_units', $ids);
        return redirect()->route('ra.phones.delivery', $batch->id)->with('message', !$batch->unit_count ? 'The accessories are in stock.' : (empty($d['delivery_id']) ? $batch->unit_count.($batch->unit_count === 1 ? ' phone is' : ' phones are').' in stock. Print their labels below.' : 'Added. This delivery now has '.$batch->unit_count.' phones.'));
    }

    /** Details to fill in for a scanned IMEI, barcode or SKU. Never a price that was paid. */
    public function lookup(Request $r)
    {
        [$shop] = $this->who($r);
        return response()->json((object) PhoneStock::known($shop, $r->validate(['q' => 'required|string|max:120'])['q']));
    }

    public function example(Request $r)
    {
        [$shop] = $this->who($r);
        $keys = array_diff_key(PhoneStock::FIELDS, (T::vat($shop) ? [] : ['tax' => 1]) + (\App\Services\Phones\Accounts::more() ? [] : ['quantity' => 1]));
        $heads = array_column($keys, 0);
        $row = fn (array $x) => array_map(fn ($k) => $x[$k] ?? '', array_keys($keys));
        return PhoneSheet::download('phones-to-add', $heads, [$row(['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128GB', 'grade' => 'A', 'colour' => 'Midnight', 'imei' => '356938035643809', 'purchase' => 18000, 'sale' => 24900, 'info' => 'New battery', 'tax' => 'Standard']),
            ...(isset($keys['quantity']) ? [$row(['type' => 'Accessory', 'model' => 'Clear case for iPhone 13', 'purchase' => 150, 'sale' => 999, 'quantity' => '20'])] : [])]);
    }

    public function deliveries(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $state = $r->validate(['state' => 'nullable|in:open,finished'])['state'] ?? '';
        $rows = DB::table('ra_phone_batches as b')->leftJoin('ra_po_suppliers as s', 's.id', '=', 'b.ra_po_supplier_id')->leftJoin('users as u', 'u.id', '=', 'b.created_by')->leftJoin('ra_branches as r', 'r.id', '=', 'b.ra_branch_id')->where('b.ra_shop_id', $shop)->whereIn('b.ra_branch_id', $branches->pluck('id'))
            ->when($state, fn ($w) => $w->where('b.finished', $state === 'finished'))->orderByDesc('b.id')->limit(PhoneList::MAX)->get(['b.*', 's.name as supplier', 's.email as supplier_email', 's.phone as supplier_phone', 'u.name as person', 'r.name as branch']);
        $cols = ['id' => ['Number'], 'on' => ['Date', 'day'], 'supplier' => ['Supplier'], 'contact' => ['Contact'], 'branch' => ['Branch'], 'expected' => ['Expected', 'num'], 'entered' => ['Entered', 'num'], 'other' => ['Accessories', 'num'], 'cost' => ['Cost', 'money'], 'reference' => ['Invoice'], 'note' => ['Note'], 'person' => ['User'], 'state' => ['State']];
        $list = PhoneList::show($r, 'deliveries', $cols, $rows->map(fn ($b) => ['id' => $b->id, 'on' => $b->received_on, 'supplier' => $b->supplier, 'contact' => $b->supplier_phone ?: $b->supplier_email, 'branch' => $b->branch, 'expected' => $b->expected_count, 'entered' => $b->unit_count, 'other' => $b->other_count ?? null, 'cost' => (int) $b->cost_pence, 'reference' => $b->reference, 'note' => $b->note, 'person' => $b->person, 'state' => $b->finished ? 'Finished' : 'Open',
            '_to' => ['id' => $u = route('ra.phones.delivery', $b->id)], '_do' => [['Print on A4', $u.'?print=1', 'page', ['new' => 1]], ['View or edit', $u, 'pen', []], ['Print labels', $u.'#labels', 'label', []], $b->finished ? ['Open again for late phones', route('ra.phones.delivery.state', $b->id), 'open', ['post' => ['finished' => 0]]] : ['Mark as finished', route('ra.phones.delivery.state', $b->id), 'shut', ['post' => ['finished' => 1]]]]]),
            ['keep' => ['state' => $state], 'sum' => ['expected', 'entered', 'other', 'cost'], 'empty' => 'No deliveries yet.']);
        return is_array($list) ? view('ra.phones.deliveries', $list + ['state' => $state]) : $list;
    }

    protected function batch(Request $r, int $shop, $branches, int $id): object
    {
        return DB::table('ra_phone_batches as b')->leftJoin('ra_po_suppliers as s', 's.id', '=', 'b.ra_po_supplier_id')->where('b.ra_shop_id', $shop)->whereIn('b.ra_branch_id', $branches->pluck('id'))->where('b.id', $id)->first(['b.*', 's.name as supplier']) ?? abort(404);
    }

    private function waiting(int $shop, int $batch)
    {
        return DB::table('ra_margin_evidence as e')->join('ra_serial_units as u', fn ($j) => $j->on('u.serial', '=', 'e.serial')->on('u.ra_shop_id', '=', 'e.ra_shop_id'))->join('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->where('e.ra_shop_id', $shop)->where('i.ra_phone_batch_id', $batch)
            ->whereIn('u.status', PhoneMoves::owned())->whereIn('e.eligibility_status', ['pending_review', 'approved_for_review'])->whereNull('e.ra_sale_line_id')->orderBy('e.id')->get(['e.id', 'e.eligibility_status']);
    }

    public function delivery(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $batch = $this->batch($r, $shop, $branches, $id);
        $units = PhoneStock::dress($shop, PhoneStock::query($shop, $branches->pluck('id')->all())->where('i.ra_phone_batch_id', $id)->orderBy('u.id')->get());
        return view('ra.phones.delivery', ['batch' => $batch, 'units' => $units, 'items' => \App\Services\Phones\Accounts::more() ? DB::table('ra_phone_batch_items')->where('ra_phone_batch_id', $id)->orderBy('id')->get() : [], 'suppliers' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_po_supplier_id'))->orderBy('name')->get(['id', 'name']), 'layouts' => RaLabels::layouts($shop), 'margin' => $r->user()->ra_role === 'owner' ? $this->waiting($shop, $id)->count() : 0]);
    }

    /** The owner confirms margin VAT for a whole delivery. Each phone still goes through the same checks as the VAT page. */
    public function margin(Request $r, int $id, RaMarginEvidenceController $vat)
    {
        [$shop, $branches] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403);
        $batch = $this->batch($r, $shop, $branches, $id);
        $r->validate(['sure' => 'accepted'], ['sure.accepted' => 'Tick the box first.']);
        $n = DB::transaction(function () use ($r, $vat, $shop, $id, $batch) {
            $list = $this->waiting($shop, $id);
            foreach ($list as $e) foreach ($e->eligibility_status === 'pending_review' ? ['approve', 'tax_approve'] : ['tax_approve'] as $step) {
                $in = Request::create('/internal/margin', 'POST', ['decision' => $step, 'review_note' => "Owner confirmed margin VAT for delivery $id, invoice $batch->reference, with the supplier invoice checked."]);
                $in->setUserResolver(fn () => $r->user());
                $vat->review($in, (int) $e->id);
            }
            return $list->count();
        });
        return back()->with('message', "Margin VAT confirmed for $n ".($n === 1 ? 'phone.' : 'phones.'));
    }

    // ---------------------------------------------------------------- extra costs

    public function costs(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $only = $r->boolean('list');
        $rows = DB::table('ra_unit_costs as c')->join('ra_serial_units as u', 'u.id', '=', 'c.ra_serial_unit_id')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('ra_phone_products as k', 'k.ra_product_id', '=', 'p.id')->leftJoin('users as w', 'w.id', '=', 'c.created_by')->where('c.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $branches->pluck('id'))->whereNull('c.removed_at')
            ->orderByDesc('c.id')->limit(PhoneList::MAX)->get(['c.id', 'c.created_at', 'c.what', 'c.pence', 'c.past', 'u.serial', 'u.status', 'p.name', 'k.grade', 'w.name as person']);
        $row = \App\Services\Phones\OldStockPages::costRow($r->user()); // the old POS's names and order for a row's buttons, where it is matched
        $list = PhoneList::show($r, 'extra-costs', ['at' => ['Added', 'time'], 'serial' => ['IMEI'], 'name' => ['Item'], 'grade' => ['Grade'], 'place' => ['Place'], 'what' => ['What for'], 'pence' => ['Cost', 'money'], 'person' => ['Added by']],
            $rows->map(fn ($c) => ['at' => $c->created_at, 'serial' => $c->serial, 'name' => $c->name, 'grade' => $c->grade, 'place' => PhoneMoves::PLACES[$c->status] ?? ucfirst(str_replace('_', ' ', $c->status)), 'what' => $c->what, 'pence' => (int) $c->pence, 'person' => $c->person, '_to' => ['serial' => $u = route('ra.phones.find', ['q' => $c->serial])],
                '_do' => $row($c->serial, array_values(array_filter([['Open this phone', $u, 'eye', []], $c->status === 'in_stock' && !$c->past ? ['Take this cost off', route('ra.phones.costs.delete', $c->id), 'bin', ['post' => ['_method' => 'DELETE'], 'sure' => 'Take this cost off the phone?']] : null])))]),
            ['keep' => ['list' => $only ? 1 : ''], 'sum' => ['pence'], 'empty' => 'No extra costs yet.']);
        return is_array($list) ? view('ra.phones.costs', $list + ['only' => $only, 'imeis' => implode("\n", array_slice(PhoneStock::serials((string) $r->query('imeis')), 0, 200))]) : $list;
    }

    public function addCosts(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['imeis' => 'required|string|max:20000', 'cost' => 'nullable|string|max:20', 'what' => 'nullable|string|max:120', 'info' => 'nullable|string|max:300']);
        $n = PhoneStock::add($shop, $branches->pluck('id')->all(), (int) $r->user()->id, PhoneStock::serials($d['imeis']), T::pence($d['cost'] ?? '', 'the cost', 'cost') ?: null, T::clean($d['what'] ?? '', 120), trim((string) ($d['info'] ?? '')) === '' ? null : T::clean($d['info'], 300));
        return back()->with('message', "Saved on $n ".($n === 1 ? 'phone.' : 'phones.'));
    }

    public function removeCost(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        PhoneStock::removeCost($shop, $branches->pluck('id')->all(), (int) $r->user()->id, $id);
        return back()->with('message', 'Cost taken off.');
    }

    // ---------------------------------------------------------------- one IMEI

    public function find(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $q = T::clean($r->query('q'), 120);
        return view('ra.phones.find', ['q' => $q, 'h' => $q === '' ? null : PhoneStock::history($shop, $branches->pluck('id')->all(), $q), 'layouts' => RaLabels::layouts($shop)]);
    }

    public function labels(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['units' => 'required|string|max:12000', 'copies' => 'required|integer|min:1|max:20', 'layout' => 'required|string|max:40', 'price' => 'nullable|boolean', 'info' => 'nullable|boolean', 'skip' => 'nullable|integer|min:0|max:64', 'as' => 'nullable|in:csv']);
        $layout = RaLabels::layouts($shop)[$d['layout']] ?? throw ValidationException::withMessages(['layout' => 'Choose a label size.']);
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $d['units'])))));
        if (count($ids) * $d['copies'] > RaLabels::MAX_LABELS) throw ValidationException::withMessages(['copies' => 'Print up to '.RaLabels::MAX_LABELS.' labels at a time.']);
        if (($d['as'] ?? '') === 'csv') {
            // For a label program that reads a file: one line for each phone.
            $units = PhoneStock::dress($shop, PhoneStock::query($shop, $branches->pluck('id')->all())->whereIn('u.id', $ids)->orderBy('u.id')->get());
            abort_if($units->isEmpty(), 404);
            return PhoneSheet::download('labels', ['IMEI', 'Make', 'Model', 'Capacity', 'Grade', 'Colour', 'Extra info', 'Price'], $units->map(fn ($u) => [$u->serial, $u->make, $u->model, $u->capacity, $u->grade, $u->colour, $u->extra_info, $r->boolean('price') && $u->price ? (int) $u->price : null])->all(), 'csv');
        }
        $labels = array_fill(0, (int) ($d['skip'] ?? 0), null);
        foreach (PhoneStock::dress($shop, PhoneStock::query($shop, $branches->pluck('id')->all())->whereIn('u.id', $ids)->orderBy('u.id')->get()) as $u) {
            $line = implode(' · ', array_filter([$u->grade, $u->colour, $r->boolean('info') ? $u->extra_info : null]));
            for ($i = 0; $i < $d['copies']; $i++) $labels[] = ['title' => trim(implode(' ', array_filter([$u->make && stripos($u->model, $u->make) !== 0 ? $u->make : '', $u->model, $u->capacity]))), 'line' => mb_substr($line, 0, 70), 'price' => $r->boolean('price') && $u->price ? T::money($u->price) : null,
                'code' => $u->serial, 'svg' => RaCode128::encodable($u->serial) ? RaCode128::svg($u->serial) : null];
        }
        abort_unless(array_filter($labels), 404);
        T::audit($shop, (int) $r->user()->id, 'labels.printed', ['labels' => count(array_filter($labels)), 'layout' => $d['layout'], 'phones' => count($ids)]);
        return response()->view('ra.labels.print', ['labels' => $labels, 'layout' => $layout, 'layoutKey' => $d['layout']])->header('Cache-Control', 'no-store, private');
    }

    // ---------------------------------------------------------------- bulk sale

    public function sale(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        abort_if($branches->isEmpty(), 403, 'Add a branch first.');
        $branch = (int) $r->query('branch') ?: (int) $branches->first()->id;
        abort_unless($branches->contains('id', $branch), 403);
        $draft = $r->query('draft') && PhoneRules::on() ? PhoneDrafts::open($shop, $branches->pluck('id')->all(), (int) $r->query('draft')) : null;
        $order = PhoneOrders::on() && ($n = (int) ($r->query('order') ?: ($draft['order_id'] ?? 0))) && ($r->query('order') || DB::table('ra_phone_orders')->where('ra_shop_id', $shop)->where('id', $n)->where('status', 'open')->exists()) ? PhoneOrders::forSale($shop, $branches->pluck('id')->all(), $n) : null;
        if ($draft || $order) $branch = $draft['branch'] ?? $order['branch'];
        $people = DB::table('ra_customers')->where('ra_shop_id', $shop)->when(\Illuminate\Support\Facades\Schema::hasColumn('ra_customers', 'merged_into_id'), fn ($q) => $q->whereNull('merged_into_id'))->whereNotIn('id', array_diff(Accounts::gone($shop, 'ra_customer_id'), [(int) ($draft['customer'] ?? 0)]))->orderBy('name')->limit(5000)->get(['id', 'name', 'phone']);
        $was = DB::table('ra_sale_extras as e')->join('ra_sales as s', 's.id', '=', 'e.ra_sale_id')->where('e.ra_shop_id', $shop)->whereNotNull('e.customer_vat_number')->orderBy('e.ra_sale_id')->pluck('e.customer_vat_number', 's.ra_customer_id');
        $rules = PhoneRules::shop($shop);
        $more = PhoneRules::on() && Accounts::on($shop);
        $words = Accounts::on($shop) ? \App\Services\Phones\Invoices::settings($shop) : null;
        return view('ra.phones.sale', ['order' => $order, 'pre' => $draft ?? $order, 'currencies' => Currency::on() ? Currency::LIST : [], 'rates' => Currency::rates($shop), 'uses' => Currency::on() ? DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNotNull('currency')->whereNotNull('ra_customer_id')->pluck('currency', 'ra_customer_id') : collect(), 'banks' => Accounts::on($shop) ? Accounts::banks($shop) : collect(), 'words' => ['bank_details' => $words->bank_details ?? '', 'invoice_terms' => $words->invoice_terms ?? ''], 'draft' => $draft, 'rules' => $rules, 'more' => $more, 'drafts' => $more ? DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches->pluck('id'))->count() : 0, 'dates' => $more && PhoneRules::may($r->user(), 'correct'),
            'suppliers' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_po_supplier_id'))->orderBy('name')->get(['id', 'name']), 'branches' => $branches, 'branch' => $branch, 'people' => $people, 'vatNumbers' => $was, 'taxes' => PhoneSale::taxes($shop, $branch), 'types' => T::SALE_TYPES, 'token' => (string) Str::uuid(), 'max' => (int) config('ra_phone_trade.max_sell')]);
    }

    public function saleFind(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['q' => 'required|string|max:20000', 'customer_id' => 'nullable|integer']);
        return response()->json(PhoneSale::find($shop, $this->at($r, $branches), $d['q'], (int) ($d['customer_id'] ?? 0) ?: null));
    }

    /** What the shop owes this customer, for the payment box. */
    public function saleOwed(Request $r)
    {
        [$shop] = $this->who($r);
        $a = Accounts::on($shop) ? Accounts::forCustomer($shop, (int) $r->validate(['customer_id' => 'required|integer'])['customer_id']) : null;
        return response()->json(['owed' => $a ? max(0, -Accounts::balance($shop, $a)) : 0]);
    }

    public function saleSave(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['token' => 'required|uuid', 'branch_id' => 'required|integer', 'customer_id' => 'nullable|integer', 'sale_type' => 'nullable|in:'.implode(',', T::SALE_TYPES), 'note' => 'nullable|string|max:1000', 'lines' => 'required|array|min:1|max:'.config('ra_phone_trade.max_sell'),
            'lines.*.s' => 'nullable|string|max:120', 'lines.*.i' => 'nullable|integer|min:1', 'lines.*.q' => 'nullable|integer|min:1|max:10000', 'lines.*.p' => 'nullable|string|max:20', 'lines.*.t' => 'nullable|string|max:12', 'discount' => 'nullable|string|max:20', 'discount_type' => 'nullable|in:pounds,percent',
            'charge' => 'nullable|string|max:20', 'charge_name' => 'nullable|string|max:100', 'customer_vat' => 'nullable|string|max:20', 'pay' => 'required|in:cash,card,bank,account,split', 'cash' => 'nullable|string|max:20', 'card' => 'nullable|string|max:20', 'bank' => 'nullable|string|max:20', 'expect' => 'required|integer|min:0',
            'use_credit' => 'nullable|boolean', 'expect_credit' => 'nullable|integer|min:0', 'sold_on' => 'nullable|date_format:Y-m-d', 'draft_id' => 'nullable|integer', 'own' => 'nullable|array|max:2', 'own.*' => 'in:bank,terms', 'own_bank' => 'nullable|string|max:2000', 'own_terms' => 'nullable|string|max:5000', 'order_id' => 'nullable|integer', 'bank_account_id' => 'nullable|integer'] + Currency::FIELDS,
            ['lines.required' => 'Scan at least one phone.', 'lines.max' => 'One sale can hold up to '.config('ra_phone_trade.max_sell').' lines.']);
        $sale = PhoneSale::save($r->user(), $shop, $this->at($r, $branches), $d);
        if (PhoneRules::shop($shop)['after'] === 'clear') {
            $r->session()->flash('message', "Sale #$sale is saved. It is on the Sales list.");
            $r->session()->flash('sold', $sale);
            return response()->json(['url' => route('ra.phones.sale'), 'sale' => $sale]);
        }
        return response()->json(['url' => route('ra.sales.show', $sale)]);
    }
}
