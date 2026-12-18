<?php

namespace App\Services\Marketplaces;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Amazon Selling Partner API (EU endpoint, amazon.co.uk) with the seller's refresh token from Seller Central's
 * authorisation page, using Repair Access's own SP-API app (AMAZON_SPAPI_APP_ID, AMAZON_LWA_CLIENT_ID/SECRET).
 * First stage only: stock (and optionally price) on the seller's own listings, and merchant-fulfilled orders
 * WITHOUT buyer names or addresses (no restricted-data token is ever requested). Messages are not read.
 */
final class AmazonConnector implements MarketplaceConnector
{
    private ?string $access = null;

    public function __construct(private string $refreshToken, private string $sellerId) {}

    public static function keysReady(): bool
    {
        return filled(config('ra_marketplaces.amazon.app_id')) && filled(config('ra_marketplaces.amazon.lwa_client_id')) && filled(config('ra_marketplaces.amazon.lwa_client_secret'));
    }

    public static function consentUrl(string $state): string
    {
        $q = ['application_id' => config('ra_marketplaces.amazon.app_id'), 'state' => $state];
        if (config('ra_marketplaces.amazon.draft_app', true)) $q['version'] = 'beta';
        return rtrim((string) config('ra_marketplaces.amazon.seller_central'), '/').'/apps/authorize/consent?'.http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    }

    private static function lwa(array $form): array
    {
        $r = Http::asForm()->timeout(30)->post('https://api.amazon.com/auth/o2/token', $form + [
            'client_id' => config('ra_marketplaces.amazon.lwa_client_id'), 'client_secret' => config('ra_marketplaces.amazon.lwa_client_secret')]);
        if (!$r->successful() || !$r->json('access_token')) throw ValidationException::withMessages(['marketplace' => 'Amazon did not accept the sign-in. Try connecting again.']);
        return (array) $r->json();
    }

    public static function exchange(string $code, string $sellerId): array
    {
        if (!preg_match('/^[A-Z0-9]{8,20}$/', $sellerId)) throw ValidationException::withMessages(['marketplace' => 'Amazon did not say which seller account was connected.']);
        $t = self::lwa(['grant_type' => 'authorization_code', 'code' => $code]);
        if (empty($t['refresh_token'])) throw ValidationException::withMessages(['marketplace' => 'Amazon did not return a long-lived sign-in.']);
        return ['refresh_token' => $t['refresh_token'], 'seller_id' => $sellerId];
    }

    private function http(): PendingRequest
    {
        $this->access ??= self::lwa(['grant_type' => 'refresh_token', 'refresh_token' => $this->refreshToken])['access_token'];
        return Http::baseUrl((string) config('ra_marketplaces.amazon.endpoint'))->timeout(30)->acceptJson()
            ->withHeaders(['x-amz-access-token' => $this->access, 'User-Agent' => 'RepairAccessPOS/1.0 (Language=PHP)']);
    }

    private function check($r, string $what)
    {
        if (in_array($r->status(), [401, 403], true)) throw ValidationException::withMessages(['marketplace' => 'Amazon refused the request. Connect Amazon again.']);
        if ($r->status() === 429) throw ValidationException::withMessages(['marketplace' => 'Amazon asked us to slow down. The next sync tries again.']);
        if (!$r->successful()) throw ValidationException::withMessages(['marketplace' => 'Amazon could not '.$what.' (HTTP '.$r->status().').']);
        return $r;
    }

    private static function pence(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function market(): string
    {
        return (string) config('ra_marketplaces.amazon.marketplace_id');
    }

    public function verify(): string
    {
        $r = $this->check($this->http()->get('/sellers/v1/marketplaceParticipations'), 'confirm the connection');
        $uk = collect((array) $r->json('payload'))->first(fn ($p) => ($p['marketplace']['id'] ?? null) === $this->market());
        if (!$uk) throw ValidationException::withMessages(['marketplace' => 'This Amazon account doesn\'t sell on the UK marketplace.']);
        return 'Connected · '.($uk['storeName'] ?? 'Amazon seller');
    }

    public function listings(): array
    {
        $out = [];
        $token = null;
        for ($page = 0; $page < 50; $page++) {
            $q = ['marketplaceIds' => $this->market(), 'includedData' => 'summaries,fulfillmentAvailability,offers', 'pageSize' => 20] + ($token ? ['pageToken' => $token] : []);
            $r = $this->check($this->http()->get('/listings/2021-08-01/items/'.rawurlencode($this->sellerId), $q), 'load listings');
            foreach ((array) $r->json('items') as $i) {
                $sku = (string) ($i['sku'] ?? '');
                if ($sku === '') continue;
                $fa = collect($i['fulfillmentAvailability'] ?? [])->firstWhere('fulfillmentChannelCode', 'DEFAULT');
                $out[] = ['id' => mb_substr($sku, 0, 64), 'sku' => $sku, 'title' => (string) ($i['summaries'][0]['itemName'] ?? ''),
                    'quantity' => isset($fa['quantity']) ? (int) $fa['quantity'] : null,
                    'price_pence' => isset($i['offers'][0]['price']['amount']) ? self::pence($i['offers'][0]['price']['amount']) : null];
            }
            $token = $r->json('pagination.nextToken');
            if (!$token) break;
        }
        return $out;
    }

    public function updateListing(string $listingId, ?int $quantity, ?int $pricePence): void
    {
        $patches = [];
        if ($quantity !== null) $patches[] = ['op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => [['fulfillment_channel_code' => 'DEFAULT', 'quantity' => $quantity]]];
        if ($pricePence !== null) $patches[] = ['op' => 'replace', 'path' => '/attributes/purchasable_offer', 'value' => [['marketplace_id' => $this->market(), 'currency' => 'GBP',
            'our_price' => [['schedule' => [['value_with_tax' => round($pricePence / 100, 2)]]]]]]];
        if (!$patches) return;
        $r = $this->check($this->http()->patch('/listings/2021-08-01/items/'.rawurlencode($this->sellerId).'/'.rawurlencode($listingId).'?marketplaceIds='.$this->market(),
            ['productType' => 'PRODUCT', 'patches' => $patches]), 'update the listing');
        if ($r->json('status') === 'INVALID') throw ValidationException::withMessages(['marketplace' => 'Amazon rejected the change for '.$listingId.'.']);
    }

    public function createListings(array $rows): string
    {
        throw ValidationException::withMessages(['marketplace' => 'Create the listing in Seller Central with the same SKU; it links to the POS on the next sync.']);
    }

    /** Merchant-fulfilled orders waiting to ship. No buyer details are requested or stored. */
    public function orders(): array
    {
        $r = $this->check($this->http()->get('/orders/v0/orders', ['MarketplaceIds' => $this->market(), 'OrderStatuses' => 'Unshipped,PartiallyShipped',
            'FulfillmentChannels' => 'MFN', 'CreatedAfter' => now()->subDays(30)->utc()->format('Y-m-d\TH:i:s\Z')]), 'load orders');
        $out = [];
        foreach ((array) $r->json('payload.Orders') as $o) {
            $id = (string) ($o['AmazonOrderId'] ?? '');
            if ($id === '') continue;
            $items = $this->check($this->http()->get('/orders/v0/orders/'.rawurlencode($id).'/orderItems'), 'load order items')->json('payload.OrderItems') ?? [];
            $out[] = ['id' => $id, 'state' => strtolower((string) ($o['OrderStatus'] ?? 'unshipped')), 'customer_name' => '', 'customer_email' => null,
                'total_pence' => self::pence($o['OrderTotal']['Amount'] ?? 0), 'currency' => strtoupper((string) ($o['OrderTotal']['CurrencyCode'] ?? 'GBP')),
                'ordered_at' => $o['PurchaseDate'] ?? null,
                'lines' => array_map(fn ($l) => ['line_id' => (string) ($l['OrderItemId'] ?? ''), 'sku' => (string) ($l['SellerSKU'] ?? ''),
                    'quantity' => (int) ($l['QuantityOrdered'] ?? 1), 'price_pence' => self::pence($l['ItemPrice']['Amount'] ?? 0), 'title' => (string) ($l['Title'] ?? ''), 'state' => ''], $items)];
        }
        return $out;
    }

    public function acceptOrder(array $order): void {}

    public function shipOrder(array $order, string $trackingNumber, string $carrier): void
    {
        $this->check($this->http()->post('/orders/v0/orders/'.rawurlencode($order['id']).'/shipmentConfirmation', ['marketplaceId' => $this->market(),
            'packageDetail' => ['packageReferenceId' => '1', 'carrierCode' => 'Other', 'carrierName' => $carrier, 'trackingNumber' => $trackingNumber,
                'shipDate' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
                'orderItems' => array_map(fn ($l) => ['orderItemId' => $l['line_id'], 'quantity' => (int) $l['quantity']], $order['lines'])]]), 'confirm the shipment');
    }

    public function messages(): array
    {
        return [];
    }

    public function reply(string $threadId, string $body): void
    {
        throw ValidationException::withMessages(['marketplace' => 'Reply to Amazon buyers in Seller Central.']);
    }
}
