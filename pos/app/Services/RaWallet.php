<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * 18 Dec build list item 8: invite buttons, referral credit and the shop wallet on Stripe Connect.
 *
 * - Traders invite shops through the existing trade invites (free POS, buy only from that trader).
 * - Retailers share a referral link; once the shop they referred has been approved for a month, they get the
 *   credit Super Admin has set (no amount = nothing is credited until one is set).
 * - Each shop can connect its own Stripe account (Stripe Connect, Express) from the POS. When an invited shop pays
 *   an accepted trade order, Stripe sends the money straight to the trader's account and keeps the platform
 *   commission (Super Admin "Trade payment commission" rule, else 1%). Repair Access never holds a shop's money.
 * - The wallet ledger shows earnings, commission, net and referral credit. Referral credit pays subscriptions
 *   first (per-shop switch), then the card for the rest.
 * Everything is behind RA_INVITE_BUTTONS / RA_WALLET_ENABLED, off by default. The fake provider is sample-only and
 * refused on production; nothing here runs while Keep it free is on except recording.
 */
final class RaWallet
{
    public static function invitesOn(): bool
    {
        return (bool) config('ra_wallet.invites_enabled') && Schema::hasTable('ra_referral_codes');
    }

    public static function walletOn(): bool
    {
        return (bool) config('ra_wallet.wallet_enabled') && Schema::hasTable('ra_wallet_entries');
    }

    public static function provider(): string
    {
        return config('ra_wallet.provider') === 'stripe' ? 'stripe' : 'fake';
    }

    /** The fake provider moves no money, so it is refused on production. */
    private static function assertProviderUsable(): void
    {
        if (self::provider() === 'fake' && app()->environment('production')) {
            throw ValidationException::withMessages(['wallet' => 'Payments through Repair Access are not switched on yet.']);
        }
    }

    // ---- invites and referral credit ---------------------------------------------------

    public static function isTrader(int $shop): bool
    {
        return RaTradeInvites::isTrader($shop);
    }

    public static function codeFor(int $shop): string
    {
        $code = DB::table('ra_referral_codes')->where('ra_shop_id', $shop)->value('code');
        if ($code) return $code;
        for ($i = 0; $i < 5; $i++) {
            $try = strtoupper(Str::random(8));
            if (preg_match('/^[A-Z0-9]{8}$/', $try) && DB::table('ra_referral_codes')->insertOrIgnore(['ra_shop_id' => $shop, 'code' => $try, 'created_at' => now(), 'updated_at' => now()])) return $try;
            $code = DB::table('ra_referral_codes')->where('ra_shop_id', $shop)->value('code');
            if ($code) return $code;
        }
        throw new \RuntimeException('Could not create a referral code.');
    }

    public static function inviteUrl(int $shop): string
    {
        return route('ra.register', ['ref' => self::codeFor($shop)]);
    }

    public static function validCode(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));
        return preg_match('/^[A-Z0-9]{8}$/', $code) ? $code : null;
    }

    /** Called when a new shop registers with a referral code. Never fails the sign-up. */
    public static function attachReferral(int $newShop, ?string $code): bool
    {
        if (!self::invitesOn() || !($code = self::validCode($code))) return false;
        $referrer = (int) DB::table('ra_referral_codes')->where('code', $code)->value('ra_shop_id');
        if (!$referrer || $referrer === $newShop || self::isTrader($referrer)) return false;
        $ok = (bool) DB::table('ra_shop_referrals')->insertOrIgnore(['referrer_shop_id' => $referrer, 'referred_shop_id' => $newShop,
            'status' => 'joined', 'created_at' => now(), 'updated_at' => now()]);
        if ($ok) self::audit(null, $referrer, 'wallet.referral_joined', ['referred_shop_id' => $newShop]);
        return $ok;
    }

    public static function creditAmount(): ?int
    {
        if (!Schema::hasTable('ra_wallet_settings')) return null;
        $v = DB::table('ra_wallet_settings')->orderBy('id')->value('referral_credit_pence');
        return $v === null ? null : (int) $v;
    }

    public static function setCreditAmount(int $admin, ?int $pence): void
    {
        if ($pence !== null && ($pence < 0 || $pence > 100000)) throw ValidationException::withMessages(['credit' => 'Enter an amount between £0 and £1,000.']);
        $row = DB::table('ra_wallet_settings')->orderBy('id')->first();
        $data = ['referral_credit_pence' => $pence, 'updated_by' => $admin, 'updated_at' => now()];
        $row ? DB::table('ra_wallet_settings')->where('id', $row->id)->update($data) : DB::table('ra_wallet_settings')->insert($data + ['created_at' => now()]);
        self::audit($admin, null, 'wallet.referral_credit_amount_set', ['referral_credit_pence' => $pence]);
    }

    /** Credit referrers whose referred shop has been approved for a month. Safe to run again. @return int credited */
    public static function settleReferrals(?int $referrer = null): int
    {
        if (!self::invitesOn()) return 0;
        $amount = self::creditAmount();
        if (!$amount) return 0;
        $cutoff = now()->subMonths((int) config('ra_wallet.referral_months', 1));
        $done = 0;
        $rows = DB::table('ra_shop_referrals as r')->join('ra_shops as s', 's.id', '=', 'r.referred_shop_id')
            ->where('r.status', 'joined')->where('s.status', 'approved')->where('s.created_at', '<=', $cutoff)
            ->when($referrer, fn ($q) => $q->where('r.referrer_shop_id', $referrer))->get(['r.id', 'r.referrer_shop_id', 's.name']);
        foreach ($rows as $r) {
            $done += DB::transaction(function () use ($r, $amount) {
                $claimed = DB::table('ra_shop_referrals')->where('id', $r->id)->where('status', 'joined')
                    ->update(['status' => 'credited', 'credit_pence' => $amount, 'credited_at' => now(), 'updated_at' => now()]);
                if (!$claimed) return 0;
                DB::table('ra_wallet_entries')->insertOrIgnore(['ra_shop_id' => $r->referrer_shop_id, 'kind' => 'referral_credit', 'amount_pence' => $amount,
                    'source_type' => 'referral', 'source_id' => $r->id, 'description' => mb_substr('Invite credit: '.$r->name, 0, 255), 'created_at' => now(), 'updated_at' => now()]);
                self::audit(null, (int) $r->referrer_shop_id, 'wallet.referral_credited', ['referral_id' => $r->id, 'credit_pence' => $amount]);
                return 1;
            });
        }
        return $done;
    }

    public static function referrals(int $shop)
    {
        return DB::table('ra_shop_referrals as r')->join('ra_shops as s', 's.id', '=', 'r.referred_shop_id')
            ->where('r.referrer_shop_id', $shop)->orderByDesc('r.id')->get(['r.*', 's.name', 's.status as shop_status', 's.created_at as joined_at']);
    }

    // ---- wallet ------------------------------------------------------------------------

    public static function account(int $shop): object
    {
        return DB::table('ra_wallet_accounts')->where('ra_shop_id', $shop)->first()
            ?? (object) ['ra_shop_id' => $shop, 'provider' => self::provider(), 'stripe_account_id' => null, 'status' => 'none', 'use_for_subscriptions' => true];
    }

    /** Credit a shop can spend on its own subscriptions: referral credit and adjustments, less what was already used. */
    public static function spendable(int $shop): int
    {
        return max(0, (int) DB::table('ra_wallet_entries')->where('ra_shop_id', $shop)->whereIn('kind', ['referral_credit', 'adjustment', 'subscription'])->sum('amount_pence'));
    }

    public static function summary(int $shop): array
    {
        $sum = fn (string $kind) => (int) DB::table('ra_wallet_entries')->where('ra_shop_id', $shop)->where('kind', $kind)->sum('amount_pence');
        $earnings = $sum('trade_sale');
        $commission = -$sum('commission');
        return ['earnings' => $earnings, 'commission' => $commission, 'net' => $earnings - $commission,
            'referral_credit' => $sum('referral_credit'), 'used_on_subscriptions' => -$sum('subscription'), 'spendable' => self::spendable($shop)];
    }

    public static function entries(int $shop, int $limit = 50)
    {
        return DB::table('ra_wallet_entries')->where('ra_shop_id', $shop)->orderByDesc('id')->limit($limit)->get();
    }

    public static function setUseForSubscriptions(int $shop, int $actor, bool $on): void
    {
        self::saveAccount($shop, ['use_for_subscriptions' => $on]);
        self::audit($actor, $shop, 'wallet.subscriptions_'.($on ? 'on' : 'off'), []);
    }

    /**
     * How a subscription amount is paid: wallet credit first (unless the shop turned that off), then the card.
     * With $record the wallet part is written once per source, so a retry never takes credit twice.
     * @return array{wallet:int, card:int}
     */
    public static function splitSubscription(int $shop, int $duePence, ?string $sourceType = null, ?int $sourceId = null): array
    {
        if ($duePence <= 0 || !self::walletOn() || !self::account($shop)->use_for_subscriptions) return ['wallet' => 0, 'card' => max(0, $duePence)];
        return DB::transaction(function () use ($shop, $duePence, $sourceType, $sourceId) {
            if ($sourceType !== null) {
                $done = DB::table('ra_wallet_entries')->where(['ra_shop_id' => $shop, 'kind' => 'subscription', 'source_type' => $sourceType, 'source_id' => $sourceId])->value('amount_pence');
                if ($done !== null) return ['wallet' => -(int) $done, 'card' => $duePence + (int) $done];
            }
            DB::table('ra_wallet_accounts')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            $wallet = min(self::spendable($shop), $duePence);
            if ($sourceType !== null && $wallet > 0) {
                DB::table('ra_wallet_entries')->insert(['ra_shop_id' => $shop, 'kind' => 'subscription', 'amount_pence' => -$wallet, 'source_type' => $sourceType,
                    'source_id' => $sourceId, 'description' => 'Subscription paid from wallet', 'created_at' => now(), 'updated_at' => now()]);
            }
            return ['wallet' => $wallet, 'card' => $duePence - $wallet];
        });
    }

    // ---- Stripe Connect ------------------------------------------------------------------

    /** Start (or continue) Stripe Connect sign-up for a shop. @return string URL to send the owner to */
    public static function connectUrl(int $shop, int $actor, string $returnUrl, string $refreshUrl): string
    {
        self::assertProviderUsable();
        $acct = self::account($shop);
        if (self::provider() === 'fake') {
            self::saveAccount($shop, ['provider' => 'fake', 'stripe_account_id' => $acct->stripe_account_id ?: 'acct_sample'.$shop, 'status' => 'pending']);
            self::audit($actor, $shop, 'wallet.connect_started', ['provider' => 'fake']);
            return $returnUrl;
        }
        $stripe = app(RaPlatformBilling::class)->client();
        $id = $acct->stripe_account_id;
        if (!$id || ($acct->provider ?? 'stripe') !== 'stripe') {
            $created = $stripe->accounts->create(['type' => 'express', 'country' => 'GB', 'metadata' => ['ra_shop_id' => (string) $shop],
                'capabilities' => ['card_payments' => ['requested' => true], 'transfers' => ['requested' => true]]], ['idempotency_key' => 'ra-connect-'.$shop]);
            $id = $created->id;
            self::saveAccount($shop, ['provider' => 'stripe', 'stripe_account_id' => $id, 'status' => 'pending']);
        }
        $link = $stripe->accountLinks->create(['account' => $id, 'refresh_url' => $refreshUrl, 'return_url' => $returnUrl, 'type' => 'account_onboarding']);
        self::audit($actor, $shop, 'wallet.connect_started', ['provider' => 'stripe']);
        return $link->url;
    }

    /** After the owner comes back from Stripe: read the account and mark it active once Stripe allows charges. */
    public static function refreshAccount(int $shop): object
    {
        $acct = self::account($shop);
        if (!$acct->stripe_account_id) return $acct;
        if ($acct->provider === 'fake') {
            self::assertProviderUsable();
            self::saveAccount($shop, ['status' => 'active']);
        } else {
            $a = app(RaPlatformBilling::class)->client()->accounts->retrieve($acct->stripe_account_id);
            self::saveAccount($shop, ['status' => !empty($a->charges_enabled) ? 'active' : 'pending']);
        }
        return self::account($shop);
    }

    private static function saveAccount(int $shop, array $data): void
    {
        DB::table('ra_wallet_accounts')->updateOrInsert(['ra_shop_id' => $shop], $data + ['updated_at' => now(), 'created_at' => now()]);
    }

    // ---- trade order payments -------------------------------------------------------------

    public static function commissionBps(int $trader): int
    {
        $rule = app(RaPlatformBilling::class)->ruleFor('trade_payment', $trader, now());
        return $rule ? (int) $rule->rate_bps : max(0, (int) config('ra_wallet.default_commission_bps', 100));
    }

    public static function quote(object $order): array
    {
        $bps = self::commissionBps((int) $order->trader_shop_id);
        $commission = intdiv((int) $order->total_pence * $bps + 5000, 10000);
        return ['total' => (int) $order->total_pence, 'bps' => $bps, 'commission' => $commission, 'net' => (int) $order->total_pence - $commission];
    }

    public static function payment(int $orderId): ?object
    {
        return Schema::hasTable('ra_trade_payments') ? DB::table('ra_trade_payments')->where('trade_order_id', $orderId)->first() : null;
    }

    /** Can this accepted order be paid through Repair Access right now? null = yes, else the reason. */
    public static function payBlocker(object $order): ?string
    {
        if (!self::walletOn()) return 'Payments through Repair Access are switched off.';
        if ($order->status !== 'accepted') return 'Only accepted orders can be paid.';
        if (($p = self::payment((int) $order->id)) && $p->status === 'paid') return 'This order is already paid.';
        if (self::account((int) $order->trader_shop_id)->status !== 'active') return 'Your supplier has not connected their payment account yet.';
        if ((int) $order->total_pence < 30) return 'The order total is too small to pay by card.';
        return null;
    }

    /** Buyer starts paying an accepted order. Returns the URL to go to (Stripe Checkout, or straight back in sample mode). */
    public static function startTradePayment(int $buyer, int $actor, int $orderId, string $successUrl, string $cancelUrl): string
    {
        self::assertProviderUsable();
        $order = DB::table('ra_trade_orders')->where('id', $orderId)->where('buyer_shop_id', $buyer)->first();
        if (!$order) abort(404);
        if ($why = self::payBlocker($order)) throw ValidationException::withMessages(['payment' => $why]);
        $q = self::quote($order);
        $provider = self::provider();
        $payment = self::payment($orderId);
        $row = ['buyer_shop_id' => $buyer, 'trader_shop_id' => $order->trader_shop_id, 'total_pence' => $q['total'], 'commission_bps' => $q['bps'],
            'commission_pence' => $q['commission'], 'net_pence' => $q['net'], 'provider' => $provider, 'status' => 'pending', 'started_by' => $actor, 'updated_at' => now()];
        $payment ? DB::table('ra_trade_payments')->where('id', $payment->id)->update($row)
            : DB::table('ra_trade_payments')->insert($row + ['trade_order_id' => $orderId, 'created_at' => now()]);
        $payment = self::payment($orderId);
        self::audit($actor, $buyer, 'wallet.trade_payment_started', ['trade_order_id' => $orderId, 'provider' => $provider] + $q);
        if ($provider === 'fake') {
            self::markPaid($payment->id);
            return $successUrl;
        }
        $destination = self::account((int) $order->trader_shop_id)->stripe_account_id;
        $session = app(RaPlatformBilling::class)->client()->checkout->sessions->create([
            'mode' => 'payment', 'client_reference_id' => 'trade-'.$orderId, 'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => $q['total'], 'product_data' => ['name' => 'Trade order '.RaTradeBuying::ref($orderId)]]]],
            'payment_intent_data' => ['application_fee_amount' => $q['commission'], 'transfer_data' => ['destination' => $destination],
                'metadata' => ['ra_trade_order_id' => (string) $orderId]],
            'metadata' => ['ra_trade_payment_id' => (string) $payment->id],
        ], ['idempotency_key' => 'ra-trade-pay-'.$payment->id.'-'.$q['total'].'-'.$q['commission']]);
        DB::table('ra_trade_payments')->where('id', $payment->id)->update(['stripe_session_id' => $session->id, 'updated_at' => now()]);
        return $session->url;
    }

    /** Buyer is back from Stripe: confirm with Stripe before marking the order paid. */
    public static function confirmTradePayment(int $buyer, int $orderId): bool
    {
        $p = self::payment($orderId);
        if (!$p || (int) $p->buyer_shop_id !== $buyer) return false;
        if ($p->status === 'paid') return true;
        if ($p->provider !== 'stripe' || !$p->stripe_session_id) return false;
        $s = app(RaPlatformBilling::class)->client()->checkout->sessions->retrieve($p->stripe_session_id);
        if (($s->payment_status ?? null) !== 'paid' || (int) ($s->amount_total ?? -1) !== (int) $p->total_pence) return false;
        self::markPaid((int) $p->id);
        return true;
    }

    private static function markPaid(int $paymentId): void
    {
        DB::transaction(function () use ($paymentId) {
            $claimed = DB::table('ra_trade_payments')->where('id', $paymentId)->where('status', 'pending')->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            if (!$claimed) return;
            $p = DB::table('ra_trade_payments')->where('id', $paymentId)->first();
            $ref = RaTradeBuying::ref((int) $p->trade_order_id);
            $base = ['ra_shop_id' => $p->trader_shop_id, 'source_type' => 'trade_payment', 'source_id' => $p->id, 'created_at' => now(), 'updated_at' => now()];
            DB::table('ra_wallet_entries')->insertOrIgnore($base + ['kind' => 'trade_sale', 'amount_pence' => $p->total_pence, 'description' => 'Trade order '.$ref.' paid']);
            if ($p->commission_pence > 0) DB::table('ra_wallet_entries')->insertOrIgnore($base + ['kind' => 'commission', 'amount_pence' => -$p->commission_pence,
                'description' => 'Repair Access commission '.rtrim(rtrim(number_format($p->commission_bps / 100, 2), '0'), '.').'% on '.$ref]);
            self::audit(null, (int) $p->trader_shop_id, 'wallet.trade_payment_paid', ['trade_order_id' => $p->trade_order_id, 'total_pence' => $p->total_pence, 'commission_pence' => $p->commission_pence]);
        });
    }

    // ---- shared ------------------------------------------------------------------------

    private static function audit(?int $actor, ?int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function money(int $pence): string
    {
        return ($pence < 0 ? '-' : '').'£'.number_format(abs($pence) / 100, 2);
    }
}
