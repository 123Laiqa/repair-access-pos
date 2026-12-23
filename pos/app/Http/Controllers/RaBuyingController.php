<?php

namespace App\Http\Controllers;

use App\Services\RaBuying as B;
use App\Services\RaEstimates as S;
use App\Services\RaGiftCards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RaBuyingController extends Controller
{
    private const MONEY = 'regex:/^\d{1,7}(\.\d{1,2})?$/';

    public function __construct(private RaGiftCards $access) {}

    /** @return array{int, array<int, string>} */
    private function actor(Request $r): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), ['owner', 'manager']);
        abort_unless(B::enabled($shop), 403, 'Buying tools are switched off for this shop.');
        return [$shop, DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all()];
    }

    public function low(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        abort_unless($branches, 403);
        $branch = (int) $r->query('branch') ?: array_key_first($branches);
        abort_unless(isset($branches[$branch]), 403);
        return view('ra.buying.low', ['rows' => B::low($shop, $branch), 'branch' => $branch, 'branches' => $branches, 'suppliers' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->orderBy('name')->pluck('name', 'id'),
            'drafts' => DB::table('ra_purchase_orders as o')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->where('o.ra_shop_id', $shop)->where('o.ra_branch_id', $branch)->where('o.status', 'draft')->orderByDesc('o.id')->limit(50)->get(['o.id', 'o.reference', 's.name'])]);
    }

    public function order(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        // Only the ticked rows count.
        $r->merge(['items' => array_filter((array) $r->input('items', []), fn ($i) => is_array($i) && !empty($i['on']))]);
        $d = $r->validate(['branch' => ['required', Rule::in(array_keys($branches))], 'to' => 'required|string|max:30', 'items' => 'required|array|min:1|max:'.B::MAX_LINES, 'items.*.quantity' => 'required|integer|min:1|max:100000', 'items.*.cost' => ['required', self::MONEY]],
            ['items.required' => 'Tick at least one product.', 'items.max' => 'Tick up to '.B::MAX_LINES.' products at a time.', 'to.required' => 'Choose a supplier or a draft order.'], ['items.*.quantity' => 'number to order', 'items.*.cost' => 'cost']);
        [$kind, $id] = array_pad(explode('-', $d['to'], 2), 2, '0');
        $new = $kind === 'supplier';
        if (!in_array($kind, ['supplier', 'draft'], true) || ($new && !DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', (int) $id)->exists())) throw ValidationException::withMessages(['to' => 'Choose a supplier or a draft order.']);
        $o = B::order($shop, (int) $r->user()->id, (int) $d['branch'], $new ? (int) $id : 0, $new ? null : (int) $id, array_map(fn ($i) => [(int) $i['quantity'], S::pence($i['cost'])], $d['items']));
        return redirect()->route('ra.po.show', $o)->with('message', count($d['items']).(count($d['items']) === 1 ? ' product' : ' products').' added. Check the draft, then submit it.');
    }

    /** Add a product while writing an order. */
    public function product(Request $r)
    {
        [$shop] = $this->actor($r);
        $d = $r->validate(['name' => 'required|string|max:180', 'sku' => ['nullable', 'string', 'max:100', Rule::unique('ra_products', 'sku')->where('ra_shop_id', $shop)], 'cost' => ['required', self::MONEY], 'price' => ['required', self::MONEY], 'vat' => 'required|integer|in:0,500,2000', 'serialized' => 'nullable|boolean'],
            ['sku.unique' => 'Another product already uses this SKU.', 'cost.regex' => 'Enter the cost as an amount, such as 12.50.', 'price.regex' => 'Enter the price as an amount, such as 24.99.']);
        $row = ['name' => trim($d['name']), 'sku' => trim($d['sku'] ?? '') ?: 'NEW-'.strtoupper(bin2hex(random_bytes(4))), 'cost_pence' => S::pence($d['cost']), 'price_pence' => S::pence($d['price']), 'vat_bps' => (int) $d['vat'], 'serialized' => $r->boolean('serialized')];
        $id = DB::transaction(function () use ($r, $shop, $row) {
            $id = DB::table('ra_products')->insertGetId($row + ['ra_shop_id' => $shop, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            S::log($shop, (int) $r->user()->id, 'product.created', ['product_id' => $id, 'from' => 'purchase order']);
            return $id;
        });
        return response()->json(['id' => $id, 'cost' => number_format($row['cost_pence'] / 100, 2, '.', ''), 'label' => $row['name'].' — '.$row['sku'].($row['serialized'] ? ' (tracked device)' : '')], 201);
    }

    public function suppliers(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $orders = DB::table('ra_purchase_orders')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('status', 'submitted')->get();
        $v = B::values($orders);
        $by = $orders->groupBy('ra_po_supplier_id')->map(fn ($g) => ['n' => $g->count(), 'total' => $g->sum(fn ($o) => $v[$o->id][0]), 'owed' => $g->sum(fn ($o) => $v[$o->id][2]), 'last' => $g->max('submitted_at')]);
        return view('ra.buying.suppliers', ['rows' => DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->orderBy('name')->get(), 'by' => $by]);
    }

    public function supplier(Request $r, int $id)
    {
        [$shop] = $this->actor($r);
        $d = $r->validate(['name' => 'required|string|max:180', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:60', 'notes' => 'nullable|string|max:2000']);
        abort_unless(DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', $id)->exists(), 404);
        DB::table('ra_po_suppliers')->where('id', $id)->update($d + ['email' => null, 'phone' => null, 'notes' => null, 'updated_at' => now()]);
        S::log($shop, (int) $r->user()->id, 'po.supplier.updated', ['supplier_id' => $id]);
        return back()->with('message', 'Supplier saved.');
    }

    public function returns(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $s = $r->validate(['status' => ['nullable', Rule::in(['requested', 'approved', 'rejected', 'dispatched'])]])['status'] ?? null;
        $base = DB::table('ra_supplier_rmas as m')->where('m.ra_shop_id', $shop)->whereIn('m.ra_branch_id', array_keys($branches));
        return view('ra.buying.returns', ['counts' => (clone $base)->groupBy('m.status')->selectRaw('m.status, COUNT(*) as n')->pluck('n', 'status')->all(), 'status' => $s, 'branches' => $branches,
            'rows' => $base->when($s, fn ($q) => $q->where('m.status', $s))->join('ra_purchase_orders as o', 'o.id', '=', 'm.ra_purchase_order_id')->join('ra_po_suppliers as v', 'v.id', '=', 'o.ra_po_supplier_id')->leftJoin('ra_products as p', 'p.id', '=', 'm.ra_product_id')
                ->orderByDesc('m.id')->select('m.*', 'o.reference', 'v.name as supplier', 'p.name as product')->paginate(25)->withQueryString()]);
    }

    /** Courier, charges and what has been paid. The supplier's printed order does not change. */
    public function details(Request $r, int $id)
    {
        [$shop, $branches] = $this->actor($r);
        abort_unless(DB::table('ra_purchase_orders')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('id', $id)->exists(), 404);
        $money = ['nullable', self::MONEY];
        $d = $r->validate(['courier' => 'nullable|string|max:80', 'tracking' => 'nullable|string|max:120', 'shipping' => $money, 'discount' => $money, 'paid' => $money, 'pay_by' => 'nullable|date_format:Y-m-d']);
        $row = ['courier' => $d['courier'] ?? null, 'tracking' => $d['tracking'] ?? null, 'shipping_pence' => S::pence($d['shipping'] ?? '0'), 'discount_pence' => S::pence($d['discount'] ?? '0'), 'paid_pence' => S::pence($d['paid'] ?? '0'), 'pay_by' => $d['pay_by'] ?? null, 'updated_by' => $r->user()->id, 'updated_at' => now()];
        DB::table('ra_purchase_order_extras')->upsert([['ra_purchase_order_id' => $id, 'created_at' => now()] + $row], ['ra_purchase_order_id'], array_keys($row));
        S::log($shop, (int) $r->user()->id, 'po.details_saved', ['po_id' => $id] + array_diff_key($row, ['updated_at' => 1, 'updated_by' => 1]));
        return back()->with('message', 'Delivery and payment details saved.');
    }
}
