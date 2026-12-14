<?php

namespace App\Http\Controllers;

use App\Services\RaTradeInvites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Trade POS: a trader's Invited shops page, and the public setup page the invited owner opens. */
final class RaTradeInvitesController extends Controller
{
    private function trader(Request $request): int
    {
        abort_unless(RaTradeInvites::enabled(), 404);
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, RaTradeInvites::MANAGERS, true) && $u->ra_shop_id, 403);
        abort_unless(RaTradeInvites::isTrader((int) $u->ra_shop_id), 403);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $request)
    {
        $shop = $this->trader($request);
        [$invites, $links] = RaTradeInvites::forTrader($shop);
        $newLink = session('invite_link');
        $emailing = (bool) config('ra_trade_invites.send_email');
        $buying = \App\Services\RaTradeBuying::enabled();
        $priceLists = $buying ? \App\Services\RaPriceLists::lists($shop) : collect();
        $waiting = $buying ? \App\Services\RaTradeBuying::waiting($shop) : 0;
        $terms = \App\Services\RaTradeInviteTerms::forTrader($shop);
        $traderName = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $repairProvider = DB::table('ra_trade_provider_applications')->where('ra_shop_id', $shop)->where('status', 'approved')->orderByDesc('id')->value('id');
        return view('ra.trade-invites.index', compact('invites', 'links', 'newLink', 'emailing', 'buying', 'priceLists', 'waiting', 'repairProvider', 'traderName', 'terms'));
    }

    public function store(Request $request)
    {
        $shop = $this->trader($request);
        [$invite, $link] = app(RaTradeInvites::class)->invite($shop, $request->user()->id, $request->all());
        return $this->sent($invite, $link, 'Invite created for '.self::label($invite).'.');
    }

    public function resend(Request $request, int $id)
    {
        $shop = $this->trader($request);
        [$invite, $link] = app(RaTradeInvites::class)->resend($shop, $request->user()->id, $id);
        return $this->sent($invite, $link, 'A new link was made for '.self::label($invite).'. The previous link no longer works.');
    }

    private static function label(object $invite): string
    {
        return $invite->shop_name ?: ($invite->email ?: 'a shared link');
    }

    private function sent(object $invite, string $link, string $message)
    {
        $r = redirect()->route('ra.trade-invites.index');
        // No email: the trader shares the link themselves (WhatsApp or any app). It is shown once.
        if (!$invite->email) return $r->with('message', $message.' Share the setup link below with the shop owner, for example on WhatsApp.')->with('invite_link', $link);
        if (config('ra_trade_invites.send_email')) return $r->with('message', $message.' We emailed the setup link to '.$invite->email.'.');
        // Email is off: show the link once so the trader can pass it on. It is not stored anywhere readable.
        return $r->with('message', $message.' Email is switched off here, so copy the setup link below and send it to the owner.')->with('invite_link', $link);
    }

    public function cancel(Request $request, int $id)
    {
        $shop = $this->trader($request);
        app(RaTradeInvites::class)->cancel($shop, $request->user()->id, $id);
        return redirect()->route('ra.trade-invites.index')->with('message', 'Invite cancelled. Its link no longer works.');
    }

    public function pos(Request $request, int $shopId)
    {
        $shop = $this->trader($request);
        $on = $request->validate(['pos_enabled' => 'required|boolean'])['pos_enabled'];
        app(RaTradeInvites::class)->setPos($shop, $request->user()->id, $shopId, (bool) $on);
        $name = DB::table('ra_shops')->where('id', $shopId)->value('name');
        return redirect()->route('ra.trade-invites.index')->with('message', $on
            ? "{$name} can use its till and make counter sales again."
            : "{$name}'s till is paused. New counter sales are blocked; its records, website and other services are not affected.");
    }

    // ---------- public setup page for the invited owner ----------

    public function show(string $token)
    {
        abort_unless(RaTradeInvites::enabled(), 404);
        $invite = RaTradeInvites::byToken($token);
        abort_unless($invite, 404);
        RaTradeInvites::markOpened($invite);
        $trader = DB::table('ra_shops')->where('id', $invite->trader_shop_id)->value('name');
        return view('ra.trade-invites.accept', compact('invite', 'token', 'trader'));
    }

    public function accept(Request $request, string $token)
    {
        abort_unless(RaTradeInvites::enabled(), 404);
        app(RaTradeInvites::class)->accept($token, $request->all());
        return redirect()->route('ra.login')->with('message', 'Your shop is ready. Sign in with your email and new password; you will be asked to set up two-step sign-in.');
    }
}
