<?php

namespace App\Services\Marketplaces;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Shopify Admin GraphQL API with a shop's own custom-app access token (Settings → Apps → Develop apps).
 * Scopes needed: read_products, write_inventory, write_products (prices), read_orders, write_fulfillments, read_locations.
 * Listing ids are "product:variant:inventoryItem" numeric ids so stock and price can be updated without extra lookups.
 * Customers are never notified by the POS (notifyCustomer: false).
 */
final class ShopifyConnector implements MarketplaceConnector
{
    private ?string $location = null;

    public function __construct(private string $store, private string $token) {}

    public static function normaliseStore(string $store): ?string
    {
        $s = strtolower(trim(preg_replace('#^https?://#i', '', trim($store)), '/'));
        if (!str_contains($s, '.')) $s .= '.myshopify.com';
        return preg_match('/^[a-z0-9][a-z0-9-]{1,60}\.myshopify\.com$/', $s) ? $s : null;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://'.$this->store.'/admin/api/'.config('ra_marketplaces.shopify.api_version', '2025-01'))
            ->timeout(30)->acceptJson()->withHeaders(['X-Shopify-Access-Token' => $this->token, 'User-Agent' => 'RepairAccessPOS']);
    }

    private function gql(string $query, array $variables = [], string $what = 'answer'): array
    {
        $r = $this->http()->post('/graphql.json', ['query' => $query, 'variables' => $variables ?: new \stdClass]);
        if (in_array($r->status(), [401, 403], true)) throw ValidationException::withMessages(['marketplace' => 'Shopify did not accept the access token.']);
        if (!$r->successful()) throw ValidationException::withMessages(['marketplace' => 'Shopify could not '.$what.' (HTTP '.$r->status().').']);
        if ($r->json('errors')) throw ValidationException::withMessages(['marketplace' => 'Shopify could not '.$what.': '.mb_substr((string) ($r->json('errors.0.message') ?? 'error'), 0, 200)]);
        foreach ((array) $r->json('data') as $field) {
            if (is_array($field) && !empty($field['userErrors'])) throw ValidationException::withMessages(['marketplace' => 'Shopify could not '.$what.': '.mb_substr((string) $field['userErrors'][0]['message'], 0, 200)]);
        }
        return (array) $r->json('data');
    }

    private static function num(?string $gid): string
    {
        return (string) preg_replace('/\D/', '', (string) strrchr((string) $gid, '/'));
    }

    private static function pence(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function location(): string
    {
        return $this->location ??= (string) ($this->gql('{ locations(first: 1) { nodes { id } } }', [], 'find your shop location')['locations']['nodes'][0]['id']
            ?? throw ValidationException::withMessages(['marketplace' => 'Shopify has no location to hold stock.']));
    }

    public function verify(): string
    {
        $d = $this->gql('{ shop { name } productVariantsCount { count } }', [], 'confirm the connection');
        return 'Connected · '.($d['shop']['name'] ?? $this->store).' · '.(int) ($d['productVariantsCount']['count'] ?? 0).' variant(s)';
    }

    public function listings(): array
    {
        $out = [];
        $after = null;
        for ($page = 0; $page < 50; $page++) {
            $d = $this->gql('query($after: String) { productVariants(first: 100, after: $after) { nodes { id sku displayName price inventoryQuantity product { id } inventoryItem { id } } pageInfo { hasNextPage endCursor } } }',
                ['after' => $after], 'load products');
            foreach ($d['productVariants']['nodes'] ?? [] as $v) {
                $out[] = ['id' => self::num($v['product']['id'] ?? '').':'.self::num($v['id']).':'.self::num($v['inventoryItem']['id'] ?? ''),
                    'sku' => (string) ($v['sku'] ?? ''), 'title' => (string) ($v['displayName'] ?? ''),
                    'quantity' => isset($v['inventoryQuantity']) ? (int) $v['inventoryQuantity'] : null, 'price_pence' => isset($v['price']) ? self::pence($v['price']) : null];
            }
            if (!($d['productVariants']['pageInfo']['hasNextPage'] ?? false)) break;
            $after = $d['productVariants']['pageInfo']['endCursor'];
        }
        return $out;
    }

    public function updateListing(string $listingId, ?int $quantity, ?int $pricePence): void
    {
        [$product, $variant, $item] = array_pad(explode(':', $listingId), 3, '');
        if ($quantity !== null && $item !== '') {
            $this->gql('mutation($input: InventorySetQuantitiesInput!) { inventorySetQuantities(input: $input) { userErrors { message } } }',
                ['input' => ['name' => 'available', 'reason' => 'correction', 'ignoreCompareQuantity' => true,
                    'quantities' => [['inventoryItemId' => 'gid://shopify/InventoryItem/'.$item, 'locationId' => $this->location(), 'quantity' => $quantity]]]], 'update stock');
        }
        if ($pricePence !== null && $product !== '' && $variant !== '') {
            $this->gql('mutation($p: ID!, $v: [ProductVariantsBulkInput!]!) { productVariantsBulkUpdate(productId: $p, variants: $v) { userErrors { message } } }',
                ['p' => 'gid://shopify/Product/'.$product, 'v' => [['id' => 'gid://shopify/ProductVariant/'.$variant, 'price' => number_format($pricePence / 100, 2, '.', '')]]], 'update the price');
        }
    }

    public function createListings(array $rows): string
    {
        throw ValidationException::withMessages(['marketplace' => 'Add the product in Shopify with the same SKU; it links to the POS on the next sync.']);
    }

    public function orders(): array
    {
        $d = $this->gql('{ orders(first: 50, sortKey: CREATED_AT, reverse: true, query: "fulfillment_status:unfulfilled AND financial_status:paid") { nodes {
            id name createdAt displayFulfillmentStatus customer { displayName } email totalPriceSet { shopMoney { amount currencyCode } }
            lineItems(first: 50) { nodes { id sku quantity title originalTotalSet { shopMoney { amount } } } }
            fulfillmentOrders(first: 5) { nodes { id status } } } } }', [], 'load orders');
        return array_map(fn ($o) => [
            'id' => self::num($o['id']),
            'state' => strtolower((string) ($o['displayFulfillmentStatus'] ?? 'unfulfilled')),
            'customer_name' => (string) ($o['customer']['displayName'] ?? ''),
            'customer_email' => $o['email'] ?? null,
            'total_pence' => self::pence($o['totalPriceSet']['shopMoney']['amount'] ?? 0),
            'currency' => strtoupper((string) ($o['totalPriceSet']['shopMoney']['currencyCode'] ?? 'GBP')),
            'ordered_at' => $o['createdAt'] ?? null,
            'lines' => array_map(fn ($l) => ['line_id' => self::num($l['id']), 'sku' => (string) ($l['sku'] ?? ''), 'quantity' => (int) ($l['quantity'] ?? 1),
                'price_pence' => self::pence($l['originalTotalSet']['shopMoney']['amount'] ?? 0), 'title' => (string) ($l['title'] ?? ''), 'state' => ''], $o['lineItems']['nodes'] ?? []),
            'fulfillment_orders' => array_values(array_map(fn ($f) => $f['id'], array_filter($o['fulfillmentOrders']['nodes'] ?? [], fn ($f) => in_array($f['status'] ?? '', ['OPEN', 'IN_PROGRESS'], true)))),
            'name' => (string) ($o['name'] ?? ''),
        ], $d['orders']['nodes'] ?? []);
    }

    /** Shopify has no accept step: paid orders are already confirmed. */
    public function acceptOrder(array $order): void {}

    public function shipOrder(array $order, string $trackingNumber, string $carrier): void
    {
        $fos = $order['fulfillment_orders'] ?? [];
        if (!$fos) throw ValidationException::withMessages(['marketplace' => 'Shopify has nothing left to fulfil on this order.']);
        $this->gql('mutation($f: FulfillmentInput!) { fulfillmentCreate(fulfillment: $f) { userErrors { message } } }', ['f' => [
            'lineItemsByFulfillmentOrder' => array_map(fn ($id) => ['fulfillmentOrderId' => $id], $fos),
            'trackingInfo' => ['number' => $trackingNumber, 'company' => $carrier], 'notifyCustomer' => false]], 'mark the order fulfilled');
    }

    public function messages(): array
    {
        return [];
    }

    public function reply(string $threadId, string $body): void
    {
        throw ValidationException::withMessages(['marketplace' => 'Shopify has no customer messages to reply to here.']);
    }
}
