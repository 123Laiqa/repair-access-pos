<?php

namespace App\Http\Controllers;

use App\Services\RaTradeInvites;
use App\Services\RaTradeInviteTerms;
use App\Services\RaTradeSupplierLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The existing shop's side: accept a supplier invite (signed in), see the supplier, switch back to direct management. */
final class RaTradeSupplierController extends Controller
{
    private function owner(Request $request): \App\Models\User
    {
        abort_unless(RaTradeInvites::enabled(), 404);
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && $u->ra_role === 'owner' && $u->ra_shop_id, 403);
        return $u;
    }

    public function invite(Request $request, string $token)
    {
        $u = $this->owner($request);
        $invite = RaTradeSupplierLinks::inviteFor($token, $u);
        RaTradeInvites::markOpened($invite);
        $trader = DB::table('ra_shops')->where('id', $invite->trader_shop_id)->value('name');
        $sponsor = (bool) $invite->sponsor_offered && RaTradeInviteTerms::forTrader((int) $invite->trader_shop_id)['sponsored_transfers_allowed'];
        return view('ra.trade-supplier.invite', compact('invite', 'token', 'trader', 'sponsor'));
    }

    public function accept(Request $request, string $token)
    {
        $u = $this->owner($request);
        $link = app(RaTradeSupplierLinks::class)->accept($token, $u, $request->all());
        return redirect()->route('ra.trade-supplier.show')->with('message', $link->kind === 'sponsored'
            ? 'Done. Your supplier now sponsors your POS and can pause or restore counter sales. You can switch back to direct management here at any time.'
            : 'Done. You can now order from your supplier. Your plan, till, stock and records are unchanged.');
    }

    public function show(Request $request)
    {
        $u = $this->owner($request);
        $link = RaTradeInvites::link((int) $u->ra_shop_id);
        abort_unless($link, 404);
        return view('ra.trade-supplier.show', ['link' => $link, 'managed' => RaTradeInvites::managed($link)]);
    }

    public function direct(Request $request)
    {
        $u = $this->owner($request);
        app(RaTradeSupplierLinks::class)->goDirect((int) $u->ra_shop_id, (int) $u->id, $request->boolean('confirm'));
        return redirect()->route('ra.trade-supplier.show')->with('message', 'Your shop is now managed directly by Repair Access. Counter sales are on and your supplier no longer controls your till.');
    }
}
