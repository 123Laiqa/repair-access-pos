<?php

namespace App\Services\Marketplaces;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * eBay Sell APIs (Inventory + Fulfillment) with the seller's OAuth refresh token, obtained through eBay's consent
 * page using Repair Access's own eBay developer keys (EBAY_CLIENT_ID / EBAY_CLIENT_SECRET / EBAY_RUNAME).
 * Listings are inventory items keyed by SKU. Orders carry the buyer's eBay username only. eBay messages are not read.
 */
final class EbayConnector implements MarketplaceConnector
{
    public const SCOPES = ['https://api.ebay.com/oauth/api_scope/sell.inventory', 'https://api.ebay.com/oauth/api_scope/sell.fulfillment'];

    private ?string $access = null;

    public function __construct(private string $refreshToken) {}

    public static function apiBase(): string
    {
        return config('ra_marketplaces.ebay.sandbox', true) ? 'https://api.sandbox.ebay.com' : 'https://api.ebay.com';
    }

    public static function authBase(): string
    {
        return config('ra_marketplaces.ebay.sandbox', true) ? 'https://auth.sandbox.ebay.com' : 'https://auth.ebay.com';
    }

    public static function keysReady(): bool
    {
        return filled(config('ra_marketplaces.ebay.client_id')) && filled(config('ra_marketplaces.ebay.client_secret')) && filled(config('ra_marketplaces.ebay.runame'));
    }

    public static function consentUrl(string $state): string
    {
        return self::authBase().'/oauth2/authorize?'.http_build_query(['client_id' => config('ra_marketplaces.ebay.client_id'), 'response_type' => 'code',
            'redirect_uri' => config('ra_marketplaces.ebay.runame'), 'scope' => implode(' ', self::SCOPES), 'state' => $state], '', '&', PHP_QUERY_RFC3986);
    }

    private static function tokenCall(array $form): array
    {
        $r = Http::asForm()->timeout(30)->withBasicAuth((string) config('ra_marketplaces.ebay.client_id'), (string) config('ra_marketplaces.ebay.client_secret'))
            ->post(self::apiBase().'/identity/v1/oauth2/token', $form);
        if (!$r->successful() || !$r->json('access_token')) throw ValidationException::withMessages(['marketplace' => 'eBay did not accept the sign-in. Try connecting again.']);
        return (array) $r->json();
    }

    /** Exchange the consent code for tokens. Returns the credentials to store (refresh token only). */
    public static function exchange(string $code): array
    {
        $t = self::tokenCall(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => config('ra_marketplaces.ebay.runame')]);
        if (empty($t['refresh_token'])) throw ValidationException::withMessages(['marketplace' => 'eBay did not return a long-lived sign-in.']);
        return ['refresh_token' => $t['refresh_token']];
    }

    private function http(): PendingRequest
    {
        $this->access ??= self::tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $this->refreshToken, 'scope' => implode(' ', self::SCOPES)])['access_token'];
        return Http::baseUrl(self::apiBase())->timeout(30)->acceptJson()->withToken($this->access)
            ->withHeaders(['Content-Language' => 'en-GB', 'X-EBAY-C-MARKETPLACE-ID' => 'EBAY_GB']);
    }

    private function check($r, string $what)
    {
        if (in_array($r->status(), [401, 403], true)) throw ValidationException::withMessages(['marketplace' => 'eBay refused the request. Connect eBay again.']);
        if (!$r->successful()) throw ValidationException::withMessages(['marketplace' => 'eBay could not '.$what.' (HTTP '.$r->status().').']);
        return $r;
    }

    private static function pence(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public function verify(): string
    {
        $r = $this->check($this->http()->get('/sell/inventory/v1/inventory_item', ['limit' => 1]), 'confirm the connection');
        return 'Connected · '.(int) ($r->json('total') ?? 0).' inventory item(s)';
    }

    public function listings(): array
    {
        $out = [];
        for ($offset = 0, $page = 0; $page < 50; $page++, $offset += 100) {
            $r = $this->check($this->http()->get('/sell/inventory/v1/inventory_item', ['limit' => 100, 'offset' => $offset]), 'load listings');
            foreach ((array) $r->json('inventoryItems') as $i) {
                $sku = (string) ($i['sku'] ?? '');
                if ($sku === '') continue;
                $out[] = ['id' => $sku, 'sku' => $sku, 'title' => (string) ($i['product']['title'] ?? ''),
                    'quantity' => isset($i['availability']['shipToLocationAvailability']['quantity']) ? (int) $i['availability']['shipToLocationAvailability']['quantity'] : null,
                    'price_pence' => null];
            }
            if ($offset + 100 >= (int) $r->json('total')) break;
        }
        return $out;
    }

    public function updateListing(string $listingId, ?int $quantity, ?int $pricePence): void
    {
        $req = ['sku' => $listingId];
        if ($quantity !== null) $req['shipToLocationAvailability'] = ['quantity' => $quantity];
        if ($pricePence !== null) {
            $offers = $this->check($this->http()->get('/sell/inventory/v1/offer', ['sku' => $listingId]), 'find the offer')->json('offers') ?? [];
            $req['offers'] = array_map(fn ($o) => ['offerId' => $o['offerId'], 'price' => ['value' => number_format($pricePence / 100, 2, '.', ''), 'currency' => 'GBP']], $offers);
        }
        if (count($req) === 1) return;
        $r = $this->check($this->http()->post('/sell/inventory/v1/bulk_update_price_quantity', ['requests' => [$req]]), 'update the listing');
        foreach ((array) $r->json('responses') as $res) {
            if (($res['statusCode'] ?? 200) >= 400) throw ValidationException::withMessages(['marketplace' => 'eBay could not update '.$listingId.'.']);
        }
    }

    public function createListings(array $rows): string
    {
        throw ValidationException::withMessages(['marketplace' => 'List the item on eBay with the same SKU; it links to the POS on the next sync.']);
    }

    public function orders(): array
    {
        $r = $this->check($this->http()->get('/sell/fulfillment/v1/order', ['filter' => 'orderfulfillmentstatus:{NOT_STARTED|IN_PROGRESS}', 'limit' => 50]), 'load orders');
        return array_map(fn ($o) => [
            'id' => (string) $o['orderId'],
            'state' => strtolower((string) ($o['orderFulfillmentStatus'] ?? 'not_started')),
            'customer_name' => (string) ($o['buyer']['username'] ?? ''),
            'customer_email' => null,
            'total_pence' => self::pence($o['pricingSummary']['total']['value'] ?? 0),
            'currency' => strtoupper((string) ($o['pricingSummary']['total']['currency'] ?? 'GBP')),
            'ordered_at' => $o['creationDate'] ?? null,
            'lines' => array_map(fn ($l) => ['line_id' => (string) ($l['lineItemId'] ?? ''), 'sku' => (string) ($l['sku'] ?? ''), 'quantity' => (int) ($l['quantity'] ?? 1),
                'price_pence' => self::pence($l['total']['value'] ?? 0), 'title' => (string) ($l['title'] ?? ''), 'state' => (string) ($l['lineItemFulfillmentStatus'] ?? '')], $o['lineItems'] ?? []),
        ], (array) $r->json('orders'));
    }

    /** eBay orders are confirmed at payment; there is no accept step. */
    public function acceptOrder(array $order): void {}

    public function shipOrder(array $order, string $trackingNumber, string $carrier): void
    {
        $this->check($this->http()->post('/sell/fulfillment/v1/order/'.rawurlencode($order['id']).'/shipping_fulfillment', [
            'lineItems' => array_map(fn ($l) => ['lineItemId' => $l['line_id'], 'quantity' => (int) $l['quantity']], $order['lines']),
            'shippedDate' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'), 'shippingCarrierCode' => preg_replace('/[^A-Za-z0-9_]/', '', $carrier), 'trackingNumber' => $trackingNumber,
        ]), 'mark the order shipped');
    }

    public function messages(): array
    {
        return [];
    }

    public function reply(string $threadId, string $body): void
    {
        throw ValidationException::withMessages(['marketplace' => 'Reply to eBay buyers in eBay for now.']);
    }
}
