<?php

namespace App\Http\Controllers;

use App\Services\RaTradeInvites;
use App\Services\RaTradeInviteTerms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super Admin: which traders may invite shops, at what core POS price, and per-invite price overrides. */
final class RaTradeInviteTermsController extends Controller
{
    private function admin(Request $request): int
    {
        abort_unless(RaTradeInvites::enabled() && RaTradeInviteTerms::available(), 404);
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && $u->ra_role === 'super_admin', 403);
        return (int) $u->id;
    }

    public function index(Request $request)
    {
        $this->admin($request);
        $traders = DB::table('ra_shops as s')->leftJoin('ra_trade_invite_terms as t', 't.trader_shop_id', '=', 's.id')
            ->whereIn('s.business_mode', ['trade', 'both'])->where('s.status', 'approved')
            ->orderBy('s.name')->get(['s.id', 's.name', 't.*', 's.id as id', 's.name as name']);
        $open = DB::table('ra_trade_invites as i')->join('ra_shops as s', 's.id', '=', 'i.trader_shop_id')->where('i.status', 'sent')
            ->orderByDesc('i.id')->limit(200)->get(['i.*', 's.name as trader_name']);
        $accepted = DB::table('ra_trade_shop_links as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->join('ra_shops as t', 't.id', '=', 'l.trader_shop_id')
            ->orderByDesc('l.id')->limit(200)->get(['l.*', 's.name as shop_name', 't.name as trader_name']);
        $conflicts = $accepted->pluck('ra_shop_id')->unique()->mapWithKeys(fn ($id) => [$id => \App\Services\RaTradeCategoryAccess::conflicts((int) $id)])->all();
        return view('ra.trade-invites.admin', compact('traders', 'open', 'accepted', 'conflicts'));
    }

    public function trader(Request $request, int $shopId)
    {
        $admin = $this->admin($request);
        $pence = RaTradeInviteTerms::pence($request->all());
        app(RaTradeInviteTerms::class)->setTrader($admin, $shopId, $request->boolean('invites_allowed'), $pence, $request->boolean('sponsored_transfers_allowed'), $request->boolean('direct_switch_allowed'));
        return redirect()->route('ra.trade-invite-terms.index')->with('message', 'Saved. New invitations from this trader use '.RaTradeInviteTerms::label($pence)
            .'. Open invites keep their price unless you change them below; accepted shops are never repriced.');
    }

    public function exclusive(Request $request, int $id)
    {
        $admin = $this->admin($request);
        $lines = array_values(array_filter((array) $request->input('lines', []), 'is_string'));
        $conflicts = app(\App\Services\RaTradeCategoryAccess::class)->set($admin, $id, $lines);
        $msg = $lines ? 'Saved. Exclusive: '.implode(', ', array_map(fn ($l) => \App\Services\RaTradeLines::NAMES[$l], $lines)).'.' : 'Saved. No exclusive categories for this supplier.';
        if ($conflicts) $msg .= ' Overlap flagged: another supplier also claims '.implode(', ', array_map(fn ($l) => \App\Services\RaTradeLines::NAMES[$l], array_keys($conflicts)))
            .' for this shop, so that category stays open to all its suppliers until you resolve it.';
        return redirect()->route('ra.trade-invite-terms.index')->with('message', $msg);
    }

    public function invite(Request $request, int $id)
    {
        $admin = $this->admin($request);
        $pence = $request->input('tier') === 'default' ? null : RaTradeInviteTerms::pence($request->all());
        $invite = app(RaTradeInviteTerms::class)->overrideInvite($admin, $id, $pence);
        return redirect()->route('ra.trade-invite-terms.index')->with('message', 'Invite '.$id.' now offers '.RaTradeInviteTerms::label((int) $invite->offer_monthly_pence)
            .'. The owner sees this price before accepting.');
    }
}
