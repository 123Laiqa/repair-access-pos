<?php

namespace App\Services;

use App\Support\{RaDedicatedStorefront, RaStaffPortalOrigin, StorefrontTenant};
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * S2: shop payment-method switches, per-workflow permissions and server-side eligibility.
 * A method is offered only when it is enabled for the shop, allowed for the workflow and its provider is ready.
 * Sell-to-us never collects a customer payment.
 */
class RaPaymentMethods
{
    public const METHODS = ['card' => 'Card', 'google_pay' => 'Google Pay', 'apple_pay' => 'Apple Pay', 'paypal' => 'PayPal', 'klarna' => 'Klarna', 'pay_at_store' => 'Pay at store'];
    public const WORKFLOWS = ['buy' => 'Buy', 'sell' => 'Sell to us', 'repair' => 'Repair'];
    /** Methods that go through Stripe Checkout and therefore need Stripe ready in the mode. */
    public const STRIPE_METHODS = ['card', 'google_pay', 'apple_pay', 'klarna'];

    public function __construct(private RaStripePaymentService $stripe) {}

    public function mode(int $shopId): string
    {
        $mode = (string) config('ra_stripe.mode', 'test');
        return in_array($mode, ['test', 'live'], true) ? $mode : 'test';
    }

    public function shopSwitches(int $shopId, ?string $mode = null): array
    {
        $mode ??= $this->mode($shopId);
        $rows = DB::table('ra_payment_method_settings')->where('ra_shop_id', $shopId)->where('mode', $mode)->pluck('enabled', 'method');
        return collect(self::METHODS)->mapWithKeys(fn ($l, $m) => [$m => (bool) ($rows[$m] ?? false)])->all();
    }

    public function workflowMatrix(int $shopId): array
    {
        $rows = DB::table('ra_workflow_payment_methods')->where('ra_shop_id', $shopId)->get()->groupBy('workflow');
        $out = [];
        foreach (self::WORKFLOWS as $w => $l) {
            $set = ($rows[$w] ?? collect())->pluck('allowed', 'method');
            foreach (self::METHODS as $m => $ml) $out[$w][$m] = $w === 'sell' ? false : (bool) ($set[$m] ?? false);
        }
        return $out;
    }

    /**
     * Saves switches for the active mode, the workflow matrix and an optional Klarna secret.
     * A blank Klarna secret keeps the stored value; 'klarna_inherit' clears the override.
     */
    public function save(int $shopId, array $in, ?int $actor = null): void
    {
        $mode = in_array($in['mode'] ?? null, ['test', 'live'], true) ? $in['mode'] : $this->mode($shopId);
        $klarna = trim((string) ($in['klarna_secret_key'] ?? ''));
        if ($klarna !== '') {
            if ($this->stripe->apiKeyMode($klarna, 'sk') !== $mode) {
                throw ValidationException::withMessages(['klarna_secret_key' => "Klarna key must be a Stripe $mode secret key (sk_)."]);
            }
            if (!DB::table('ra_stripe_settings')->where('ra_shop_id', $shopId)->where('mode', $mode)->exists()) {
                throw ValidationException::withMessages(['klarna_secret_key' => 'Save Stripe keys for this mode before adding a Klarna override.']);
            }
        }
        DB::transaction(function () use ($shopId, $mode, $in, $klarna, $actor) {
            foreach (self::METHODS as $m => $l) {
                DB::table('ra_payment_method_settings')->updateOrInsert(['ra_shop_id' => $shopId, 'mode' => $mode, 'method' => $m],
                    ['enabled' => !empty($in['methods'][$m]), 'updated_at' => now(), 'created_at' => now()]);
            }
            foreach (self::WORKFLOWS as $w => $wl) foreach (self::METHODS as $m => $l) {
                DB::table('ra_workflow_payment_methods')->updateOrInsert(['ra_shop_id' => $shopId, 'workflow' => $w, 'method' => $m],
                    ['allowed' => $w !== 'sell' && !empty($in['workflow'][$w][$m]), 'updated_at' => now(), 'created_at' => now()]);
            }
            $stripeRow = DB::table('ra_stripe_settings')->where('ra_shop_id', $shopId)->where('mode', $mode);
            if ($klarna !== '') $stripeRow->update(['klarna_secret_key_encrypted' => Crypt::encryptString($klarna), 'updated_at' => now()]);
            elseif (!empty($in['klarna_inherit'])) $stripeRow->update(['klarna_secret_key_encrypted' => null, 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shopId, 'action' => 'website.payment_methods_saved',
                'details' => json_encode(['mode' => $mode, 'klarna_override_changed' => $klarna !== '' || !empty($in['klarna_inherit'])]), 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public function klarnaSource(int $shopId, string $mode): string
    {
        $row = DB::table('ra_stripe_settings')->where('ra_shop_id', $shopId)->where('mode', $mode)->first();
        if (!$row) return 'none';
        return $row->klarna_secret_key_encrypted ? 'override' : 'inherited';
    }

    public function stripeReady(int $shopId, string $mode): bool
    {
        $r = $this->stripe->localReadiness($shopId, $mode);
        return (bool) ($r['available'] ?? false);
    }

    public static function topMobileOnlineHold(int $shopId): bool
    {
        // Use the customer forwarder's authenticated binding, never a client-supplied hostname.
        if ($shopId !== 26 || !StorefrontTenant::bound() || StorefrontTenant::shop() !== 26) return false;
        $host = 'testweb.topmobilerepair.co.uk';
        $site = RaStaffPortalOrigin::site();
        return $site && $site->host === $host && (int)$site->ra_shop_id === 26
            && (int)$site->default_branch_id === 30 && StorefrontTenant::domain() === $host
            && StorefrontTenant::branch() === 30 && request()->isSecure() && request()->getHost() === $host
            && request()->attributes->get(RaDedicatedStorefront::ORIGIN) === true
            && request()->attributes->get(RaDedicatedStorefront::CUSTOMER) === true;
    }

    /** Methods a customer may use for this workflow right now. */
    public function eligible(int $shopId, string $workflow): array
    {
        if (!isset(self::WORKFLOWS[$workflow]) || $workflow === 'sell') return [];
        $mode = $this->mode($shopId);
        $switch = $this->shopSwitches($shopId, $mode);
        $matrix = $this->workflowMatrix($shopId)[$workflow];
        // Public instalment copy and checkout share the verified signed-site decision.
        if (RaTestwebPaymentReview::signed($shopId)) {
            $online = app(RaTestwebPaymentReview::class)->methods($shopId, $workflow);
            if ($switch['pay_at_store'] && $matrix['pay_at_store']) $online[] = 'pay_at_store';
            return $online;
        }
        // Top Mobile's testweb merchant identity is unverified. Keep counter
        // choices intact even if inventory or service methods are published.
        $ready = !self::topMobileOnlineHold($shopId) && !RaPaymentAccountHold::held($shopId, $mode) && $this->stripeReady($shopId, $mode);
        $out = [];
        foreach (self::METHODS as $m => $l) {
            if (!$switch[$m] || !$matrix[$m]) continue;
            if (in_array($m, self::STRIPE_METHODS, true) && !$ready) continue;
            if ($m === 'paypal') continue; // PayPal provider integration is deferred; never offered until it exists.
            $out[] = $m;
        }
        return $out;
    }

    /** Enforced at booking/checkout creation; a hidden UI option cannot be bypassed by posting the method. */
    public function assertAllowed(int $shopId, string $workflow, ?string $method): ?string
    {
        if ($workflow === 'sell') {
            if ($method !== null && $method !== '' && $method !== 'none') throw ValidationException::withMessages(['payment_method' => 'Sell-to-us bookings never take a payment.']);
            return null;
        }
        if (!in_array($method, $this->eligible($shopId, $workflow), true)) {
            throw ValidationException::withMessages(['payment_method' => 'That payment method is not available for this booking.']);
        }
        return $method;
    }

    /** Stripe Checkout payment_method_types for an eligible online method. */
    public static function stripeTypes(string $method): array
    {
        return match ($method) {
            'klarna' => ['klarna'],
            // Apple Pay and Google Pay are wallets on the card rail in Stripe Checkout.
            'card', 'google_pay', 'apple_pay' => ['card'],
            default => throw new \InvalidArgumentException('Not a Stripe method'),
        };
    }

    /**
     * Sandbox outcome mapping for manual testing without live providers: a hosted-checkout result maps to the
     * booking payment_state. Pay at store is always 'due' and never captured online.
     */
    public static function stateFor(string $method, string $outcome = 'pending'): string
    {
        if ($method === 'pay_at_store') return 'due';
        return match ($outcome) { 'paid' => 'paid', 'failed', 'declined' => 'failed', 'cancelled', 'expired' => 'cancelled', default => 'pending' };
    }
}
