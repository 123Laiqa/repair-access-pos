<?php

namespace App\Services\Trial;

use App\Services\RaPlatformBilling;
use Illuminate\Validation\ValidationException;

/**
 * Stripe Checkout in "setup" mode on the platform's Stripe account, TEST keys only.
 * It saves a card for later; it does not create a charge or a subscription.
 */
final class StripeTestTrialGateway implements TrialPaymentGateway
{
    public function __construct(private RaPlatformBilling $billing) {}

    public static function available(RaPlatformBilling $billing): bool
    {
        $secret = $billing->secret();
        return $billing->settings()->mode === 'test' && is_string($secret) && preg_match('/^(sk|rk)_test_/', $secret) === 1;
    }

    public function name(): string { return 'stripe_test'; }

    public function start(object $signup, string $returnUrl, string $cancelUrl): array
    {
        if (!self::available($this->billing)) throw ValidationException::withMessages(['payment' => 'Test payments are not set up yet.']);
        $stripe = $this->billing->client();
        $customer = $stripe->customers->create(['email' => $signup->email, 'name' => $signup->shop_name,
            'metadata' => ['ra_trial_signup' => $signup->public_id]], ['idempotency_key' => 'ra-trial-cus-'.$signup->public_id]);
        $session = $stripe->checkout->sessions->create([
            'mode' => 'setup', 'currency' => 'gbp', 'payment_method_types' => ['card'], 'customer' => $customer->id,
            'success_url' => $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').'ref={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'metadata' => ['ra_trial_signup' => $signup->public_id],
        ]);
        return ['ref' => $session->id, 'url' => $session->url];
    }

    public function confirm(object $signup, string $ref): ?array
    {
        if ($signup->payment_ref !== $ref || !str_starts_with($ref, 'cs_test_')) return null;
        $session = $this->billing->client()->checkout->sessions->retrieve($ref, ['expand' => ['setup_intent.payment_method']]);
        if (($session->metadata->ra_trial_signup ?? null) !== $signup->public_id) return null;
        $intent = $session->setup_intent ?? null;
        if (($session->status ?? null) !== 'complete' || !is_object($intent) || ($intent->status ?? null) !== 'succeeded') return null;
        $pm = $intent->payment_method;
        $label = is_object($pm) && isset($pm->card) ? ucfirst((string) $pm->card->brand).' ending '.$pm->card->last4 : 'Card saved';
        return ['event' => 'stripe:'.$ref, 'method' => is_object($pm) ? $pm->id : (string) $pm, 'label' => $label];
    }
}
