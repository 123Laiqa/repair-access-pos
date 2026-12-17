<?php

namespace App\Http\Controllers;

use App\Services\RaPriceLists;
use App\Services\RaTradeWebsite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POS: trade account applications, trade terms, quantity breaks and website trade orders. Owner or manager, own shop only. */
final class RaTradeWebsitePosController extends Controller
{
    public function __construct(private RaTradeWebsite $trade) {}

    private function shop(Request $request): int
    {
        abort_unless(RaTradeWebsite::accountsEnabled(), 404);
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, RaPriceLists::MANAGERS, true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless($shop && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        $buyers = DB::table('ra_trade_buyer_accounts as b')->join('ra_storefront_accounts as a', 'a.id', '=', 'b.storefront_account_id')
            ->where('b.ra_shop_id', $shop)->where('a.ra_shop_id', $shop)
            ->orderByRaw("case b.status when 'pending' then 0 when 'approved' then 1 else 2 end")->orderByDesc('b.updated_at')
            ->get(['b.*', 'a.email']);
        $orders = DB::table('ra_trade_web_orders')->where('ra_shop_id', $shop)->orderByRaw("case status when 'new' then 0 else 1 end")
            ->orderByDesc('id')->limit(100)->get();
        $lines = DB::table('ra_trade_web_order_lines')->where('ra_shop_id', $shop)->whereIn('ra_trade_web_order_id', $orders->pluck('id'))->get()->groupBy('ra_trade_web_order_id');
        $lists = RaPriceLists::lists($shop);
        $breaks = DB::table('ra_price_list_breaks')->where('ra_shop_id', $shop)->orderBy('min_qty')->get()->groupBy('price_list_id');
        return view('ra.trade.website-accounts', compact('buyers', 'orders', 'lines', 'lists', 'breaks'));
    }

    public function review(Request $request, int $id)
    {
        $shop = $this->shop($request);
        $d = $request->validate(['decision' => 'required|in:approve,reject,suspend', 'price_list_id' => 'nullable|integer',
            'pay_on_account' => 'nullable|boolean', 'min_order' => 'nullable|numeric|min:0|max:100000', 'review_note' => 'nullable|string|max:300']);
        $b = $this->trade->review($shop, $id, $d['decision'], $d, (int) $request->user()->id);
        return redirect()->route('ra.trade-website.accounts')->with('message', ($b->company_name ?: 'Trade account').' '.
            ['approved' => 'is approved.', 'rejected' => 'was turned down.', 'revoked' => 'is suspended.'][$b->status]);
    }

    public function saveBreaks(Request $request, int $list)
    {
        $shop = $this->shop($request);
        abort_unless(RaPriceLists::find($shop, $list, false), 404);
        $d = $request->validate(['breaks' => 'array|max:5', 'breaks.*.min_qty' => 'nullable|integer|min:2|max:100000',
            'breaks.*.discount_percent' => 'nullable|numeric|min:0.01|max:90']);
        $rows = collect($d['breaks'] ?? [])->filter(fn ($b) => ($b['min_qty'] ?? null) && ($b['discount_percent'] ?? null))
            ->unique('min_qty')->map(fn ($b) => ['ra_shop_id' => $shop, 'price_list_id' => $list, 'min_qty' => (int) $b['min_qty'],
                'discount_bps' => (int) round($b['discount_percent'] * 100), 'created_at' => now(), 'updated_at' => now()])->values()->all();
        DB::transaction(function () use ($shop, $list, $rows) {
            DB::table('ra_price_list_breaks')->where('ra_shop_id', $shop)->where('price_list_id', $list)->delete();
            if ($rows) DB::table('ra_price_list_breaks')->insert($rows);
        });
        return redirect()->route('ra.trade-website.accounts')->with('message', 'Quantity breaks saved.');
    }

    public function decideOrder(Request $request, int $id)
    {
        $shop = $this->shop($request);
        $d = $request->validate(['decision' => 'required|in:accept,cancel']);
        $o = $this->trade->decideOrder($shop, $id, $d['decision'], (int) $request->user()->id);
        return redirect()->route('ra.trade-website.accounts')->with('message', $o->reference.($o->status === 'accepted'
            ? ' accepted. Sell it at the counter with the customer\'s price list to take the stock.' : ' cancelled.'));
    }
}
