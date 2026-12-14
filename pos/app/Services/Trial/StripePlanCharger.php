<?php

namespace App\Services\Trial;

use App\Services\RaPlatformBilling;

/** Off-session PaymentIntent on the platform Stripe account, in the plan's own mode only. */
final class StripePlanCharger implements PlanChargeGateway, PlanRefundGateway
{
    public function __construct(private RaPlatformBilling $billing) {}

    public function charge(object $plan, int $pence, string $key): array
    {
        if (StripeTrialGateway::mode($this->billing) !== $plan->payment_mode) {
            return ['status' => 'failed', 'ref' => null, 'error' => 'Stripe is not set up in '.$plan->payment_mode.' mode, so no charge was attempted.'];
        }
        if (!$plan->payment_customer_ref || !$plan->payment_method_ref) {
            return ['status' => 'requires_action', 'ref' => null, 'error' => 'No saved card. The owner needs to add one.'];
        }
        try {
            $pi = $this->billing->client()->paymentIntents->create([
                'amount' => $pence, 'currency' => 'gbp', 'customer' => $plan->payment_customer_ref, 'payment_method' => $plan->payment_method_ref,
                'off_session' => true, 'confirm' => true, 'description' => 'Repair Access POS monthly plan',
                'metadata' => ['ra_shop_id' => (string) $plan->ra_shop_id, 'ra_plan_charge' => $key],
            ], ['idempotency_key' => $key]);
        } catch (\Stripe\Exception\CardException $e) {
            $code = (string) $e->getStripeCode();
            $pi = $e->getError()?->payment_intent ?? null;
            return ['status' => $code === 'authentication_required' ? 'requires_action' : 'failed',
                'ref' => is_object($pi) ? ($pi->id ?? null) : null, 'error' => mb_substr($e->getMessage() ?: 'Card declined.', 0, 250)];
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return ['status' => 'failed', 'ref' => null, 'error' => mb_substr('Stripe error: '.$e->getMessage(), 0, 250)];
        }
        $status = (string) ($pi->status ?? '');
        if ($status === 'succeeded') return ['status' => 'succeeded', 'ref' => $pi->id, 'error' => null];
        if (in_array($status, ['requires_action', 'requires_payment_method'], true)) {
            return ['status' => 'requires_action', 'ref' => $pi->id, 'error' => 'The bank needs the card holder to confirm this payment.'];
        }
        return ['status' => 'failed', 'ref' => $pi->id ?? null, 'error' => 'Payment status: '.$status];
    }

    /** Refund in the plan's own mode only (a test plan never reaches live Stripe). */
    public function refund(object $plan, string $paymentRef, int $pence, string $key): array
    {
        if (StripeTrialGateway::mode($this->billing) !== $plan->payment_mode) {
            return ['status' => 'failed', 'ref' => null, 'error' => 'Stripe is not set up in '.$plan->payment_mode.' mode, so no refund was attempted.'];
        }
        try {
            $r = $this->billing->client()->refunds->create(['payment_intent' => $paymentRef, 'amount' => $pence,
                'metadata' => ['ra_shop_id' => (string) $plan->ra_shop_id, 'ra_plan_refund' => $key]], ['idempotency_key' => $key]);
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return ['status' => 'failed', 'ref' => null, 'error' => mb_substr('Stripe error: '.$e->getMessage(), 0, 250)];
        }
        return in_array((string) ($r->status ?? ''), ['succeeded', 'pending'], true)
            ? ['status' => 'succeeded', 'ref' => $r->id, 'error' => null] : ['status' => 'failed', 'ref' => $r->id ?? null, 'error' => 'Refund status: '.($r->status ?? '?')];
    }
}
