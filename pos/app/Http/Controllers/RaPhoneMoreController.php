<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, Currency, PhoneLevels, PhoneList, PhoneNames, PhoneRules, PhoneTrade as T};
use App\Services\{RaLabels, RaStaffHours};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};

/** Phone traders: stock against orders, other items by supplier, own names, trade prices, what an order to a supplier says, who did what, and what is new. */
class RaPhoneMoreController extends RaPhoneExtrasController
{
    protected function who(Request $r): array
    {
        $x = parent::who($r);
        abort_unless(PhoneNames::on(), 404);
        return $x;
    }

    private function mine($branches): array
    {
        return $branches->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    // ---------------------------------------------------------------- stock against orders

    public function levels(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $matched = \App\Services\Phones\OldWords::for($r->user());
        $show = $r->validate(['show' => 'nullable|in:low,here,short'.($matched ? ',available,empty' : '')])['show'] ?? '';
        $rows = PhoneLevels::models($shop, $this->mine($branches), 30, $matched)->filter(fn ($x) => match ($show) { 'available' => $x['available'] > 0, 'empty' => $x['available'] <= 0, 'low' => $x['is_low'], 'here' => $x['available'] || $x['aside'] || $x['committed'], 'short' => $x['final'] < 0, default => true });
        $list = PhoneList::show($r, 'phone-levels', ($matched ? ['type' => ['Type'], 'grade' => ['Grade'], 'colour' => ['Colour']] : []) + ['make' => ['Make'], 'model' => ['Model'], 'capacity' => ['Size'], 'sold' => ['Sold in 30 days', 'num'], 'returned' => ['Returned in 30 days', 'num'], 'aside' => ['Set aside', 'num'], 'available' => ['Available', 'num'], 'committed' => ['Committed', 'num'], 'final' => ['Final', 'num'], 'low' => ['Lowest to keep', 'num'], 'state' => ['State']],
            $rows->map(fn ($x) => ['state' => $x['final'] < 0 ? 'Short' : ($x['is_low'] ? 'Low' : '')] + $x + ['_key' => $x['kind']]), ['choices' => ['show' => ['Show', ['' => 'Every model', 'here' => 'In stock or ordered', 'low' => 'Low', 'short' => 'More ordered than here'] + ($matched ? ['available' => 'In stock', 'empty' => 'Out of stock'] : []), $show]], 'sum' => ['sold', 'returned', 'aside', 'available', 'committed', 'final'], 'empty' => $show === 'low' ? 'Nothing is low.' : 'No phones yet.']);
        return is_array($list) ? view('ra.phones.levels', $list) : $list;
    }

    public function levelsSave(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['kind' => 'required|string|size:20', 'low' => 'nullable|integer|min:0|max:100000']);
        $x = PhoneLevels::models($shop, $this->mine($branches))->firstWhere('kind', $d['kind']) ?? abort(404);
        $n = ($d['low'] ?? '') === '' ? null : (int) $d['low'];
        PhoneLevels::put($shop, (int) $r->user()->id, 'low', $d['kind'], trim($x['make'].' '.$x['model'].' '.$x['capacity']), $n);
        return response()->json(['message' => $n === null ? 'No lowest number.' : "Saved. You will see it here when $n or fewer are left."]);
    }

    /** The trade price of one kind on the Phone prices page. An empty box takes it off. */
    public function tradePrice(Request $r, RaPhoneDeskController $desk)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['key' => 'required|string|size:20', 'price' => 'nullable|string|max:16']);
        $g = $desk->kinds($shop, $this->mine($branches))[$d['key']] ?? T::no('These phones are not in stock any more. Reload the page.', 'price');
        $p = T::pence($d['price'] ?? '', 'the trade price', 'price');
        PhoneLevels::put($shop, (int) $r->user()->id, 'trade', $d['key'], (string) $g[0]->group, $p);
        return response()->json(['price' => $p === null ? '' : number_format($p / 100, 2, '.', ''), 'message' => $p === null ? 'No trade price.' : 'Trade price '.T::money($p).'.']);
    }

    // ---------------------------------------------------------------- things without an IMEI

    public function other(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['count' => 'nullable|in:plus,none,minus', 'branch' => 'nullable|integer']);
        $ids = $this->mine($branches);
        if (!empty($d['branch'])) { abort_unless(in_array((int) $d['branch'], $ids, true), 403); $ids = [(int) $d['branch']]; }
        $of = $d['count'] ?? '';
        if (in_array($view = $r->query('view'), ['stock', 'rates'], true)) {
            abort_unless(\App\Services\Phones\OldWords::for($r->user()), 404);
            abort_unless(\App\Services\Phones\PhoneMenu::otherAllowed($r->user(), $view, \App\Support\RaShopFeatures::states($shop)), 403);
            $rates = $view === 'rates';
            $query = DB::table('ra_products as p')->where('p.ra_shop_id', $shop)->where('p.serialized', 0)->where('p.is_active', 1)
                ->orderBy('p.name')->orderBy('p.id')->limit(PhoneList::MAX);
            $cols = ['id' => ['Product ID'], 'name' => ['Item'], 'sku' => ['SKU'], 'barcode' => ['Barcode'], 'category' => ['Type']];
            $fields = ['p.id', 'p.name', 'p.sku', 'p.barcode', 'p.category', 'p.price_pence as price'];
            $options = ['keep' => ['view' => $view]];
            if (!$rates) {
                $query->join('ra_stocks as s', 's.ra_product_id', '=', 'p.id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
                    ->where('s.ra_shop_id', $shop)->where('b.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $ids)->orderBy('b.id');
                $fields = [...$fields, 's.updated_at as updated', 'b.name as location', 's.quantity'];
                $cols = ['updated' => ['Stock updated', 'time']] + $cols + ['location' => ['Location'], 'quantity' => ['Quantity', 'num']];
                $options['sum'] = ['quantity'];
                $options['choices'] = ['branch' => ['Location', ['' => 'My locations'] + $branches->pluck('name', 'id')->all(), $d['branch'] ?? '']];
            }
            $cols['price'] = ['Sale price', 'money'];
            $list = PhoneList::show($r, 'non-imei-'.$view, $cols, $query->get($fields)->map(fn ($x) => (array) $x), $options);
            return is_array($list) ? view('ra.phones.matched_list', $list + [
                'title' => $rates ? 'Non-IMEI rates' : 'Non-IMEI stock',
                'description' => $rates ? 'Current sale prices for active products.' : 'Recorded counts by location for active products.',
            ]) : $list;
        }
        if ($r->query('catalogue') === '1') {
            abort_unless(\App\Services\Phones\OldWords::for($r->user()), 404);
            abort_unless(\App\Services\RaSearchIndex::may('ra.products', $r->user(), \App\Support\RaShopFeatures::states($shop)), 403);
            $query = DB::table('ra_products as p')->where('p.ra_shop_id', $shop)->where('p.serialized', 0)
                ->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')
                ->leftJoin('ra_catalog_devices as v', 'v.id', '=', 'd.device_id')
                ->select(['p.id', 'p.created_at', 'p.barcode', 'p.category', 'p.name', 'p.is_active',
                    'd.brand', 'v.brand as device_brand', 'v.model', 'd.condition', 'd.storage_gb', 'd.colour'])
                ->selectSub(DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)
                    ->whereColumn('ra_product_id', 'p.id')->selectRaw('SUM(quantity)'), 'quantity')
                ->orderBy('p.name')->orderBy('p.id')->limit(PhoneList::MAX);
            $cols = ['id' => ['ID'], 'created' => ['Created', 'day'], 'barcode' => ['Barcode'], 'category' => ['Type'],
                'make' => ['Manufacturer'], 'model' => ['Model'], 'grade' => ['Grade'], 'capacity' => ['Capacity'],
                'colour' => ['Colour'], 'quantity' => ['Quantity', 'num'], 'active' => ['Active'], 'name' => ['Item']];
            $data = $query->get()->map(fn ($x) => ['id' => $x->id, 'created' => $x->created_at, 'barcode' => $x->barcode,
                'category' => $x->category, 'make' => $x->brand ?: $x->device_brand, 'model' => $x->model, 'grade' => $x->condition,
                'capacity' => $x->storage_gb ? $x->storage_gb.' GB' : '', 'colour' => $x->colour, 'quantity' => $x->quantity,
                'active' => $x->is_active ? 'Yes' : 'No', 'name' => $x->name]);
            $list = PhoneList::show($r, 'non-imei-catalogue', $cols, $data, [
                'keep' => ['catalogue' => 1, 'branch' => $d['branch'] ?? ''], 'sum' => ['quantity']]);
            return is_array($list) ? view('ra.phones.matched_list', $list + ['title' => 'All Non-IMEI items',
                'description' => 'Product catalogue with quantities in your selected branches. Blank means no count is recorded.']) : $list;
        }
        $rows = DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $ids)->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->leftJoin('ra_catalog_devices as v', 'v.id', '=', 'd.device_id')->where('p.serialized', 0)->where('p.is_active', 1)
            ->when($of, fn ($q) => $q->where('s.quantity', ['plus' => '>', 'none' => '=', 'minus' => '<'][$of], 0))->orderBy('p.name')->limit(PhoneList::MAX)->get(['p.id', 'p.name', 'p.sku', 'p.barcode', 'p.category', 'p.price_pence', 'p.cost_pence', 's.quantity', 'b.name as branch', 'b.id as at', DB::raw('COALESCE(d.brand, v.brand) as make'), 'v.model', 'd.storage_gb', 'd.condition as grade', 'd.colour'])->unique(fn ($p) => $p->id.'-'.$p->at)->values();
        $stars = array_flip(PhoneRules::shop($shop)['favourites']);
        // The last supplier: a delivery with accessories on it, or else the last purchase order.
        $from = [];
        foreach (DB::table('ra_purchase_order_lines as l')->join('ra_purchase_orders as o', 'o.id', '=', 'l.ra_purchase_order_id')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->where('o.ra_shop_id', $shop)->where('o.status', 'submitted')->orderBy('o.id')->get(['l.ra_product_id as p', 's.name']) as $x) $from[$x->p] = $x->name;
        foreach (DB::table('ra_phone_batch_items as l')->join('ra_phone_batches as o', 'o.id', '=', 'l.ra_phone_batch_id')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->where('o.ra_shop_id', $shop)->orderBy('l.id')->get(['l.ra_product_id as p', 's.name']) as $x) $from[$x->p] = $x->name;
        $list = PhoneList::show($r, 'other-stock', ['name' => ['Item'], 'supplier' => ['Supplier'], 'category' => ['Category'], 'make' => ['Make'], 'model' => ['Model'], 'capacity' => ['Capacity'], 'grade' => ['Grade'], 'colour' => ['Colour'], 'sku' => ['SKU'], 'barcode' => ['Barcode']] + ($branches->count() > 1 ? ['branch' => ['Branch']] : []) + ['quantity' => ['In stock', 'num'], 'cost' => ['Cost each', 'money'], 'price' => ['Sale price', 'money'], 'value' => ['Value at cost', 'money']],
            $rows->map(fn ($p) => ['_tick' => $p->id.'-'.$p->at, '_do' => [isset($stars[$p->id]) ? ['Take off the till favourites', route('ra.phones.favourite'), 'starred', ['post' => ['product_id' => $p->id, 'on' => 0]]] : ['Make it a till favourite', route('ra.phones.favourite'), 'star', ['post' => ['product_id' => $p->id, 'on' => 1]]]], 'make' => $p->make, 'model' => $p->model, 'capacity' => $p->storage_gb ? str_replace(' ', '', \App\Services\DevicePrices\RaDevicePriceSheet::size((int) $p->storage_gb)) : '', 'grade' => $p->grade, 'colour' => $p->colour, 'name' => $p->name, 'supplier' => $from[$p->id] ?? '', 'category' => $p->category, 'sku' => $p->sku, 'barcode' => $p->barcode, 'branch' => $p->branch, 'quantity' => (int) $p->quantity, 'cost' => $p->cost_pence === null ? null : (int) $p->cost_pence, 'price' => (int) $p->price_pence, 'value' => $p->cost_pence === null ? null : (int) $p->cost_pence * (int) $p->quantity]),
            ['choices' => ['count' => ['Count', ['' => 'All', 'plus' => 'Above zero', 'none' => 'Zero', 'minus' => 'Below zero'], $of]] + ($branches->count() > 1 ? ['branch' => ['Branch', ['' => 'All my branches'] + $branches->pluck('name', 'id')->all(), $d['branch'] ?? '']] : []), 'sum' => ['quantity', 'value'], 'empty' => 'No other items here.']);
        return is_array($list) ? view('ra.phones.other', $list + ['layouts' => RaLabels::layouts($shop)]) : $list;
    }

    /** A product in the favourites row on the till, or taken off it. */
    public function favourite(Request $r)
    {
        [$shop] = $this->who($r);
        $d = $r->validate(['product_id' => 'required|integer', 'on' => 'required|boolean']);
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $d['product_id'])->first(['id', 'name']) ?? abort(404);
        $ids = DB::transaction(function () use ($shop, $r, $p) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $ids = array_values(array_diff(array_map('intval', PhoneRules::shop($shop)['favourites']), [(int) $p->id]));
            if ($r->boolean('on')) $ids[] = (int) $p->id;
            if (count($ids) > 40) T::no('Up to 40 favourites. Take one off first.', 'product_id');
            PhoneRules::put($shop, (int) $r->user()->id, ['favourites' => $ids]);
            return $ids;
        }, 3);
        $say = $p->name.($r->boolean('on') ? ' is a favourite on the till.' : ' is no longer a favourite.');
        return $r->expectsJson() ? response()->json(['ids' => $ids, 'message' => $say]) : back()->with('message', $say);
    }

    /** Labels for the ticked accessories, one page in the shop's own label size. */
    public function otherLabels(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['items' => 'required|array|min:1|max:'.RaLabels::MAX_LABELS, 'items.*' => 'string|max:30', 'copies' => 'required|in:one,stock,own', 'own' => 'nullable|required_if:copies,own|integer|min:1|max:200', 'layout' => 'required|string|max:40', 'skip' => 'nullable|integer|min:0|max:64', 'price' => 'nullable|boolean'], ['items.required' => 'Tick at least one item first.']);
        $layout = RaLabels::layouts($shop)[$d['layout']] ?? T::no('Choose a label size.', 'layout');
        // Each tick is one item at one branch.
        $want = []; $mine = $this->mine($branches);
        foreach (array_unique($d['items']) as $x) if (preg_match('/^(\d+)-(\d+)$/D', $x, $m) && in_array((int) $m[2], $mine, true)) $want[(int) $m[1]][] = (int) $m[2];
        $here = DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->where('s.ra_shop_id', $shop)->where('p.serialized', 0)->whereIn('s.ra_product_id', array_keys($want))->get(['s.ra_product_id', 's.ra_branch_id', 's.quantity']);
        $n = [];
        foreach ($want as $id => $at) if (($rows = $here->where('ra_product_id', $id)->whereIn('ra_branch_id', $at))->isNotEmpty()) $n[$id] = match ($d['copies']) { 'one' => 1, 'own' => (int) $d['own'], default => max(0, (int) $rows->sum('quantity')) };
        $total = array_sum($n);
        if (!$total) T::no('None of the ticked items is in stock, so there is nothing to print.', 'items');
        if ($total + (int) ($d['skip'] ?? 0) > RaLabels::MAX_LABELS || max($n) > 200) T::no('That is '.$total.' labels. Print up to '.RaLabels::MAX_LABELS.' at a time, and up to 200 of one item.', 'items');
        T::audit($shop, (int) $r->user()->id, 'labels.printed', ['labels' => $total, 'layout' => $d['layout'], 'items' => count($n)]);
        return response()->view('ra.labels.print', ['labels' => RaLabels::build($shop, $n, [], $r->boolean('price'), (int) ($d['skip'] ?? 0)), 'layout' => $layout, 'layoutKey' => $d['layout']])->header('Cache-Control', 'no-store, private');
    }

    // ---------------------------------------------------------------- own names

    public function nameSave(Request $r)
    {
        [$shop] = $this->who($r);
        $d = $r->validate(['of' => 'required|in:'.implode(',', array_keys(PhoneNames::OF)), 'name' => 'required|string|max:80', 'make' => 'nullable|string|max:80', 'sells' => 'nullable|in:0,1', 'do' => 'nullable|in:add,on,off,rename', 'to' => 'nullable|required_if:do,rename|string|max:80'], ['name.required' => 'Type the name.', 'to.required_if' => 'Type the new name.']);
        $do = $d['do'] ?? 'add';
        if ($do === 'add') PhoneNames::add($shop, (int) $r->user()->id, $d['of'], $d['name'], $d['make'] ?? '', ($d['sells'] ?? '1') === '1');
        elseif ($do === 'rename') {
            $n = PhoneNames::rename($shop, (int) $r->user()->id, $d['of'], $d['name'], $d['make'] ?? '', $d['to']);
            return redirect()->route('ra.phones.names', ['of' => $d['of']])->with('message', $d['name'].' is now '.T::clean($d['to'], 80).($n ? ", on $n ".($n === 1 ? 'kind of phone' : 'kinds of phone') : '').'. Past sales keep the old words.');
        } else PhoneNames::switch($shop, (int) $r->user()->id, $d['of'], $d['name'], $d['make'] ?? '', $do === 'off');
        return redirect()->route('ra.phones.names', ['of' => $d['of']])->with('message', $d['name'].['add' => ' added.', 'on' => ' is offered on forms again.', 'off' => ' is no longer offered on forms.'][$do]);
    }

    // ---------------------------------------------------------------- what an order to a supplier says

    public const TYPES = ['Phones', 'Accessories', 'Parts', 'Mixed'];
    public const VAT = ['none' => 'Not shown', 'added' => 'Added on top, 20%', 'included' => 'Already in the prices, 20%'];

    private function order(Request $r, int $id): array
    {
        [$shop, $branches] = $this->who($r);
        $o = DB::table('ra_purchase_orders as o')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->where('o.ra_shop_id', $shop)->whereIn('o.ra_branch_id', $this->mine($branches))->where('o.id', $id)->first(['o.*', 's.name as supplier']) ?? abort(404);
        return [$shop, $o, (int) DB::table('ra_purchase_order_lines')->where('ra_purchase_order_id', $id)->sum(DB::raw('unit_cost_pence * quantity'))];
    }

    /** Every order to a supplier with what is on its paper, how much has come in and what it comes to. */
    public function purchases(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $state = $r->validate(['state' => 'nullable|in:draft,submitted,cancelled'])['state'] ?? '';
        $rows = DB::table('ra_purchase_orders as o')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->join('ra_branches as b', 'b.id', '=', 'o.ra_branch_id')->leftJoin('users as u', 'u.id', '=', 'o.created_by')->leftJoin('ra_phone_order_papers as x', 'x.ra_purchase_order_id', '=', 'o.id')
            ->where('o.ra_shop_id', $shop)->whereIn('o.ra_branch_id', $this->mine($branches))->when($state, fn ($q) => $q->where('o.status', $state))->orderByDesc('o.id')->limit(3000)
            ->get(['o.*', 's.name as supplier', 's.phone', 's.email', 'b.name as branch', 'u.name as person', 'x.type', 'x.ordered_on', 'x.currency', 'x.discount_pence', 'x.vat', 'x.delivery_note']);
        $sum = $got = collect(); $in = [];
        foreach ($rows->chunk(500) as $some) {
            $sum = $sum->union(DB::table('ra_purchase_order_lines')->whereIn('ra_purchase_order_id', $some->pluck('id'))->groupBy('ra_purchase_order_id')->selectRaw('ra_purchase_order_id as o, COUNT(*) as n, SUM(quantity) as q, SUM(quantity * unit_cost_pence) as p')->get()->keyBy('o'));
            $in += app(\App\Services\RaPurchaseOrderPresentation::class)->fulfilment($shop, $some);
        }
        $list = PhoneList::show($r, 'purchase-orders', ['reference' => ['Order'], 'on' => ['Date', 'day'], 'type' => ['Type'], 'supplier' => ['Supplier'], 'contact' => ['Contact'], 'branch' => ['Branch'], 'lines' => ['Lines', 'num'], 'quantity' => ['Quantity', 'num'], 'received' => ['Received', 'num'], 'left' => ['Still to come', 'num'], 'goods' => ['Items', 'money'], 'discount' => ['Discount', 'money'], 'vat' => ['VAT', 'money'], 'total' => ['Total', 'money'], 'currency' => ['Currency'], 'expected' => ['Expected', 'day'], 'delivery' => ['Delivery'], 'note' => ['Note'], 'person' => ['User'], 'state' => ['State']],
            $rows->map(function ($o) use ($sum, $in) {
                $goods = (int) ($sum[$o->id]->p ?? 0); $less = min($goods, (int) $o->discount_pence); $net = $goods - $less; $f = $in[(int) $o->id] ?? null;
                $vat = match ($o->vat ?? 'none') { 'added' => intdiv($net * 20 + 50, 100), 'included' => intdiv($net + 3, 6), default => null };
                return ['reference' => $o->reference, 'on' => $o->ordered_on ?: \Carbon\CarbonImmutable::parse($o->created_at, 'UTC')->setTimezone('Europe/London')->format('Y-m-d'), 'type' => $o->type, 'supplier' => $o->supplier, 'contact' => $o->phone ?: $o->email, 'branch' => $o->branch, 'lines' => (int) ($sum[$o->id]->n ?? 0), 'quantity' => (int) ($sum[$o->id]->q ?? 0), 'received' => (int) ($f['received'] ?? 0), 'left' => $o->status === 'submitted' ? (int) ($f['receipt_remaining'] ?? 0) : null,
                    'goods' => $goods, 'discount' => $less ?: null, 'vat' => $vat, 'total' => $net + ($o->vat === 'added' ? $vat : 0), 'currency' => $o->currency ?: 'GBP', 'expected' => $o->expected_delivery_on ?? null, 'delivery' => $o->delivery_note, 'note' => $o->notes, 'person' => $o->person, 'state' => $o->status === 'submitted' ? ($f['label'] ?? 'Sent') : ucfirst($o->status),
                    '_small' => ['vat' => $o->vat === 'included' ? 'Already in the total' : ''], '_to' => ['reference' => route('ra.po.show', $o->id)],
                    '_do' => [['View '.$o->reference, route('ra.po.show', $o->id), 'eye', []], ['Paper for the supplier', route('ra.phones.order.pdf', $o->id), 'page', ['new' => 1]], ['Type, date, discount and VAT', route('ra.phones.order.paper', $o->id), 'pen', []]]];
            }), ['choices' => ['state' => ['Show', ['' => 'All', 'draft' => 'Drafts', 'submitted' => 'Sent', 'cancelled' => 'Cancelled'], $state]], 'sum' => ['quantity', 'received', 'left', 'total'], 'empty' => 'No orders to suppliers yet.']);
        return is_array($list) ? view('ra.phones.purchases', $list) : $list;
    }

    public function orderPaper(Request $r, int $id)
    {
        [$shop, $o, $goods] = $this->order($r, $id);
        return view('ra.phones.order_paper', ['o' => $o, 'goods' => $goods, 'x' => DB::table('ra_phone_order_papers')->where('ra_purchase_order_id', $id)->first(), 'rates' => Currency::rates($shop)]);
    }

    public function orderPaperSave(Request $r, int $id)
    {
        [$shop, , $goods] = $this->order($r, $id);
        $d = $r->validate(['type' => 'nullable|in:'.implode(',', self::TYPES), 'ordered_on' => 'nullable|date_format:Y-m-d|after:2010-01-01|before:2100-01-01', 'discount' => 'nullable|string|max:16', 'vat' => 'required|in:'.implode(',', array_keys(self::VAT)), 'delivery_note' => 'nullable|string|max:400'] + Currency::FIELDS);
        $less = T::pence($d['discount'] ?? '', 'the discount', 'discount') ?? 0;
        if ($less > $goods) T::no('The discount is more than the order.', 'discount');
        $cur = Currency::chosen($shop, $d);
        DB::table('ra_phone_order_papers')->updateOrInsert(['ra_purchase_order_id' => $id], ['ra_shop_id' => $shop, 'type' => $d['type'] ?? null, 'ordered_on' => $d['ordered_on'] ?? null, 'currency' => $cur[0] ?? null, 'rate_micro' => $cur[1] ?? null, 'discount_pence' => $less, 'vat' => $d['vat'],
            'delivery_note' => trim((string) ($d['delivery_note'] ?? '')) ?: null, 'updated_by' => $r->user()->id, 'updated_at' => now()]);
        T::audit($shop, (int) $r->user()->id, 'phones.order_paper', ['order' => $id, 'discount_pence' => $less, 'vat' => $d['vat'], 'currency' => $cur[0] ?? null]);
        return redirect()->route('ra.phones.order.paper', $id)->with('message', 'Saved. It is on the paper for the supplier.');
    }

    // ---------------------------------------------------------------- accounts

    public function accountRemove(Request $r, int $id)
    {
        [$shop] = $this->who($r);
        $back = $r->boolean('back');
        Accounts::remove((int) $r->user()->id, $shop, $id, !$back);
        return $back ? redirect()->route('ra.accounts.show', $id)->with('message', 'The account is back on your lists.') : redirect()->route('ra.accounts')->with('message', 'The account is deleted from your lists. Its past sales and payments stay in your books. To bring it back, show Deleted.');
    }

    // ---------------------------------------------------------------- who did what

    public function people(Request $r)
    {
        [$shop] = $this->who($r);
        $today = now('Europe/London')->format('Y-m-d');
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d|after:2010-01-01', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'who' => 'nullable|integer']);
        $to = $d['to'] ?? $today; $from = $d['from'] ?? \Carbon\CarbonImmutable::parse($to)->subDays(6)->format('Y-m-d');
        if ($from > $to) $from = $to;
        $team = DB::table('users')->where('ra_shop_id', $shop)->orderBy('name')->pluck('name', 'id');
        $rows = DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->whereIn('actor_id', $team->keys())->when($d['who'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->where('created_at', '>=', \App\Services\Phones\PhoneMoves::day($from))->where('created_at', '<', \App\Services\Phones\PhoneMoves::day($to, 1))->orderByDesc('id')->limit(PhoneList::MAX)->get(['action', 'created_at', 'actor_id']);
        $audit = \App\Services\Phones\OldWords::for($r->user()) && $r->user()->ra_role === 'owner';
        $list = PhoneList::show($r, 'user-activity', ($audit ? ['actor' => ['Staff account ID'], 'action' => ['Action'], 'ip' => ['IP address']] : []) + ['at' => ['When', 'time'], 'person' => ['User'], 'area' => ['Area'], 'what' => ['What happened']], $rows->map(function ($x) use ($team) { [$area, $what] = RaStaffHours::words($x->action); return [
                'actor' => $x->actor_id, 'action' => preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $x->action) ? $x->action : 'Unavailable',
                'ip' => 'Unavailable', 'at' => $x->created_at, 'person' => $team[$x->actor_id], 'area' => $area, 'what' => $what]; }),
            ['choices' => ['who' => ['User', ['' => 'Everyone'] + $team->all(), $d['who'] ?? ''], 'from' => ['From', 'date', $from], 'to' => ['To', 'date', $to]], 'empty' => 'Nothing in these dates.']);
        return is_array($list) ? view('ra.phones.people', $list + ['each' => $rows->countBy('actor_id')->mapWithKeys(fn ($n, $id) => [$team[$id] => $n])->sortDesc()]) : $list;
    }

    public function news(Request $r)
    {
        $this->who($r);
        return view('ra.phones.news', ['news' => config('ra_phone_news')]);
    }
}
