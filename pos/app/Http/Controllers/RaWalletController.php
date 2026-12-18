<?php

namespace App\Http\Controllers;

use App\Services\RaTradeBuying;
use App\Services\RaTradeInvites;
use App\Services\RaWallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** 18 Dec build list item 8: invite page, shop wallet, Stripe Connect sign-up, trade order payment, Super Admin credit amount. */
final class RaWalletController extends Controller
{
    private function staff(Request $r, array $roles = ['owner', 'manager']): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && in_array($u->ra_role, $roles, true) && !$u->ra_support_grant_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    public function invite(Request $r)
    {
        abort_unless(RaWallet::invitesOn(), 404);
        $shop = $this->staff($r);
        $trader = RaWallet::isTrader($shop);
        if (!$trader) RaWallet::settleReferrals($shop);
        return view('ra.wallet.invite', [
            'trader' => $trader, 'inviteUrl' => $trader ? null : RaWallet::inviteUrl($shop),
            'credit' => RaWallet::creditAmount(), 'referrals' => $trader ? collect() : RaWallet::referrals($shop),
            'tradeInvites' => $trader && RaTradeInvites::enabled(), 'walletOn' => RaWallet::walletOn(),
        ]);
    }

    public function wallet(Request $r)
    {
        abort_unless(RaWallet::walletOn(), 404);
        $shop = $this->staff($r, ['owner']);
        if (RaWallet::invitesOn()) RaWallet::settleReferrals($shop);
        return view('ra.wallet.index', ['summary' => RaWallet::summary($shop), 'entries' => RaWallet::entries($shop), 'account' => RaWallet::account($shop),
            'sample' => RaWallet::provider() === 'fake', 'trader' => RaWallet::isTrader($shop)]);
    }

    public function connect(Request $r)
    {
        abort_unless(RaWallet::walletOn(), 404);
        $shop = $this->staff($r, ['owner']);
        try {
            $url = RaWallet::connectUrl($shop, (int) $r->user()->id, route('ra.wallet.connected'), route('ra.wallet'));
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('wallet connect failed', ['shop' => $shop, 'error' => class_basename($e)]);
            return redirect()->route('ra.wallet')->withErrors(['wallet' => 'Stripe could not start the sign-up. Try again in a few minutes.']);
        }
        return redirect()->away($url);
    }

    public function connected(Request $r)
    {
        abort_unless(RaWallet::walletOn(), 404);
        $shop = $this->staff($r, ['owner']);
        try {
            $acct = RaWallet::refreshAccount($shop);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return redirect()->route('ra.wallet')->withErrors(['wallet' => 'We could not check your Stripe account. Try again in a few minutes.']);
        }
        return redirect()->route('ra.wallet')->with('message', $acct->status === 'active'
            ? 'Your payment account is connected.' : 'Stripe still needs some details. Finish the sign-up to start taking trade payments.');
    }

    public function subscriptions(Request $r)
    {
        abort_unless(RaWallet::walletOn(), 404);
        $shop = $this->staff($r, ['owner']);
        $on = $r->boolean('use_for_subscriptions');
        RaWallet::setUseForSubscriptions($shop, (int) $r->user()->id, $on);
        return redirect()->route('ra.wallet')->with('message', $on ? 'Wallet credit will pay your subscriptions first.' : 'Subscriptions will be paid by card only.');
    }

    public function payTrade(Request $r, int $id)
    {
        abort_unless(RaWallet::walletOn() && RaTradeBuying::enabled(), 404);
        $shop = $this->staff($r);
        try {
            $url = RaWallet::startTradePayment($shop, (int) $r->user()->id, $id, route('ra.wallet.trade-paid', $id), route('ra.trade-buying.sent'));
        } catch (\Illuminate\Validation\ValidationException|\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('trade payment start failed', ['order' => $id, 'error' => class_basename($e)]);
            return redirect()->route('ra.trade-buying.sent')->withErrors(['payment' => 'The payment could not be started. Try again in a few minutes.']);
        }
        return redirect()->away($url);
    }

    public function tradePaid(Request $r, int $id)
    {
        abort_unless(RaWallet::walletOn(), 404);
        $shop = $this->staff($r);
        try {
            $paid = RaWallet::confirmTradePayment($shop, $id);
        } catch (Throwable $e) {
            $paid = false;
        }
        return redirect()->route('ra.trade-buying.sent')->with('message', $paid
            ? 'Order '.RaTradeBuying::ref($id).' is paid. Your supplier has been paid directly by Stripe.'
            : 'We have not had confirmation of this payment yet. Check again shortly.');
    }

    public function admin(Request $r)
    {
        $this->superAdmin($r);
        abort_unless(RaWallet::invitesOn() || RaWallet::walletOn(), 404);
        $referrals = DB::table('ra_shop_referrals as r')->join('ra_shops as a', 'a.id', '=', 'r.referrer_shop_id')->join('ra_shops as b', 'b.id', '=', 'r.referred_shop_id')
            ->orderByDesc('r.id')->limit(100)->get(['r.*', 'a.name as referrer', 'b.name as referred', 'b.status as referred_status']);
        $payments = DB::table('ra_trade_payments as p')->join('ra_shops as t', 't.id', '=', 'p.trader_shop_id')->join('ra_shops as b', 'b.id', '=', 'p.buyer_shop_id')
            ->orderByDesc('p.id')->limit(50)->get(['p.*', 't.name as trader', 'b.name as buyer']);
        return view('ra.wallet.admin', ['credit' => RaWallet::creditAmount(), 'referrals' => $referrals, 'payments' => $payments,
            'defaultBps' => (int) config('ra_wallet.default_commission_bps', 100), 'provider' => RaWallet::provider()]);
    }

    public function adminCredit(Request $r)
    {
        $admin = $this->superAdmin($r);
        $d = $r->validate(['credit' => ['nullable', 'regex:/^\d{1,4}(\.\d{1,2})?$/']], ['credit.regex' => 'Enter an amount in pounds, for example 5 or 7.50.']);
        $pence = ($d['credit'] ?? '') === '' ? null : (int) round(((float) $d['credit']) * 100);
        RaWallet::setCreditAmount($admin, $pence);
        return redirect()->route('ra.admin.wallet')->with('message', $pence === null ? 'Invite credit cleared: shops see "amount to be confirmed".' : 'Invite credit set to '.RaWallet::money($pence).' per shop.');
    }

    private function superAdmin(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return (int) $u->id;
    }
}
