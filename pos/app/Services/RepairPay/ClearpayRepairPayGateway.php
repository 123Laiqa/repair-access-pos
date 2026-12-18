<?php

namespace App\Services\RepairPay;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clearpay (pay in 4) with the shop's own merchant account, API v2. The checkout carries the pay link reference; the
 * payment is captured once (retries look the payment up by token first) and counts only when Clearpay APPROVED it for
 * the link's amount in GBP.
 */
final class ClearpayRepairPayGateway implements RepairPayGateway
{
    private function settings(object $link): object
    {
        return PayLaterSettings::offered((int) $link->ra_shop_id, 'clearpay') ?? throw ValidationException::withMessages(['clearpay' => 'Clearpay isn\'t available for this shop.']);
    }

    public function start(object $link, string $successUrl, string $cancelUrl): array
    {
        $s = $this->settings($link);
        $customer = $link->ra_customer_id ? DB::table('ra_customers')->where('id', $link->ra_customer_id)->where('ra_shop_id', $link->ra_shop_id)->first() : null;
        if (!$customer || !filter_var((string) $customer->email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['clearpay' => 'Clearpay needs your email address. Please ask the shop to add it, or pay by card.']);
        }
        $parts = preg_split('/\s+/', trim((string) $customer->name), 2);
        $r = PayLaterSettings::http('clearpay', $s)->post('/v2/checkouts', [
            'amount' => ['amount' => PayLaterSettings::money((int) $link->amount_pence), 'currency' => 'GBP'],
            'consumer' => ['email' => $customer->email, 'givenNames' => $parts[0] ?? '', 'surname' => $parts[1] ?? ($parts[0] ?? '')],
            'merchant' => ['redirectConfirmUrl' => $successUrl, 'redirectCancelUrl' => $cancelUrl],
            'merchantReference' => 'ra-pay-link-'.$link->id,
            'items' => [['name' => mb_substr((string) $link->description, 0, 255), 'quantity' => 1, 'price' => ['amount' => PayLaterSettings::money((int) $link->amount_pence), 'currency' => 'GBP']]]]);
        if (!$r->successful() || !$r->json('token') || !$r->json('redirectCheckoutUrl')) {
            throw ValidationException::withMessages(['clearpay' => 'Clearpay could not start the payment (the amount may be outside Clearpay\'s limits). Try card instead.']);
        }
        return ['session_id' => (string) $r->json('token'), 'redirect_url' => (string) $r->json('redirectCheckoutUrl')];
    }

    public function verify(object $link): array
    {
        $none = ['paid' => false, 'amount_pence' => 0, 'currency' => 'GBP'];
        $http = PayLaterSettings::http('clearpay', $this->settings($link));
        $token = (string) $link->gateway_session_id;
        $p = $http->get('/v2/payments/token:'.rawurlencode($token));
        if ($p->status() === 404) {
            $p = $http->post('/v2/payments/capture', ['token' => $token, 'merchantReference' => 'ra-pay-link-'.$link->id, 'requestId' => 'ra-capture-'.$link->id.'-'.substr(hash('sha256', $token), 0, 16)]);
        }
        if (!$p->successful() || $p->json('merchantReference') !== 'ra-pay-link-'.$link->id) return $none;
        $paid = $p->json('status') === 'APPROVED';
        return ['paid' => $paid, 'amount_pence' => $paid ? (int) round(((float) $p->json('originalAmount.amount')) * 100) : 0,
            'currency' => strtoupper((string) $p->json('originalAmount.currency', 'GBP'))];
    }

    public function name(): string { return 'clearpay'; }
}
