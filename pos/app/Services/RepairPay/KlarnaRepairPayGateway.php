<?php

namespace App\Services\RepairPay;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Klarna with the shop's own account: a Klarna Payments session shown on Klarna's Hosted Payment Page, which places
 * and captures the order itself. Paid only when Klarna's order for this link is CAPTURED for the exact amount in GBP.
 */
final class KlarnaRepairPayGateway implements RepairPayGateway
{
    private function settings(object $link): object
    {
        return PayLaterSettings::offered((int) $link->ra_shop_id, 'klarna') ?? throw ValidationException::withMessages(['klarna' => 'Klarna isn\'t available for this shop.']);
    }

    public function start(object $link, string $successUrl, string $cancelUrl): array
    {
        $s = $this->settings($link);
        $http = PayLaterSettings::http('klarna', $s);
        $amount = (int) $link->amount_pence;
        $session = $http->post('/payments/v1/sessions', ['acquiring_channel' => 'ECOMMERCE', 'intent' => 'buy', 'purchase_country' => 'GB', 'purchase_currency' => 'GBP',
            'locale' => 'en-GB', 'order_amount' => $amount, 'order_tax_amount' => 0, 'merchant_reference1' => 'ra-pay-link-'.$link->id,
            'order_lines' => [['type' => 'digital', 'name' => mb_substr((string) $link->description, 0, 255), 'quantity' => 1, 'unit_price' => $amount,
                'tax_rate' => 0, 'total_amount' => $amount, 'total_tax_amount' => 0]]]);
        if (!$session->successful() || !$session->json('session_id')) throw ValidationException::withMessages(['klarna' => 'Klarna could not start the payment. Try card instead.']);
        $hpp = $http->post('/hpp/v1/sessions', [
            'payment_session_url' => rtrim((string) ($s->sandbox ? config('ra_pay_later.klarna.sandbox_api') : config('ra_pay_later.klarna.api')), '/').'/payments/v1/sessions/'.$session->json('session_id'),
            'merchant_urls' => ['success' => $successUrl, 'cancel' => $cancelUrl, 'back' => $cancelUrl, 'failure' => $cancelUrl, 'error' => $cancelUrl],
            'options' => ['place_order_mode' => 'CAPTURE_ORDER']]);
        if (!$hpp->successful() || !$hpp->json('session_id') || !$hpp->json('redirect_url')) throw ValidationException::withMessages(['klarna' => 'Klarna could not start the payment. Try card instead.']);
        return ['session_id' => (string) $hpp->json('session_id'), 'redirect_url' => (string) $hpp->json('redirect_url')];
    }

    public function verify(object $link): array
    {
        $none = ['paid' => false, 'amount_pence' => 0, 'currency' => 'GBP'];
        $http = PayLaterSettings::http('klarna', $this->settings($link));
        $hpp = $http->get('/hpp/v1/sessions/'.rawurlencode((string) $link->gateway_session_id));
        if (!$hpp->successful() || $hpp->json('status') !== 'COMPLETED' || !$hpp->json('order_id')) return $none;
        $order = $http->get('/ordermanagement/v1/orders/'.rawurlencode((string) $hpp->json('order_id')));
        if (!$order->successful() || $order->json('merchant_reference1') !== 'ra-pay-link-'.$link->id) return $none;
        $paid = $order->json('status') === 'CAPTURED' && in_array($order->json('fraud_status'), ['ACCEPTED', null], true)
            && (int) $order->json('captured_amount') === (int) $order->json('order_amount');
        return ['paid' => $paid, 'amount_pence' => $paid ? (int) $order->json('captured_amount') : 0, 'currency' => strtoupper((string) $order->json('purchase_currency', 'GBP'))];
    }

    public function name(): string { return 'klarna'; }
}
