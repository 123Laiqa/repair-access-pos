<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, Currency, PhoneLevels, PhoneList, PhoneNames, PhoneRules, PhoneTrade as T};
use App\Services\RaStaffHours;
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
        $show = $r->validate(['show' => 'nullable|in:low,here,short'])['show'] ?? '';
        $rows = PhoneLevels::models($shop, $this->mine($branches), 30)->filter(fn ($x) => match ($show) { 'low' => $x['is_low'], 'here' => $x['available'] || $x['aside'] || $x['committed'], 'short' => $x['final'] < 0, default => true });
        $list = PhoneList::show($r, 'phone-levels', ['make' => ['Make'], 'model' => ['Model'], 'capacity' => ['Size'], 'sold' => ['Sold in 30 days', 'num'], 'returned' => ['Returned in 30 days', 'num'], 'aside' => ['Set aside', 'num'], 'available' => ['Available', 'num'], 'committed' => ['Committed', 'num'], 'final' => ['Final', 'num'], 'low' => ['Lowest to keep', 'num'], 'state' => ['State']],
            $rows->map(fn ($x) => ['state' => $x['final'] < 0 ? 'Short' : ($x['is_low'] ? 'Low' : '')] + $x + ['_key' => $x['kind']]), ['choices' => ['show' => ['Show', ['' => 'Every model', 'here' => 'In stock or ordered', 'low' => 'Low', 'short' => 'More ordered than here'], $show]], 'sum' => ['sold', 'returned', 'aside', 'available', 'committed', 'final'], 'empty' => $show === 'low' ? 'Nothing is low.' : 'No phones yet.']);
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
        $rows = DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $ids)->where('p.serialized', 0)->where('p.is_active', 1)
            ->when($of, fn ($q) => $q->where('s.quantity', ['plus' => '>', 'none' => '=', 'minus' => '<'][$of], 0))->orderBy('p.name')->limit(PhoneList::MAX)->get(['p.id', 'p.name', 'p.sku', 'p.barcode', 'p.category', 'p.price_pence', 'p.cost_pence', 's.quantity', 'b.name as branch']);
        // The last supplier: a delivery with accessories on it, or else the last purchase order.
        $from = [];
        foreach (DB::table('ra_purchase_order_lines as l')->join('ra_purchase_orders as o', 'o.id', '=', 'l.ra_purchase_order_id')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->where('o.ra_shop_id', $shop)->where('o.status', 'submitted')->orderBy('o.id')->get(['l.ra_product_id as p', 's.name']) as $x) $from[$x->p] = $x->name;
        foreach (DB::table('ra_phone_batch_items as l')->join('ra_phone_batches as o', 'o.id', '=', 'l.ra_phone_batch_id')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->where('o.ra_shop_id', $shop)->orderBy('l.id')->get(['l.ra_product_id as p', 's.name']) as $x) $from[$x->p] = $x->name;
        $list = PhoneList::show($r, 'other-stock', ['name' => ['Item'], 'supplier' => ['Supplier'], 'category' => ['Category'], 'sku' => ['SKU'], 'barcode' => ['Barcode']] + ($branches->count() > 1 ? ['branch' => ['Branch']] : []) + ['quantity' => ['In stock', 'num'], 'cost' => ['Cost each', 'money'], 'price' => ['Sale price', 'money'], 'value' => ['Value at cost', 'money']],
            $rows->map(fn ($p) => ['name' => $p->name, 'supplier' => $from[$p->id] ?? '', 'category' => $p->category, 'sku' => $p->sku, 'barcode' => $p->barcode, 'branch' => $p->branch, 'quantity' => (int) $p->quantity, 'cost' => $p->cost_pence === null ? null : (int) $p->cost_pence, 'price' => (int) $p->price_pence, 'value' => $p->cost_pence === null ? null : (int) $p->cost_pence * (int) $p->quantity]),
            ['choices' => ['count' => ['Count', ['' => 'All', 'plus' => 'Above zero', 'none' => 'Zero', 'minus' => 'Below zero'], $of]] + ($branches->count() > 1 ? ['branch' => ['Branch', ['' => 'All my branches'] + $branches->pluck('name', 'id')->all(), $d['branch'] ?? '']] : []), 'sum' => ['quantity', 'value'], 'empty' => 'No other items here.']);
        return is_array($list) ? view('ra.phones.other', $list) : $list;
    }

    // ---------------------------------------------------------------- own names

    public function nameSave(Request $r)
    {
        [$shop] = $this->who($r);
        $d = $r->validate(['of' => 'required|in:'.implode(',', array_keys(PhoneNames::OF)), 'name' => 'required|string|max:80', 'make' => 'nullable|string|max:80', 'sells' => 'nullable|in:0,1', 'do' => 'nullable|in:add,on,off'], ['name.required' => 'Type the name.']);
        $do = $d['do'] ?? 'add';
        if ($do === 'add') PhoneNames::add($shop, (int) $r->user()->id, $d['of'], $d['name'], $d['make'] ?? '', ($d['sells'] ?? '1') === '1');
        else PhoneNames::switch($shop, (int) $r->user()->id, $d['of'], $d['name'], $d['make'] ?? '', $do === 'off');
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
        $list = PhoneList::show($r, 'user-activity', ['at' => ['When', 'time'], 'person' => ['User'], 'area' => ['Area'], 'what' => ['What happened']], $rows->map(function ($x) use ($team) { [$area, $what] = RaStaffHours::words($x->action); return ['at' => $x->created_at, 'person' => $team[$x->actor_id], 'area' => $area, 'what' => $what]; }),
            ['choices' => ['who' => ['User', ['' => 'Everyone'] + $team->all(), $d['who'] ?? ''], 'from' => ['From', 'date', $from], 'to' => ['To', 'date', $to]], 'empty' => 'Nothing in these dates.']);
        return is_array($list) ? view('ra.phones.people', $list + ['each' => $rows->countBy('actor_id')->mapWithKeys(fn ($n, $id) => [$team[$id] => $n])->sortDesc()]) : $list;
    }

    public function news(Request $r)
    {
        $this->who($r);
        return view('ra.phones.news', ['news' => config('ra_phone_news')]);
    }
}
