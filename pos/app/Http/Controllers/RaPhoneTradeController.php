<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, PhoneDrafts, PhoneRules, PhoneMoves, PhoneSale, PhoneSheet, PhoneStock, PhoneTrade as T};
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
        $columns = array_diff_key(self::COLUMNS, $branches->count() > 1 ? [] : ['branch' => 1]);
        $q = PhoneStock::query($shop, $ids)->when(!$all, fn ($w) => $w->whereIn('u.status', PhoneMoves::owned()))->when($d['place'] ?? null, fn ($w, $v) => $w->where('u.status', $v));
        foreach ($d['f'] ?? [] as $k => $v) if (($v = trim((string) $v)) !== '' && isset($columns[$k]) && $columns[$k][1])
            if ($k === 'place') $q->whereIn('u.status', array_keys(array_filter(PhoneMoves::PLACES + ['sold' => 'Sold', 'returned_to_supplier' => 'Returned to supplier', 'refurbishing' => 'Refurbishing', 'in_transit' => 'In transit'], fn ($n) => stripos($n, $v) !== false)) ?: ['?']);
            else foreach (preg_split('/\s+/', $v) as $w) $q->whereRaw($columns[$k][1]." LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_', ' '], ['!!', '!%', '!_', '%'], $w).'%']);
        $q->orderByDesc('u.id');
        if (!empty($d['format'])) {
            $rows = PhoneStock::dress($shop, (clone $q)->limit(20000)->get());
            return PhoneSheet::download($all ? 'imei-items' : 'imei-stock', array_column($columns, 0), $rows->map(fn ($u) => array_map(fn ($k) => $this->cell($u, $k), array_keys($columns))), $d['format']);
        }
        $page = (clone $q)->paginate((int) ($d['rows'] ?? 50))->withQueryString();
        $page->setCollection(PhoneStock::dress($shop, $page->getCollection()));
        return view('ra.phones.stock', ['page' => $page, 'columns' => $columns, 'all' => $all, 'branches' => $branches, 'branch' => (int) ($d['branch'] ?? 0), 'f' => $d['f'] ?? [], 'rows' => (int) ($d['rows'] ?? 50), 'place' => $d['place'] ?? '', 'places' => $all ? [] : DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->whereIn('status', PhoneMoves::owned())->groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status')->all(), 'layouts' => RaLabels::layouts($shop)]);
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
        $pick = fn (string $c, array $also = []) => (clone $known)->whereNotNull($c)->distinct()->orderBy($c)->limit(400)->pluck($c)->merge($also)->unique(fn ($v) => mb_strtolower($v))->values();
        if ($more === [] || !isset($more['d'])) $more['d'] = ['place' => PhoneRules::shop($shop)['place']];
        return view('ra.phones.add', $more + ['into' => null, 'branches' => $branches, 'suppliers' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->orderBy('name')->get(['id', 'name']), 'vat' => T::vat($shop), 'check' => null, 'd' => [],
            'lists' => ['make' => $pick('make', DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->whereNotNull('brand')->distinct()->orderBy('brand')->limit(100)->pluck('brand')->all()),
                'model' => $pick('model', DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->distinct()->orderBy('model')->limit(600)->pluck('model')->all()), 'grade' => $pick('grade'), 'colour' => $pick('colour'), 'capacity' => $pick('capacity', ['64GB', '128GB', '256GB', '512GB', '1TB'])]]);
    }

    private function details(Request $r): array
    {
        return $r->validate(['branch_id' => 'required|integer', 'supplier_id' => 'nullable|integer', 'new_supplier' => 'nullable|string|max:180', 'reference' => 'nullable|string|max:100', 'received_on' => 'required|date_format:Y-m-d|before_or_equal:'.now('Europe/London')->format('Y-m-d').'|after:2010-01-01',
            'note' => 'nullable|string|max:500', 'supplier_type' => 'nullable|in:'.implode(',', array_keys(PhoneStock::SUPPLIER_TYPES)),
            'expected' => 'nullable|integer|min:1|max:100000', 'place' => 'nullable|in:in_stock,qc,unprocessed', 'delivery_id' => 'nullable|integer']);
    }

    public function check(Request $r, RaSwitchImport $files)
    {
        [$shop, $branches] = $this->who($r);
        $d = $this->details($r);
        $this->at($r, $branches);
        $r->validate(['how' => 'required|in:type,file', 'imeis' => 'nullable|required_if:how,type|string|max:20000', 'file' => 'nullable|required_if:how,file|file|max:5120', 'same' => 'nullable|array', 'same.*' => 'nullable|string|max:300']);
        if ($r->input('how') === 'file') {
            $in = $files->read($r->file('file'));
            $rows = PhoneStock::fromFile($in['headings'], $in['rows']);
        } else $rows = PhoneStock::fromPaste((string) $r->input('imeis'), (array) $r->input('same', []));
        $check = PhoneStock::check($shop, $rows);
        // The list waits on the server for an hour, so a long one isn't cut short by the browser.
        $key = (string) Str::uuid();
        Cache::put("ra-phones-in:$shop:".$r->user()->id.":$key", $rows, 3600);
        return $this->form($shop, $branches, ['check' => $check, 'key' => $key, 'd' => $d, 'into' => empty($d['delivery_id']) ? null : $this->batch($r, $shop, $branches, (int) $d['delivery_id'])]);
    }

    public function save(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $this->details($r);
        $branch = $this->at($r, $branches);
        $key = $r->validate(['key' => 'required|uuid', 'leave_out' => 'nullable|boolean'])['key'];
        $rows = Cache::get("ra-phones-in:$shop:".$r->user()->id.":$key");
        if (!$rows) return redirect()->route('ra.phones.add')->withErrors(['phones' => 'This list waited too long. Add it again. Nothing was saved.']);
        if ($r->boolean('leave_out') && !DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('request_key', $key)->exists()) {
            $check = PhoneStock::check($shop, $rows);
            $rows = array_values(array_intersect_key($rows, array_flip(array_keys(array_filter($check['rows'], fn ($x) => $x['why'] === '')))));
            Cache::put("ra-phones-in:$shop:".$r->user()->id.":$key", $rows, 3600);
        }
        $batch = PhoneStock::save($shop, $branch, (int) $r->user()->id, $rows, $d + ['request_key' => $key]);
        return redirect()->route('ra.phones.delivery', $batch->id)->with('message', empty($d['delivery_id']) ? $batch->unit_count.($batch->unit_count === 1 ? ' phone is' : ' phones are').' in stock. Print their labels below.' : 'Added. This delivery now has '.$batch->unit_count.' phones.');
    }

    public function example(Request $r)
    {
        [$shop] = $this->who($r);
        $heads = array_column(array_diff_key(PhoneStock::FIELDS, T::vat($shop) ? [] : ['tax' => 1]), 0);
        $one = ['Phone', 'Apple', 'iPhone 13', '128GB', '', '', '', '', 'A', 'Midnight', '356938035643809', 18000, 24900, 'New battery', 'Standard'];
        return PhoneSheet::download('phones-to-add', $heads, [array_slice($one, 0, count($heads))]);
    }

    public function deliveries(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $page = DB::table('ra_phone_batches as b')->leftJoin('ra_po_suppliers as s', 's.id', '=', 'b.ra_po_supplier_id')->leftJoin('users as u', 'u.id', '=', 'b.created_by')->leftJoin('ra_branches as r', 'r.id', '=', 'b.ra_branch_id')->where('b.ra_shop_id', $shop)->whereIn('b.ra_branch_id', $branches->pluck('id'))
            ->when($q = T::clean($r->query('q'), 80), fn ($w) => $w->where(fn ($x) => $x->where('s.name', 'like', "%$q%")->orWhere('b.reference', 'like', "%$q%")->orWhere('b.id', $q)))->orderByDesc('b.id')->paginate(50, ['b.*', 's.name as supplier', 'u.name as person', 'r.name as branch'])->withQueryString();
        return view('ra.phones.deliveries', ['page' => $page, 'q' => $q, 'many' => $branches->count() > 1]);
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
        return view('ra.phones.delivery', ['batch' => $batch, 'units' => $units, 'suppliers' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->orderBy('name')->get(['id', 'name']), 'layouts' => RaLabels::layouts($shop), 'margin' => $r->user()->ra_role === 'owner' ? $this->waiting($shop, $id)->count() : 0]);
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
        $q = T::clean($r->query('q'), 80);
        $rows = DB::table('ra_unit_costs as c')->join('ra_serial_units as u', 'u.id', '=', 'c.ra_serial_unit_id')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('users as w', 'w.id', '=', 'c.created_by')->where('c.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $branches->pluck('id'))->whereNull('c.removed_at')
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('u.serial', 'like', "%$q%")->orWhere('c.what', 'like', "%$q%")->orWhere('p.name', 'like', "%$q%")))->orderByDesc('c.id');
        $cols = ['c.id', 'c.created_at', 'c.what', 'c.pence', 'c.past', 'u.serial', 'u.status', 'p.name', 'w.name as person'];
        if ($r->query('format') === 'xlsx') return PhoneSheet::download('extra-costs', ['Date', 'IMEI', 'Item', 'What for', 'Cost', 'Added by'], (clone $rows)->limit(20000)->get($cols)->map(fn ($c) => [substr($c->created_at, 0, 10), $c->serial, $c->name, $c->what, (int) $c->pence, (string) $c->person]));
        return view('ra.phones.costs', ['page' => (clone $rows)->paginate(50, $cols)->withQueryString(), 'q' => $q, 'total' => (int) (clone $rows)->sum('c.pence'), 'imeis' => implode("\n", array_slice(PhoneStock::serials((string) $r->query('imeis')), 0, 200))]);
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
        $d = $r->validate(['units' => 'required|string|max:12000', 'copies' => 'required|integer|min:1|max:20', 'layout' => 'required|string|max:40', 'price' => 'nullable|boolean', 'info' => 'nullable|boolean', 'skip' => 'nullable|integer|min:0|max:64']);
        $layout = RaLabels::layouts($shop)[$d['layout']] ?? throw ValidationException::withMessages(['layout' => 'Choose a label size.']);
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $d['units'])))));
        if (count($ids) * $d['copies'] > RaLabels::MAX_LABELS) throw ValidationException::withMessages(['copies' => 'Print up to '.RaLabels::MAX_LABELS.' labels at a time.']);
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
        if ($draft) $branch = $draft['branch'];
        $people = DB::table('ra_customers')->where('ra_shop_id', $shop)->when(\Illuminate\Support\Facades\Schema::hasColumn('ra_customers', 'merged_into_id'), fn ($q) => $q->whereNull('merged_into_id'))->orderBy('name')->limit(5000)->get(['id', 'name', 'phone']);
        $was = DB::table('ra_sale_extras as e')->join('ra_sales as s', 's.id', '=', 'e.ra_sale_id')->where('e.ra_shop_id', $shop)->whereNotNull('e.customer_vat_number')->orderBy('e.ra_sale_id')->pluck('e.customer_vat_number', 's.ra_customer_id');
        $rules = PhoneRules::shop($shop);
        $more = PhoneRules::on() && Accounts::on($shop);
        return view('ra.phones.sale', ['draft' => $draft, 'rules' => $rules, 'more' => $more, 'drafts' => $more ? DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches->pluck('id'))->count() : 0, 'dates' => $more && PhoneRules::may($r->user(), 'correct'),
            'suppliers' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->orderBy('name')->get(['id', 'name']), 'branches' => $branches, 'branch' => $branch, 'people' => $people, 'vatNumbers' => $was, 'taxes' => PhoneSale::taxes($shop, $branch), 'types' => T::SALE_TYPES, 'token' => (string) Str::uuid(), 'max' => (int) config('ra_phone_trade.max_sell')]);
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
            'use_credit' => 'nullable|boolean', 'expect_credit' => 'nullable|integer|min:0', 'sold_on' => 'nullable|date_format:Y-m-d', 'draft_id' => 'nullable|integer'],
            ['lines.required' => 'Scan at least one phone.', 'lines.max' => 'One sale can hold up to '.config('ra_phone_trade.max_sell').' lines.']);
        $sale = PhoneSale::save($r->user(), $shop, $this->at($r, $branches), $d);
        return response()->json(['url' => route('ra.sales.show', $sale)]);
    }
}
