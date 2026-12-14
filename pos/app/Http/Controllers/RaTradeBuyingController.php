<?php

namespace App\Http\Controllers;

use App\Services\RaTradeBuying;
use App\Services\RaTradeInvites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Trade POS batch 2: an invited shop orders from its inviting trader; the trader sets the offer and answers orders. */
final class RaTradeBuyingController extends Controller
{
    private function staff(Request $request): int
    {
        abort_unless(RaTradeBuying::enabled(), 404);
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, RaTradeInvites::MANAGERS, true) && $u->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    private function buyer(Request $request): array
    {
        $shop = $this->staff($request);
        $supplier = (int) $request->input('supplier', 0);
        $link = RaTradeInvites::link($shop, $supplier ?: null);
        abort_unless($link, $supplier ? 404 : 403, 'Trade buying is for shops invited by a trade supplier.');
        return [$shop, $link];
    }

    private function trader(Request $request): int
    {
        $shop = $this->staff($request);
        abort_unless(RaTradeInvites::isTrader($shop), 403);
        return $shop;
    }

    public function index(Request $request)
    {
        [$shop, $link] = $this->buyer($request);
        $search = (string) $request->query('q', '');
        $offered = RaTradeBuying::available($link);
        $suppliers = RaTradeInvites::links($shop);
        $items = RaTradeBuying::catalogue($link, $search);
        $list = RaTradeBuying::priceList($link);
        $requestKey = Str::random(40);
        $recent = RaTradeBuying::history('buyer_shop_id', $shop, [], 5);
        return view('ra.trade-buying.index', compact('link', 'offered', 'items', 'list', 'recent', 'search', 'requestKey', 'suppliers'));
    }

    /** Retail side: every order this shop has sent, with search and filters. */
    public function sent(Request $request)
    {
        [$shop, $link] = $this->buyer($request);
        $filters = RaTradeBuying::filters($request->query());
        $orders = RaTradeBuying::history('buyer_shop_id', $shop, $filters);
        return view('ra.trade-buying.orders', ['orders' => $orders, 'filters' => $filters, 'side' => 'buyer',
            'title' => 'Trade orders sent', 'action' => route('ra.trade-buying.sent'), 'other' => RaTradeInvites::links($shop)->pluck('trader_name')->join(', ', ' and ')]);
    }

    /** Trade side: every order received from invited shops, with search and filters. */
    public function received(Request $request)
    {
        $trader = $this->trader($request);
        $filters = RaTradeBuying::filters($request->query());
        $orders = RaTradeBuying::history('trader_shop_id', $trader, $filters);
        return view('ra.trade-buying.orders', ['orders' => $orders, 'filters' => $filters, 'side' => 'trader',
            'title' => 'Trade orders received', 'action' => route('ra.trade-buying.received'), 'other' => null]);
    }

    public function store(Request $request)
    {
        [$shop, $link] = $this->buyer($request);
        $order = app(RaTradeBuying::class)->place($shop, $request->user()->id, ['trader_shop_id' => (int) $link->trader_shop_id] + $request->all());
        return redirect()->route('ra.trade-buying.index', ['supplier' => $order->trader_shop_id])->with('message', 'Order #'.$order->id.' sent to '.$this->name((int) $order->trader_shop_id)
            .'. They will confirm it. Nothing has been charged and no stock has moved.');
    }

    public function cancel(Request $request, int $id)
    {
        [$shop] = $this->buyer($request);
        app(RaTradeBuying::class)->cancel($shop, $request->user()->id, $id);
        return redirect()->route('ra.trade-buying.sent')->with('message', 'Order #'.$id.' cancelled.');
    }

    public function offer(Request $request, int $shopId)
    {
        $trader = $this->trader($request);
        app(RaTradeBuying::class)->setOffer($trader, $request->user()->id, $shopId, $request->all());
        return redirect()->route('ra.trade-invites.index')->with('message', 'Saved what '.$this->name($shopId).' can order from you.');
    }

    public function decide(Request $request, int $id)
    {
        $trader = $this->trader($request);
        $order = app(RaTradeBuying::class)->decide($trader, $request->user()->id, $id, $request->all());
        return redirect()->route('ra.trade-buying.received')->with('message', 'Order #'.$id.' from '.$this->name((int) $order->buyer_shop_id).' '.$order->status
            .'. No stock, invoice or payment was created.');
    }

    private function name(int $shop): string
    {
        return (string) DB::table('ra_shops')->where('id', $shop)->value('name');
    }
}
