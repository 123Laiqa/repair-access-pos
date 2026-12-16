<?php

namespace App\Services\RepairPay;

use App\Services\RaStripePaymentService;

/** Uses the shop's own Stripe account (the keys saved for online payments). */
final class StripeRepairPayGateway implements RepairPayGateway
{
    public function __construct(private RaStripePaymentService $stripe) {}

    public function start(object $link, string $successUrl, string $cancelUrl): array
    {
        $mode = (string) config('ra_stripe.mode', 'test');
        $this->stripe->assertCreation((int) $link->ra_shop_id, $mode);
        $session = $this->stripe->clientForShop((int) $link->ra_shop_id, $mode)->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) $link->amount_pence,
                'product_data' => ['name' => $link->description]]]],
            'success_url' => $successUrl.'?session={CHECKOUT_SESSION_ID}', 'cancel_url' => $cancelUrl,
            'client_reference_id' => 'repair-pay-link-'.$link->id,
            'metadata' => ['ra_repair_pay_link_id' => (string) $link->id, 'ra_shop_id' => (string) $link->ra_shop_id, 'ra_repair_id' => (string) $link->ra_repair_id],
            'expires_at' => now()->addMinutes(max(30, $this->stripe->linkMinutes((int) $link->ra_shop_id)))->getTimestamp(),
        ], ['idempotency_key' => 'ra-repair-pay-link-'.$link->id.'-'.substr(hash('sha256', $link->token_hash.$link->updated_at), 0, 16)]);
        return ['session_id' => $session->id, 'redirect_url' => $session->url];
    }

    public function verify(object $link): array
    {
        $mode = (string) config('ra_stripe.mode', 'test');
        $session = $this->stripe->clientForShop((int) $link->ra_shop_id, $mode)->checkout->sessions->retrieve($link->gateway_session_id);
        $ours = ($session->metadata['ra_repair_pay_link_id'] ?? null) === (string) $link->id;
        return ['paid' => $ours && $session->payment_status === 'paid', 'amount_pence' => (int) $session->amount_total,
            'currency' => strtoupper((string) $session->currency)];
    }

    public function name(): string { return 'stripe'; }
}
