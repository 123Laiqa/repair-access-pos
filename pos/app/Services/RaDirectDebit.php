<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Stripe Bacs Direct Debit for shop bills (19 Dec call): the default way every shop pays, card as backup.
 *
 * Mandates are set up on Stripe's own pages (Checkout in setup mode: sort code, account number, account-holder
 * confirmation and the Direct Debit Guarantee). No micro-deposit check: a mandate is flagged for a manual check
 * only if its first collection fails. Collections take real money, so they run only with RA_DD_COLLECTIONS on,
 * platform charging on and "Keep it free" off. When a Direct Debit collection fails, the shop's saved card is
 * tried once.
 */
final class RaDirectDebit
{
    public function __construct(private RaPlatformBilling $billing) {}

    public static function enabled(): bool
    {
        return (bool) config('ra_direct_debit.enabled') && Schema::hasTable('ra_dd_mandates');
    }

    public function collecting(): bool
    {
        return self::enabled() && (bool) config('ra_direct_debit.collections') && $this->billing->chargingEnabled();
    }

    public static function mandate(int $shop): ?object
    {
        return Schema::hasTable('ra_dd_mandates') ? DB::table('ra_dd_mandates')->where('ra_shop_id', $shop)->first() : null;
    }

    public static function active(int $shop): bool
    {
        return (self::mandate($shop)->status ?? null) === 'active';
    }

    public static function preference(int $shop): string
    {
        return (Schema::hasTable('ra_billing_preferences') ? DB::table('ra_billing_preferences')->where('ra_shop_id', $shop)->value('method') : null) ?: 'direct_debit';
    }

    public static function setPreference(int $shop, string $method, int $actor): void
    {
        abort_unless(in_array($method, ['direct_debit', 'card'], true), 422);
        DB::table('ra_billing_preferences')->updateOrInsert(['ra_shop_id' => $shop], ['method' => $method, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($actor, $shop, 'dd.preference', ['method' => $method]);
    }

    /** Starts Stripe's mandate pages. Returns the URL to send the owner to. */
    public function start(int $shop, int $actor, string $email, string $name, string $successUrl, string $cancelUrl): string
    {
        if (!self::enabled()) throw ValidationException::withMessages(['direct_debit' => 'Direct Debit is not available yet.']);
        if (!$this->billing->secret()) throw ValidationException::withMessages(['direct_debit' => 'Direct Debit is not set up on Repair Access yet.']);
        $existing = self::mandate($shop);
        if (in_array($existing->status ?? null, ['pending', 'active'], true)) throw ValidationException::withMessages(['direct_debit' => 'Your Direct Debit is already set up.']);
        $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first();
        $customer = ($existing->stripe_customer_id ?? null) ?: ($plan->payment_customer_ref ?? null)
            ?: $this->billing->client()->customers->create(['email' => $email, 'name' => $name, 'metadata' => ['ra_shop_id' => (string) $shop]],
                ['idempotency_key' => 'ra-shop-cus-'.$shop])->id;
        $session = $this->billing->client()->checkout->sessions->create([
            'mode' => 'setup', 'currency' => 'gbp', 'payment_method_types' => ['bacs_debit'], 'customer' => $customer,
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'ref={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl, 'metadata' => ['ra_dd_shop' => (string) $shop],
            'setup_intent_data' => ['metadata' => ['ra_dd_shop' => (string) $shop]],
        ]);
        DB::table('ra_dd_mandates')->updateOrInsert(['ra_shop_id' => $shop], ['stripe_customer_id' => $customer, 'setup_session_id' => $session->id,
            'status' => 'setting_up', 'created_by' => $actor, 'updated_at' => now(), 'created_at' => $existing->created_at ?? now()]);
        self::audit($actor, $shop, 'dd.setup_started', []);
        return (string) $session->url;
    }

    /** Re-reads the finished Stripe session; only a completed session for this shop counts. Repeats are harmless. */
    public function confirm(int $shop, string $sessionId): bool
    {
        $m = self::mandate($shop);
        if (!$m || $m->setup_session_id !== $sessionId) return false;
        if (in_array($m->status, ['pending', 'active'], true)) return true;
        $s = $this->billing->client()->checkout->sessions->retrieve($sessionId, ['expand' => ['setup_intent.payment_method']]);
        if ((string) ($s->metadata->ra_dd_shop ?? '') !== (string) $shop || ($s->status ?? null) !== 'complete') return false;
        $intent = $s->setup_intent ?? null;
        if (!is_object($intent) || ($intent->status ?? null) !== 'succeeded') return false;
        $pm = $intent->payment_method;
        $bacs = is_object($pm) ? ($pm->bacs_debit ?? null) : null;
        DB::table('ra_dd_mandates')->where('id', $m->id)->update([
            'payment_method_id' => is_object($pm) ? $pm->id : (string) $pm,
            'mandate_id' => is_string($intent->mandate ?? null) ? $intent->mandate : ($intent->mandate->id ?? null),
            'bank_last4' => $bacs->last4 ?? null, 'sort_code' => $bacs->sort_code ?? null, 'status' => 'pending', 'updated_at' => now()]);
        self::setPreference($shop, 'direct_debit', (int) ($m->created_by ?? 0));
        self::audit(null, $shop, 'dd.mandate_pending', ['last4' => $bacs->last4 ?? null]);
        return true;
    }

    /** Verified platform Stripe webhook. Returns true when handled here. */
    public function handleWebhook(string $type, array $o): bool
    {
        if (!Schema::hasTable('ra_dd_mandates')) return false;
        if ($type === 'checkout.session.completed' && ($o['mode'] ?? '') === 'setup' && isset($o['metadata']['ra_dd_shop'])) {
            $this->confirm((int) $o['metadata']['ra_dd_shop'], (string) ($o['id'] ?? ''));
            return true;
        }
        if ($type === 'mandate.updated' && !empty($o['id'])) {
            $m = DB::table('ra_dd_mandates')->where('mandate_id', $o['id'])->first();
            if (!$m) return true;
            $status = ($o['status'] ?? '') === 'active' ? 'active' : (($o['status'] ?? '') === 'inactive' ? 'inactive' : 'pending');
            DB::table('ra_dd_mandates')->where('id', $m->id)->update(['status' => $status, 'updated_at' => now()]
                + ($status === 'active' && !$m->activated_at ? ['activated_at' => now()] : []));
            self::audit(null, (int) $m->ra_shop_id, 'dd.mandate_'.$status, []);
            return true;
        }
        $cid = (int) ($o['metadata']['ra_dd_collection_id'] ?? 0);
        if ($cid && in_array($type, ['payment_intent.succeeded', 'payment_intent.processing', 'payment_intent.payment_failed'], true)) {
            $this->settle($cid, $type, $o);
            return true;
        }
        return false;
    }

    /** Collect an amount by Direct Debit. Returns the collection id, or null when nothing was started. */
    public function collect(int $shop, string $kind, string $ref, int $amount): ?int
    {
        if (!$this->collecting() || $amount < 1) return null;
        $m = self::mandate($shop);
        if (($m->status ?? null) !== 'active' || !$m->payment_method_id) return null;
        $first = !DB::table('ra_dd_collections')->where('ra_shop_id', $shop)->where('method', 'bacs_debit')->exists();
        $id = DB::table('ra_dd_collections')->insertOrIgnore(['ra_shop_id' => $shop, 'kind' => $kind, 'ref' => $ref, 'amount_pence' => $amount,
            'method' => 'bacs_debit', 'status' => 'pending', 'first_for_mandate' => $first, 'created_at' => now(), 'updated_at' => now()]);
        if (!$id) return null; // already collected for this ref
        $row = DB::table('ra_dd_collections')->where('kind', $kind)->where('ref', $ref)->where('method', 'bacs_debit')->first();
        try {
            $pi = $this->billing->client()->paymentIntents->create([
                'amount' => $amount, 'currency' => 'gbp', 'customer' => $m->stripe_customer_id, 'payment_method' => $m->payment_method_id,
                'payment_method_types' => ['bacs_debit'], 'mandate' => $m->mandate_id, 'confirm' => true,
                'description' => 'Repair Access '.($kind === 'commission' ? 'trade commission' : 'bill').' '.$ref,
                'metadata' => ['ra_dd_collection_id' => (string) $row->id, 'ra_shop_id' => (string) $shop],
            ], ['idempotency_key' => 'ra-dd-'.$row->id]);
        } catch (\Throwable $e) {
            DB::table('ra_dd_collections')->where('id', $row->id)->update(['status' => 'failed', 'failure_reason' => mb_substr($e->getMessage(), 0, 200), 'updated_at' => now()]);
            self::audit(null, $shop, 'dd.collection_failed', ['collection_id' => $row->id, 'method' => 'bacs_debit']);
            return null;
        }
        DB::table('ra_dd_collections')->where('id', $row->id)->update(['payment_intent_id' => $pi->id, 'status' => 'processing', 'updated_at' => now()]);
        self::audit(null, $shop, 'dd.collection_started', ['collection_id' => $row->id, 'kind' => $kind, 'amount_pence' => $amount]);
        return (int) $row->id;
    }

    private function settle(int $cid, string $type, array $o): void
    {
        $c = DB::table('ra_dd_collections')->where('id', $cid)->first();
        if (!$c || ($o['id'] ?? null) !== $c->payment_intent_id || in_array($c->status, ['succeeded', 'failed'], true)) return;
        if ($type === 'payment_intent.processing') {
            DB::table('ra_dd_collections')->where('id', $cid)->update(['status' => 'processing', 'updated_at' => now()]);
            return;
        }
        if ($type === 'payment_intent.succeeded') {
            if ((int) ($o['amount_received'] ?? $o['amount'] ?? -1) !== (int) $c->amount_pence) {
                self::audit(null, (int) $c->ra_shop_id, 'dd.amount_mismatch', ['collection_id' => $cid]);
                return;
            }
            DB::transaction(function () use ($c) {
                DB::table('ra_dd_collections')->where('id', $c->id)->update(['status' => 'succeeded', 'updated_at' => now()]);
                if ($c->kind === 'statement') {
                    DB::table('ra_platform_statements')->where('id', (int) $c->ref)->where('status', '!=', 'paid')
                        ->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
                    DB::table('ra_platform_charges')->where('ra_platform_statement_id', (int) $c->ref)->where('status', 'billed')->update(['status' => 'paid', 'updated_at' => now()]);
                } else {
                    $origin = $c->fallback_of ?: $c->id;
                    DB::table('ra_trade_order_commissions')->where('ra_dd_collection_id', $origin)->update(['status' => 'collected', 'updated_at' => now()]);
                }
            });
            self::audit(null, (int) $c->ra_shop_id, 'dd.collection_succeeded', ['collection_id' => $c->id, 'method' => $c->method]);
            return;
        }
        $reason = mb_substr((string) ($o['last_payment_error']['message'] ?? 'Payment failed'), 0, 200);
        DB::table('ra_dd_collections')->where('id', $cid)->update(['status' => 'failed', 'failure_reason' => $reason, 'updated_at' => now()]);
        self::audit(null, (int) $c->ra_shop_id, 'dd.collection_failed', ['collection_id' => $cid, 'method' => $c->method]);
        if ($c->method === 'bacs_debit' && $c->first_for_mandate) {
            DB::table('ra_dd_mandates')->where('ra_shop_id', $c->ra_shop_id)->update(['needs_check' => true,
                'check_reason' => 'The first Direct Debit collection failed: '.$reason, 'updated_at' => now()]);
        }
        if ($c->method === 'bacs_debit') $this->cardFallback($c);
        $origin = $c->fallback_of ?: $c->id;
        $backupRunning = DB::table('ra_dd_collections')->where('fallback_of', $origin)->whereIn('status', ['pending', 'processing'])->exists();
        if ($c->kind === 'commission' && !$backupRunning) RaTradeCommission::released((int) $origin);
    }

    /** One card attempt when a Direct Debit collection fails, using the card saved on the shop's plan. */
    private function cardFallback(object $c): void
    {
        $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $c->ra_shop_id)->first();
        $card = $plan->payment_method_ref ?? null;
        if (!$this->collecting() || !$card || !str_starts_with((string) $card, 'pm_') || !($plan->payment_customer_ref ?? null)) return;
        $id = DB::table('ra_dd_collections')->insertOrIgnore(['ra_shop_id' => $c->ra_shop_id, 'kind' => $c->kind, 'ref' => $c->ref, 'amount_pence' => $c->amount_pence,
            'method' => 'card', 'status' => 'pending', 'fallback_of' => $c->id, 'created_at' => now(), 'updated_at' => now()]);
        if (!$id) return;
        $row = DB::table('ra_dd_collections')->where('kind', $c->kind)->where('ref', $c->ref)->where('method', 'card')->first();
        try {
            $pi = $this->billing->client()->paymentIntents->create([
                'amount' => (int) $c->amount_pence, 'currency' => 'gbp', 'customer' => $plan->payment_customer_ref, 'payment_method' => $card,
                'off_session' => true, 'confirm' => true, 'description' => 'Repair Access '.$c->kind.' '.$c->ref.' (card backup)',
                'metadata' => ['ra_dd_collection_id' => (string) $row->id, 'ra_shop_id' => (string) $c->ra_shop_id],
            ], ['idempotency_key' => 'ra-dd-'.$row->id]);
            DB::table('ra_dd_collections')->where('id', $row->id)->update(['payment_intent_id' => $pi->id, 'status' => 'processing', 'updated_at' => now()]);
        } catch (\Throwable $e) {
            DB::table('ra_dd_collections')->where('id', $row->id)->update(['status' => 'failed', 'failure_reason' => mb_substr($e->getMessage(), 0, 200), 'updated_at' => now()]);
        }
        self::audit(null, (int) $c->ra_shop_id, 'dd.card_fallback', ['collection_id' => $row->id]);
    }

    /** Daily run: open statements of Direct Debit shops, then trade commission that is due. */
    public function run(): array
    {
        $out = ['statements' => 0, 'commission' => 0];
        if (!$this->collecting()) return $out;
        $shops = DB::table('ra_dd_mandates')->where('status', 'active')->pluck('ra_shop_id');
        foreach (DB::table('ra_platform_statements')->whereIn('ra_shop_id', $shops)->where('status', 'open')->where('total_pence', '>', 0)->get() as $st) {
            if (self::preference((int) $st->ra_shop_id) !== 'direct_debit') continue;
            if ($this->collect((int) $st->ra_shop_id, 'statement', (string) $st->id, (int) $st->total_pence)) $out['statements']++;
        }
        $out['commission'] = app(RaTradeCommission::class)->collectDue();
        return $out;
    }

    /**
     * Direct Debit perks (verified badge, top spot for nearby repairs, free premium theme): on in the POS and the
     * marketplace only with RA_DD_PERKS on, the perk ticked in Commercial settings and, unless Super Admin untick
     * "Perks need Direct Debit", an active mandate.
     */
    public static function perk(int $shop, string $perk): bool
    {
        if (!in_array($perk, ['verified_badge', 'nearby_repairs', 'free_premium_theme'], true)) return false;
        if (!self::enabled() || !config('ra_direct_debit.perks')) return false;
        if (!RaCommercialSettings::get('perk_'.$perk)) return false;
        return !RaCommercialSettings::get('perks_need_direct_debit') || self::active($shop);
    }

    public static function audit(?int $actor, ?int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor ?: null, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
