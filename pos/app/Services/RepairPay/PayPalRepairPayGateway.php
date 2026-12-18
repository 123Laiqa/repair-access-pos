<?php

namespace App\Services\RepairPay;

use Illuminate\Support\Facades\{Crypt, DB, Http};
use Illuminate\Validation\ValidationException;

/**
 * PayPal Orders v2 with the shop's own REST app. The order carries the pay link id; it is captured only after the
 * customer approves it, and counts as paid only when PayPal shows the capture COMPLETED for the link's amount in GBP.
 */
final class PayPalRepairPayGateway implements RepairPayGateway
{
    public static function settings(int $shop): ?object
    {
        if (!config('ra_paypal.enabled')) return null;
        return DB::table('ra_paypal_settings')->where('ra_shop_id', $shop)->where('enabled', true)->first();
    }

    private static function base(object $s): string
    {
        return $s->sandbox ? config('ra_paypal.sandbox_api') : config('ra_paypal.api');
    }

    public static function token(object $s): string
    {
        $r = Http::asForm()->timeout(20)->withBasicAuth($s->client_id, Crypt::decryptString($s->secret_encrypted))
            ->post(self::base($s).'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if (!$r->successful() || !$r->json('access_token')) throw ValidationException::withMessages(['paypal' => 'PayPal did not accept the client ID and secret.']);
        return (string) $r->json('access_token');
    }

    private function http(object $s)
    {
        return Http::baseUrl(self::base($s))->timeout(20)->acceptJson()->asJson()->withToken(self::token($s));
    }

    private function shopSettings(object $link): object
    {
        $s = self::settings((int) $link->ra_shop_id);
        if (!$s) throw ValidationException::withMessages(['paypal' => 'PayPal isn\'t available for this shop.']);
        return $s;
    }

    public function start(object $link, string $successUrl, string $cancelUrl): array
    {
        $s = $this->shopSettings($link);
        $shopName = (string) DB::table('ra_shops')->where('id', $link->ra_shop_id)->value('name');
        $r = $this->http($s)->withHeaders(['PayPal-Request-Id' => 'ra-pay-link-'.$link->id.'-'.substr($link->token_hash, 0, 12).'-'.strtotime((string) $link->updated_at)])
            ->post('/v2/checkout/orders', ['intent' => 'CAPTURE', 'purchase_units' => [[
                'reference_id' => 'ra-pay-link-'.$link->id, 'custom_id' => (string) $link->id, 'description' => mb_substr((string) $link->description, 0, 120),
                'amount' => ['currency_code' => 'GBP', 'value' => number_format($link->amount_pence / 100, 2, '.', '')]]],
                'payment_source' => ['paypal' => ['experience_context' => ['brand_name' => mb_substr($shopName, 0, 127), 'shipping_preference' => 'NO_SHIPPING',
                    'user_action' => 'PAY_NOW', 'return_url' => $successUrl, 'cancel_url' => $cancelUrl]]]]);
        $approve = collect((array) $r->json('links'))->first(fn ($l) => in_array($l['rel'] ?? '', ['payer-action', 'approve'], true));
        if (!$r->successful() || !$r->json('id') || !$approve) throw ValidationException::withMessages(['paypal' => 'PayPal could not start the payment. Try card instead.']);
        return ['session_id' => (string) $r->json('id'), 'redirect_url' => (string) $approve['href']];
    }

    public function verify(object $link): array
    {
        $s = $this->shopSettings($link);
        $http = $this->http($s);
        $order = $http->get('/v2/checkout/orders/'.rawurlencode($link->gateway_session_id));
        if (!$order->successful() || $order->json('purchase_units.0.custom_id') !== (string) $link->id) return ['paid' => false, 'amount_pence' => 0, 'currency' => 'GBP'];
        if ($order->json('status') === 'APPROVED') {
            $order = $http->withHeaders(['PayPal-Request-Id' => 'ra-capture-'.$link->gateway_session_id])->post('/v2/checkout/orders/'.rawurlencode($link->gateway_session_id).'/capture', new \stdClass);
            if (!$order->successful()) return ['paid' => false, 'amount_pence' => 0, 'currency' => 'GBP'];
        }
        $capture = $order->json('purchase_units.0.payments.captures.0');
        $paid = $order->json('status') === 'COMPLETED' && ($capture['status'] ?? null) === 'COMPLETED';
        return ['paid' => $paid, 'amount_pence' => $paid ? (int) round(((float) $capture['amount']['value']) * 100) : 0,
            'currency' => strtoupper((string) ($capture['amount']['currency_code'] ?? 'GBP'))];
    }

    public function name(): string { return 'paypal'; }
}
