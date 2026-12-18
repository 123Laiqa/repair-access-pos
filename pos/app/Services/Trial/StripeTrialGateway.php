<?php

namespace App\Services\Trial;

use App\Services\RaPlatformBilling;
use Illuminate\Validation\ValidationException;

/**
 * Stripe Checkout in "setup" mode on the platform's Stripe account: saves a card for
 * later and never charges here. TEST keys always work; LIVE keys only while
 * ra_trial.live_payments is on (product owner approval) and the platform Stripe
 * settings are in live mode.
 */
final class StripeTrialGateway implements TrialPaymentGateway
{
    public function __construct(private RaPlatformBilling $billing) {}

    /** 'test', 'live' or null when the platform key may not be used for trials. */
    public static function mode(RaPlatformBilling $billing): ?string
    {
        $secret = $billing->secret();
        if (!is_string($secret)) return null;
        $mode = $billing->settings()->mode;
        if ($mode === 'test' && preg_match('/^(sk|rk)_test_/', $secret)) return 'test';
        if ($mode === 'live' && preg_match('/^(sk|rk)_live_/', $secret) && config('ra_trial.live_payments')) return 'live';
        return null;
    }

    public static function available(RaPlatformBilling $billing): bool
    {
        return self::mode($billing) !== null;
    }

    public function name(): string
    {
        return 'stripe_'.(self::mode($this->billing) ?? 'test');
    }

    /** Checkout for a new trial signup. */
    public function start(object $signup, string $returnUrl, string $cancelUrl): array
    {
        $this->guard();
        $customer = $this->billing->client()->customers->create(['email' => $signup->email, 'name' => $signup->shop_name,
            'metadata' => ['ra_trial_signup' => $signup->public_id]], ['idempotency_key' => 'ra-trial-cus-'.$signup->public_id]);
        return $this->session($customer->id, ['ra_trial_signup' => $signup->public_id], $returnUrl, $cancelUrl);
    }

    /** Checkout to replace the card on an existing plan (same Stripe customer). */
    public function startCardUpdate(object $plan, string $returnUrl, string $cancelUrl): array
    {
        $this->guard();
        if (!$plan->payment_customer_ref) throw ValidationException::withMessages(['card' => 'This plan has no saved payment details to update.']);
        return $this->session($plan->payment_customer_ref, ['ra_shop_plan' => (string) $plan->ra_shop_id], $returnUrl, $cancelUrl);
    }

    /** Item 10: first card for a shop that signed up free. Creates its Stripe customer once; setup mode, nothing charged. */
    public function startAddCard(object $plan, string $email, string $name, string $returnUrl, string $cancelUrl): array
    {
        $this->guard();
        $customer = $plan->payment_customer_ref ?: $this->billing->client()->customers->create(['email' => $email, 'name' => $name,
            'metadata' => ['ra_shop_id' => (string) $plan->ra_shop_id]], ['idempotency_key' => 'ra-shop-cus-'.$plan->ra_shop_id])->id;
        return ['customer' => $customer] + $this->session($customer, ['ra_shop_plan' => (string) $plan->ra_shop_id], $returnUrl, $cancelUrl);
    }

    public function confirm(object $signup, string $ref): ?array
    {
        if ($signup->payment_ref !== $ref) return null;
        return $this->completed($ref, 'ra_trial_signup', $signup->public_id);
    }

    public function confirmCardUpdate(object $plan, string $ref): ?array
    {
        if ($plan->card_ref !== $ref) return null;
        return $this->completed($ref, 'ra_shop_plan', (string) $plan->ra_shop_id);
    }

    private function guard(): void
    {
        if (!self::available($this->billing)) throw ValidationException::withMessages(['payment' => 'Card payments are not set up yet.']);
    }

    private function session(string $customer, array $meta, string $returnUrl, string $cancelUrl): array
    {
        $session = $this->billing->client()->checkout->sessions->create([
            'mode' => 'setup', 'currency' => 'gbp', 'payment_method_types' => ['card'], 'customer' => $customer,
            'success_url' => $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').'ref={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl, 'metadata' => $meta,
        ]);
        return ['ref' => $session->id, 'url' => $session->url];
    }

    /** Re-reads the session from Stripe; only a finished session for this record counts. */
    private function completed(string $ref, string $metaKey, string $metaValue): ?array
    {
        $mode = self::mode($this->billing);
        if (!$mode || !str_starts_with($ref, 'cs_'.$mode.'_')) return null;
        $session = $this->billing->client()->checkout->sessions->retrieve($ref, ['expand' => ['setup_intent.payment_method']]);
        if ((string) ($session->metadata->{$metaKey} ?? '') !== $metaValue) return null;
        $intent = $session->setup_intent ?? null;
        if (($session->status ?? null) !== 'complete' || !is_object($intent) || ($intent->status ?? null) !== 'succeeded') return null;
        $pm = $intent->payment_method;
        $label = is_object($pm) && isset($pm->card) ? ucfirst((string) $pm->card->brand).' ending '.$pm->card->last4 : 'Card saved';
        $customer = $session->customer ?? null;
        return ['event' => 'stripe:'.$ref, 'method' => is_object($pm) ? $pm->id : (string) $pm, 'label' => $label,
            'customer' => is_object($customer) ? $customer->id : (is_string($customer) ? $customer : null)];
    }
}
