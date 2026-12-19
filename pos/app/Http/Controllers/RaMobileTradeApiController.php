<?php

namespace App\Http\Controllers;

use App\Services\RaMobileStaff;
use App\Services\RaTradeBuying;
use App\Services\RaTradeInvites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Trade buyer apps (17 Dec 2026): an invited shop's owner or manager orders from its trade suppliers on a phone.
 *
 * Reuses the staff mobile sign-in (password + authenticator, bearer token) and the web trade-buying rules in
 * RaTradeBuying: only suppliers linked to the shop, only the lines each supplier offers it, at that shop's price,
 * one supplier per order, retries return the first order, and no stock, sale, invoice or payment is created.
 * The standalone supplier-branded app sends its fixed supplier on every call; the server still checks the link.
 * Answers 404 unless both the staff mobile API and trade buying are switched on.
 */
final class RaMobileTradeApiController extends Controller
{
    public function __construct(private RaMobileStaff $mobile) {}

    private function json(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    /** [shop id, user, null] or [null, null, error response]. Same eligibility as the web trade-buying pages. */
    private function buyerScope(Request $r): array
    {
        abort_unless($this->mobile->enabled() && RaTradeBuying::enabled(), 404);
        [$u, $s] = $this->mobile->authenticate($r->bearerToken());
        if (!$u) return [null, null, $this->json($s[1], $s[0])];
        Auth::setUser($u);
        if (!in_array($u->ra_role, RaTradeInvites::MANAGERS, true)) {
            return [null, null, $this->json(['error' => 'not_allowed', 'message' => 'Only the shop owner or a manager can place trade orders.'], 403)];
        }
        $shop = (int) $u->ra_shop_id;
        if (RaTradeInvites::links($shop)->isEmpty()) {
            return [null, null, $this->json(['error' => 'no_supplier', 'message' => 'Trade buying is for shops invited by a trade supplier.'], 403)];
        }
        return [$shop, $u, null];
    }

    /** The link for the chosen supplier, or the shop's main supplier when none is given. */
    private function link(Request $r, int $shop): ?object
    {
        $supplier = (int) $r->input('supplier', 0);
        return RaTradeInvites::link($shop, $supplier ?: null);
    }

    private function supplierCard(object $link): array
    {
        $list = RaTradeBuying::priceList($link);
        return ['id' => (int) $link->trader_shop_id, 'name' => $link->trader_name, 'lines' => RaTradeBuying::available($link),
            'price_list' => $list->name ?? null, 'taking_orders' => RaTradeInvites::isTrader((int) $link->trader_shop_id)];
    }

    public function suppliers(Request $r)
    {
        [$shop, $u, $error] = $this->buyerScope($r);
        if ($error) return $error;
        return $this->json(['suppliers' => RaTradeInvites::links($shop)->map(fn ($l) => $this->supplierCard($l))->values()]);
    }

    public function catalogue(Request $r)
    {
        [$shop, $u, $error] = $this->buyerScope($r);
        if ($error) return $error;
        $d = $r->validate(['supplier' => 'nullable|integer|min:1', 'q' => 'nullable|string|max:80']);
        $link = $this->link($r, $shop);
        if (!$link) return $this->json(['error' => 'not_your_supplier', 'message' => 'This supplier does not sell to your shop.'], 404);
        $items = RaTradeBuying::catalogue($link, $d['q'] ?? null);
        return $this->json(['supplier' => $this->supplierCard($link), 'items' => $items->values()]);
    }

    public function place(Request $r)
    {
        [$shop, $u, $error] = $this->buyerScope($r);
        if ($error) return $error;
        $d = $r->validate(['supplier' => 'required|integer|min:1']);
        if (!RaTradeInvites::link($shop, (int) $d['supplier'])) return $this->json(['error' => 'not_your_supplier', 'message' => 'This supplier does not sell to your shop.'], 404);
        $order = app(RaTradeBuying::class)->place($shop, (int) $u->id, [
            'request_key' => $r->input('request_key'), 'qty' => $r->input('qty'), 'buyer_note' => $r->input('buyer_note'),
            'trader_shop_id' => (int) $d['supplier'],
        ]);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $u->id, 'action' => 'mobile.trade_order',
            'details' => json_encode(['order_id' => (int) $order->id]), 'created_at' => now(), 'updated_at' => now()]);
        return $this->json(['order' => $this->orderCard($shop, (int) $order->id)], 201);
    }

    public function orders(Request $r)
    {
        [$shop, $u, $error] = $this->buyerScope($r);
        if ($error) return $error;
        $d = $r->validate(['supplier' => 'nullable|integer|min:1', 'status' => 'nullable|in:requested,accepted,rejected,cancelled']);
        $page = RaTradeBuying::history('buyer_shop_id', $shop, ['status' => $d['status'] ?? null], 50);
        $orders = collect($page->items())
            ->when($d['supplier'] ?? null, fn ($c, $t) => $c->where('trader_shop_id', $t))
            ->map(fn ($o) => $this->present($o))->values();
        return $this->json(['orders' => $orders]);
    }

    public function cancel(Request $r, int $id)
    {
        [$shop, $u, $error] = $this->buyerScope($r);
        if ($error) return $error;
        app(RaTradeBuying::class)->cancel($shop, (int) $u->id, $id);
        return $this->json(['order' => $this->orderCard($shop, $id)]);
    }

    private function orderCard(int $shop, int $id): array
    {
        $o = DB::table('ra_trade_orders as o')->join('ra_shops as b', 'b.id', '=', 'o.buyer_shop_id')->join('ra_shops as t', 't.id', '=', 'o.trader_shop_id')
            ->where('o.id', $id)->where('o.buyer_shop_id', $shop)->first(['o.*', 'b.name as buyer_name', 't.name as trader_name']);
        abort_unless($o, 404);
        $o->lines = DB::table('ra_trade_order_lines')->where('trade_order_id', $id)->orderBy('id')->get();
        $o->timeline = RaTradeBuying::timeline($o);
        return $this->present($o);
    }

    private function present(object $o): array
    {
        return [
            'id' => (int) $o->id, 'ref' => RaTradeBuying::ref((int) $o->id), 'status' => $o->status,
            'status_label' => RaTradeBuying::STATUSES[$o->status] ?? $o->status,
            'supplier' => ['id' => (int) $o->trader_shop_id, 'name' => $o->trader_name],
            'total_pence' => (int) $o->total_pence, 'price_list' => $o->price_list_name, 'note' => $o->buyer_note, 'supplier_note' => $o->trader_note,
            'created_at' => (string) $o->created_at,
            'lines' => collect($o->lines)->map(fn ($l) => ['sku' => $l->sku, 'name' => $l->name, 'line' => $l->line, 'quantity' => (int) $l->quantity,
                'unit_pence' => (int) $l->unit_price_pence, 'total_pence' => (int) $l->line_total_pence])->values(),
            'timeline' => $o->timeline,
        ];
    }
}
