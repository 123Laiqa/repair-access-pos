<?php

namespace App\Http\Controllers;

use App\Services\RaTradeInvites;
use App\Services\RaTradeNotify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Trader: product and price alerts for linked shops. Retail staff: the alerts they received. */
final class RaTradeNotifyController extends Controller
{
    private function trader(Request $request): int
    {
        abort_unless(RaTradeNotify::enabled(), 404);
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, RaTradeInvites::MANAGERS, true) && $u->ra_shop_id, 403);
        abort_unless(RaTradeInvites::isTrader((int) $u->ra_shop_id), 403);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $request)
    {
        $shop = $this->trader($request);
        $settings = RaTradeNotify::settings($shop);
        $preview = $settings->mode === 'off' ? [] : app(RaTradeNotify::class)->preview($shop);
        $links = DB::table('ra_trade_shop_links as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->where('l.trader_shop_id', $shop)
            ->orderBy('s.name')->get(['l.ra_shop_id', 'l.tier', 's.name as shop_name']);
        $sent = DB::table('ra_trade_notifications as n')->join('ra_shops as s', 's.id', '=', 'n.ra_shop_id')->where('n.trader_shop_id', $shop)
            ->orderByDesc('n.id')->limit(30)->get(['n.*', 's.name as shop_name']);
        return view('ra.trade-notify.index', compact('settings', 'preview', 'links', 'sent'));
    }

    public function save(Request $request)
    {
        $shop = $this->trader($request);
        app(RaTradeNotify::class)->save($shop, (int) $request->user()->id, $request->all());
        return redirect()->route('ra.trade-notify.index')->with('message', 'Alert settings saved.');
    }

    public function tier(Request $request, int $shopId)
    {
        $shop = $this->trader($request);
        $tier = $request->input('tier') ?: null;
        app(RaTradeNotify::class)->setTier($shop, (int) $request->user()->id, $shopId, $tier);
        return redirect()->route('ra.trade-notify.index')->with('message', 'Tier saved.');
    }

    public function send(Request $request)
    {
        $shop = $this->trader($request);
        $n = app(RaTradeNotify::class)->send($shop, 'manual', (int) $request->user()->id);
        return redirect()->route('ra.trade-notify.index')->with('message', $n ? "Alert sent to {$n} linked shop".($n > 1 ? 's' : '').'.' : 'Nothing new to send.');
    }

    public function inbox(Request $request)
    {
        abort_unless(RaTradeNotify::enabled(), 404);
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active', 403);
        $alerts = RaTradeNotify::inbox((int) $u->id);
        DB::table('ra_trade_notification_deliveries')->where('user_id', $u->id)->where('channel', 'browser')->whereNull('read_at')->update(['read_at' => now()]);
        $names = DB::table('ra_shops')->whereIn('id', $alerts->pluck('trader_shop_id')->unique())->pluck('name', 'id');
        return view('ra.trade-notify.inbox', compact('alerts', 'names'));
    }
}
