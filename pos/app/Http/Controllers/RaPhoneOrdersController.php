<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, Currency, PhoneList, PhoneOrders, PhonePdf, PhoneRules, PhoneSale, PhoneSheet, PhoneStock, PhoneTrade as T};
use App\Services\Switching\RaSwitchImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Orders from customers: take the order, pick the phones on a bulk sale, see what is left. */
class RaPhoneOrdersController extends RaPhoneExtrasController
{
    protected function who(Request $r): array
    {
        $w = parent::who($r);
        abort_unless(PhoneOrders::on(), 404);
        return $w;
    }

    private function ids($branches): array
    {
        return $branches->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    public function index(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $done = ($r->validate(['state' => 'nullable|in:open,done'])['state'] ?? 'open') === 'done';
        $bal = Accounts::balances($shop);
        $acc = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->whereNotNull('ra_customer_id')->pluck('id', 'ra_customer_id');
        $rows = DB::table('ra_phone_orders as o')->leftJoin('ra_customers as c', 'c.id', '=', 'o.ra_customer_id')->leftJoin('users as u', 'u.id', '=', 'o.user_id')->where('o.ra_shop_id', $shop)->whereIn('o.ra_branch_id', $this->ids($branches))
            ->when($done, fn ($q) => $q->where('o.status', '!=', 'open'), fn ($q) => $q->where('o.status', 'open'))->orderByDesc('o.id')->limit(PhoneList::MAX)->get(['o.*', 'c.name as customer', 'c.phone', 'u.name as person']);
        $picked = DB::table('ra_phone_order_lines as l')->join('ra_phone_orders as o', 'o.id', '=', 'l.ra_phone_order_id')->where('o.ra_shop_id', $shop)->groupBy('l.ra_phone_order_id')->selectRaw('l.ra_phone_order_id as o, SUM(l.picked) as n')->pluck('n', 'o');
        $cols = ['id' => ['Order'], 'on' => ['Date', 'day'], 'customer' => ['Customer'], 'phone' => ['Contact'], 'quantity' => ['Quantity', 'num'], 'picked' => ['Sent', 'num'], 'goods' => ['Total', 'money'], 'off' => ['Discount', 'money'], 'total' => ['Grand total', 'money'], 'balance' => ['Their balance', 'money'], 'type' => ['Type'], 'note' => ['Note'], 'person' => ['User']];
        $list = PhoneList::show($r, 'orders', $cols + ($done ? ['state' => ['State']] : []), $rows->map(fn ($o) => ['id' => $o->id, 'on' => $o->ordered_on, 'customer' => $o->customer, 'phone' => $o->phone, 'quantity' => (int) $o->quantity, 'picked' => (int) ($picked[$o->id] ?? 0), 'goods' => (int) $o->goods_pence, 'off' => (int) $o->off_pence ?: null, 'total' => $o->goods_pence - $o->off_pence,
            'balance' => $bal[$acc[$o->ra_customer_id] ?? 0] ?? 0, 'type' => $o->sale_type, 'note' => $o->note, 'person' => $o->person, 'state' => $o->status === 'cancelled' ? 'Taken off' : ((int) ($picked[$o->id] ?? 0) < $o->quantity ? 'Closed early' : 'Sent'), '_to' => ['id' => $u = route('ra.phones.order.show', $o->id)],
            '_do' => array_values(array_filter([$done ? null : ['Pick the phones', route('ra.phones.sale', ['order' => $o->id]), 'cart', []], ['Print on A4', route('ra.phones.order.print', $o->id), 'page', ['new' => 1]], ['View or edit', $u, 'pen', []],
                $done ? null : (($picked[$o->id] ?? 0) ? ['Close without the rest', route('ra.phones.order.state', $o->id), 'shut', ['post' => ['open' => 0], 'sure' => 'Close this order without the rest of the phones?']] : ['Take this order off', route('ra.phones.order.state', $o->id), 'bin', ['post' => ['open' => 0], 'sure' => 'Take this order off the list?']])]))]),
            ['keep' => ['state' => $done ? 'done' : ''], 'sum' => ['quantity', 'picked', 'goods', 'off', 'total'], 'empty' => $done ? 'No finished orders yet.' : 'No orders waiting.']);
        return is_array($list) ? view('ra.phones.orders', $list + ['done' => $done]) : $list;
    }

    public function create(Request $r)
    {
        return $this->form($r, null);
    }

    public function show(Request $r, int $id)
    {
        return $this->form($r, $id);
    }

    private function form(Request $r, ?int $id)
    {
        [$shop, $branches] = $this->who($r);
        abort_if($branches->isEmpty(), 403, 'Add a branch first.');
        $o = $id ? PhoneOrders::get($shop, $this->ids($branches), $id) : null;
        $branch = (int) ($o->ra_branch_id ?? $branches->first()->id);
        $left = [];
        if ($o) {
            $ids = PhoneOrders::answers($shop, $o->lines);
            $have = DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereIn('ra_product_id', array_merge([], ...array_values($ids)))->pluck('quantity', 'ra_product_id');
            foreach ($ids as $l => $p) $left[$l] = array_sum(array_map(fn ($i) => (int) ($have[$i] ?? 0), $p));
        }
        $can = !$o || ($o->status === 'open' && !$o->lines->sum('picked'));
        return view('ra.phones.order', ['details' => $this->attributes($r, $shop, $o ? $o->lines->pluck('ra_product_id')->all() : []), 'o' => $o, 'can' => $can, 'stock' => $left, 'branches' => $branches, 'branch' => $branch, 'people' => DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_customer_id'))->orderBy('name')->limit(5000)->get(['id', 'name', 'phone']),
            'uses' => DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNotNull('currency')->whereNotNull('ra_customer_id')->pluck('currency', 'ra_customer_id'), 'rates' => Currency::rates($shop), 'taxes' => PhoneSale::taxes($shop, $branch), 'rules' => PhoneRules::shop($shop), 'key' => (string) Str::uuid(),
            'sales' => $o ? DB::table('ra_phone_order_sales')->where('ra_phone_order_id', $id)->orderBy('ra_sale_id')->pluck('ra_sale_id') : collect()]);
    }

    public function store(Request $r, ?int $id = null)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(Currency::FIELDS + ['branch_id' => 'required|integer', 'customer_id' => 'nullable|integer', 'ordered_on' => 'required|date_format:Y-m-d|after:2010-01-01|before_or_equal:'.now('Europe/London')->format('Y-m-d'), 'sale_type' => 'nullable|in:'.implode(',', T::SALE_TYPES), 'note' => 'nullable|string|max:1000',
            'discount' => 'nullable|string|max:20', 'discount_type' => 'nullable|in:pounds,percent', 'request_key' => 'required|uuid', 'lines' => 'required|array|min:1|max:'.PhoneOrders::MAX, 'lines.*.i' => 'nullable|integer', 'lines.*.q' => 'nullable|integer', 'lines.*.p' => 'nullable|string|max:20', 'lines.*.t' => 'nullable|string|max:12'],
            ['lines.required' => 'Add at least one item.', 'lines.max' => 'One order can hold up to '.PhoneOrders::MAX.' lines.']);
        $n = PhoneOrders::save($shop, $this->ids($branches), $this->at($r, $branches), (int) $r->user()->id, $id, $d);
        $r->session()->flash('message', $id ? 'Order saved.' : "Order $n saved. No stock is held back for it.");
        return response()->json(['url' => route('ra.phones.order.show', $n)]);
    }

    public function state(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $now = PhoneOrders::state($shop, $this->ids($branches), (int) $r->user()->id, $id, (bool) $r->validate(['open' => 'required|boolean'])['open']);
        return back()->with('message', ['open' => 'This order is open again.', 'done' => 'Order closed.', 'cancelled' => 'Order taken off the list. Stock was not touched.'][$now]);
    }

    private function attributes(Request $r, int $shop, array $ids): array
    {
        if (!$ids || !\App\Services\Phones\OldWords::for($r->user())) return [];
        return DB::table('ra_phone_products')->where('ra_shop_id', $shop)->whereIn('ra_product_id', array_unique($ids))
            ->get(['ra_product_id', 'type', 'make', 'model', 'grade'])->keyBy('ra_product_id')->all();
    }

    private function orderRows(Request $r, int $shop, array $rows)
    {
        $attributes = $this->attributes($r, $shop, array_column($rows, 'i'));
        foreach ($rows as $index => $row) {
            if (isset($attributes[$row['i']])) $rows[$index]['details'] = $attributes[$row['i']];
        }
        return response()->json(['rows' => $rows]);
    }

    public function find(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $q = T::clean($r->validate(['q' => 'required|string|max:80', 'branch_id' => 'required|integer'])['q'], 80);
        return $this->orderRows($r, $shop, mb_strlen($q) < 2 ? [] : PhoneOrders::find($shop, $this->at($r, $branches), $q));
    }

    /** A phone the shop has not had before. Only its name is made; no stock is added. */
    public function item(Request $r)
    {
        [$shop] = $this->who($r);
        $d = $r->validate(['make' => 'required|string|max:80', 'model' => 'required|string|max:120', 'capacity' => 'nullable|string|max:30', 'grade' => 'nullable|string|max:80', 'colour' => 'nullable|string|max:80']);
        return $this->orderRows($r, $shop, [$this->row(DB::transaction(fn () => PhoneStock::product($shop, ['sale' => 0] + PhoneStock::check($shop, [$d + ['type' => 'Phone', 'imei' => '356938035643809']])['rows'][0])), 1, null, null)]);
    }

    private function row(int $id, int $q, ?int $minor, ?string $tax): array
    {
        $p = DB::table('ra_products')->where('id', $id)->first(['id', 'name', 'price_pence']);
        return ['i' => (int) $p->id, 'name' => $p->name, 'p' => (int) $p->price_pence, 'typed' => $minor, 'q' => $q, 't' => $tax, 'stock' => null];
    }

    /** Lines from Excel, shown on the order before anything is saved. */
    public function file(Request $r, RaSwitchImport $files)
    {
        [$shop] = $this->who($r);
        $r->validate(['file' => 'required|file|max:5120']);
        $in = $files->read($r->file('file'));
        return $this->orderRows($r, $shop, DB::transaction(fn () => array_map(fn ($l) => $this->row($l['id'], $l['quantity'], $l['pence'], $l['tax']), self::fromFile($shop, $in, PhoneOrders::MAX))));
    }

    public function sample(Request $r)
    {
        [$shop] = $this->who($r);
        $n = T::vat($shop) ? 9 : 8;
        return PhoneSheet::download('order-from-customer', array_slice(['Type', 'Make', 'Model', 'Capacity', 'Grade', 'Colour', 'Quantity', 'Price', 'Tax'], 0, $n), [array_slice(['Phone', 'Apple', 'iPhone 13', '128GB', 'A', 'Midnight', '5', 24900, 'Standard'], 0, $n)]);
    }

    public function print(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $o = PhoneOrders::get($shop, $this->ids($branches), $id);
        $p = new PhonePdf('Order '.$id.'. Not an invoice.', \App\Services\Phones\Words::paper($shop, $o->ra_customer_id));
        $p->text(40, 790, 'Order '.$id, 22, true);
        $p->text(555, 794, (string) DB::table('ra_shops')->where('id', $shop)->value('name'), 12, true, 'r');
        $p->text(555, 778, \Carbon\Carbon::parse($o->ordered_on)->format('d M Y'), 9, false, 'r');
        $p->y = 752;
        $p->para('For '.DB::table('ra_customers')->where('id', $o->ra_customer_id)->value('name'), 11, true);
        if ($o->note) $p->para($o->note);
        $p->para('This is not an invoice. No phones are held back for this order.', 9);
        $p->y -= 8;
        $m = fn (int $v) => Currency::money($v, $o->currency);
        $p->table([['Item', 275], ['Ordered', 55, 'r'], ['Sent', 45, 'r'], ['Price', 65, 'r'], ['Total', 75, 'r']], $o->lines->map(fn ($l) => [$l->name, (string) $l->quantity, (string) $l->picked, $m((int) $l->price_minor), $m($l->price_minor * $l->quantity)])->all());
        $sum = (int) $o->lines->sum(fn ($l) => $l->price_minor * $l->quantity);
        $off = $o->discount === null ? 0 : ($o->discount_type === 'percent' ? intdiv($sum * (int) round((float) $o->discount * 100) + 5000, 10000) : (int) Currency::minor($o->discount));
        $p->room(50);
        if ($off) { $p->text(555, $p->y, 'Discount: '.$m($off), 10, false, 'r'); $p->y -= 16; }
        $p->text(555, $p->y, 'Total: '.$m($sum - $off), 12, true, 'r');
        if ($o->currency) { $p->y -= 15; $p->text(555, $p->y, T::money($o->goods_pence - $o->off_pence).' at '.Currency::rate((int) $o->rate_micro).' to £1', 9, false, 'r'); }
        return response($p->out(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="order-'.$id.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
