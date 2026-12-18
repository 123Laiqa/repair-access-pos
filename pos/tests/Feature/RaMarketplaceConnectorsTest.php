<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Marketplaces\Marketplaces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Tests\TestCase;

/** Shopify, eBay and Amazon connectors: on hold, so each is tested switched off and against fake services only. */
class RaMarketplaceConnectorsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $staff; private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Mkt Shop', 'slug' => 'mkt-shop', 'contact_email' => 'mkt@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Mkt Owner', 'email' => 'mkt-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->staff = User::create(['name' => 'Mkt Staff', 'email' => 'mkt-staff@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'staff', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'IP13-CASE', 'name' => 'iPhone 13 case', 'price_pence' => 1500,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 7, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_shopify_ebay_and_amazon_stay_off_until_each_is_switched_on(): void
    {
        Http::fake();
        foreach (['shopify', 'ebay', 'amazon'] as $p) {
            $this->assertFalse(Marketplaces::isAvailable($p));
            $this->actingAs($this->owner)->get("/pos/marketplaces/$p")->assertOk()->assertSee('coming soon');
            $this->actingAs($this->owner)->post("/pos/marketplaces/$p/connect", ['token' => 'x', 'store' => 'demo'])->assertSessionHasErrors('platform');
        }
        $this->actingAs($this->owner)->get('/pos/marketplaces/ebay/authorize')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/marketplaces/amazon/callback?state=x&spapi_oauth_code=y')->assertNotFound();
        $this->assertTrue(Marketplaces::isAvailable('backmarket')); // unchanged
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('ra_marketplace_connections')->count());
    }

    public function test_shopify_connects_with_store_and_token_syncs_by_sku_and_fulfils_without_emailing_the_customer(): void
    {
        config(['ra_marketplaces.shopify.enabled' => true]);
        $sent = [];
        Http::fake(function (HttpRequest $r) use (&$sent) {
            $q = (string) ($r['query'] ?? '');
            $sent[] = $q;
            if (!str_starts_with($r->url(), 'https://demo-shop.myshopify.com/admin/api/2025-01/graphql.json')) return Http::response([], 404);
            if ($r->header('X-Shopify-Access-Token')[0] !== 'shpat_test') return Http::response([], 401);
            return Http::response(['data' => match (true) {
                str_contains($q, 'shop { name }') => ['shop' => ['name' => 'Demo'], 'productVariantsCount' => ['count' => 1]],
                str_contains($q, 'productVariants(') => ['productVariants' => ['nodes' => [['id' => 'gid://shopify/ProductVariant/22', 'sku' => 'IP13-CASE', 'displayName' => 'Case',
                    'price' => '15.00', 'inventoryQuantity' => 3, 'product' => ['id' => 'gid://shopify/Product/11'], 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/33']]],
                    'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]],
                str_contains($q, 'orders(') => ['orders' => ['nodes' => [['id' => 'gid://shopify/Order/9001', 'name' => '#1001', 'createdAt' => '2026-12-18T10:00:00Z',
                    'displayFulfillmentStatus' => 'UNFULFILLED', 'customer' => ['displayName' => 'Sam Buyer'], 'email' => 'sam@example.test',
                    'totalPriceSet' => ['shopMoney' => ['amount' => '30.00', 'currencyCode' => 'GBP']],
                    'lineItems' => ['nodes' => [['id' => 'gid://shopify/LineItem/1', 'sku' => 'IP13-CASE', 'quantity' => 2, 'title' => 'Case', 'originalTotalSet' => ['shopMoney' => ['amount' => '30.00']]]]],
                    'fulfillmentOrders' => ['nodes' => [['id' => 'gid://shopify/FulfillmentOrder/77', 'status' => 'OPEN']]]]]]],
                str_contains($q, 'locations(') => ['locations' => ['nodes' => [['id' => 'gid://shopify/Location/5']]]],
                default => ['x' => ['userErrors' => []]],
            }]);
        });
        $this->actingAs($this->owner)->post('/pos/marketplaces/shopify/connect', ['store' => 'not a shop!', 'token' => 'shpat_test'])->assertSessionHasErrors('store');
        $this->actingAs($this->staff)->post('/pos/marketplaces/shopify/connect', ['store' => 'demo-shop', 'token' => 'shpat_test'])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/marketplaces/shopify/connect', ['store' => 'https://demo-shop.myshopify.com/', 'token' => 'shpat_test',
            'sync_orders' => 1, 'sync_stock' => 1, 'stock_branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $c = DB::table('ra_marketplace_connections')->where('platform', 'shopify')->first();
        $this->assertStringNotContainsString('shpat_test', $c->encrypted_credentials);
        $this->assertSame(['token' => 'shpat_test', 'store' => 'demo-shop.myshopify.com'], json_decode(Crypt::decryptString($c->encrypted_credentials), true));

        $this->actingAs($this->owner)->post('/pos/marketplaces/shopify/sync')->assertSessionHasNoErrors();
        $listing = DB::table('ra_marketplace_listings')->where('platform', 'shopify')->first();
        $this->assertSame('11:22:33', $listing->external_listing_id);
        $this->assertSame($this->product, (int) $listing->ra_product_id);
        $this->assertSame(7, (int) DB::table('ra_marketplace_listings')->where('id', $listing->id)->value('pushed_quantity'));
        $this->assertTrue(collect($sent)->contains(fn ($q) => str_contains($q, 'inventorySetQuantities')));
        $this->assertFalse(collect($sent)->contains(fn ($q) => str_contains($q, 'productVariantsBulkUpdate')), 'prices stay off unless chosen');

        $order = DB::table('ra_marketplace_orders')->where('platform', 'shopify')->first();
        $this->assertSame('9001', $order->external_order_id);
        $this->actingAs($this->owner)->post("/pos/marketplaces/shopify/orders/{$order->id}/accept")->assertSessionHasNoErrors();
        $this->assertSame(5, (int) DB::table('ra_stocks')->where('ra_product_id', $this->product)->value('quantity'));
        $this->actingAs($this->owner)->post("/pos/marketplaces/shopify/orders/{$order->id}/ship", ['carrier' => 'Royal Mail', 'tracking_number' => 'RM1'])->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) $r['query'], 'fulfillmentCreate') && $r['variables']['f']['notifyCustomer'] === false
            && $r['variables']['f']['lineItemsByFulfillmentOrder'][0]['fulfillmentOrderId'] === 'gid://shopify/FulfillmentOrder/77');
    }

    public function test_ebay_sign_in_checks_the_state_and_syncs_orders_with_only_the_buyer_username(): void
    {
        config(['ra_marketplaces.ebay.enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/marketplaces/ebay/authorize')->assertSessionHasErrors('marketplace'); // no developer keys yet
        config(['ra_marketplaces.ebay.client_id' => 'app-id', 'ra_marketplaces.ebay.client_secret' => 'app-secret', 'ra_marketplaces.ebay.runame' => 'RA-RuName']);
        Http::fake(function (HttpRequest $r) {
            if (str_ends_with($r->url(), '/identity/v1/oauth2/token')) {
                return $r['grant_type'] === 'authorization_code' && $r['code'] === 'good-code'
                    ? Http::response(['access_token' => 'a1', 'refresh_token' => 'r1'])
                    : ($r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'r1' ? Http::response(['access_token' => 'a2']) : Http::response([], 400));
            }
            if ($r->header('Authorization')[0] !== 'Bearer a2') return Http::response([], 401);
            if (str_contains($r->url(), '/sell/inventory/v1/inventory_item')) return Http::response(['total' => 1, 'inventoryItems' => [['sku' => 'IP13-CASE', 'product' => ['title' => 'Case'],
                'availability' => ['shipToLocationAvailability' => ['quantity' => 2]]]]]);
            if (str_contains($r->url(), '/bulk_update_price_quantity')) return Http::response(['responses' => [['statusCode' => 200]]]);
            if (str_contains($r->url(), '/sell/fulfillment/v1/order?')) return Http::response(['orders' => [['orderId' => '12-345', 'creationDate' => '2026-12-18T09:00:00.000Z',
                'orderFulfillmentStatus' => 'NOT_STARTED', 'buyer' => ['username' => 'buyer_1', 'buyerRegistrationAddress' => ['fullName' => 'Private Person']],
                'pricingSummary' => ['total' => ['value' => '15.00', 'currency' => 'GBP']], 'lineItems' => [['lineItemId' => 'L1', 'sku' => 'IP13-CASE', 'quantity' => 1, 'title' => 'Case', 'total' => ['value' => '15.00']]]]]]);
            if (str_contains($r->url(), '/shipping_fulfillment')) return Http::response([], 201);
            return Http::response([], 404);
        });
        $go = $this->actingAs($this->owner)->get('/pos/marketplaces/ebay/authorize');
        $url = $go->headers->get('Location');
        $this->assertStringStartsWith('https://auth.sandbox.ebay.com/oauth2/authorize?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('RA-RuName', $q['redirect_uri']);
        // A wrong state is refused and nothing is saved.
        $this->actingAs($this->owner)->get('/pos/marketplaces/ebay/callback?state=wrong&code=good-code')->assertSessionHasErrors('marketplace');
        $this->assertSame(0, DB::table('ra_marketplace_connections')->count());
        $this->actingAs($this->owner)->get('/pos/marketplaces/ebay/authorize');
        $state = session('ra_mkt_oauth')['state'];
        $this->actingAs($this->owner)->get('/pos/marketplaces/ebay/callback?state='.$state.'&code=good-code')->assertRedirect('/pos/marketplaces/ebay')->assertSessionHasNoErrors();
        $c = DB::table('ra_marketplace_connections')->where('platform', 'ebay')->first();
        $this->assertSame(['refresh_token' => 'r1'], json_decode(Crypt::decryptString($c->encrypted_credentials), true));
        $this->assertFalse((bool) $c->sync_prices);
        $this->assertFalse((bool) $c->sync_messages);
        // Replaying the same callback fails: the state is used once.
        $this->actingAs($this->owner)->get('/pos/marketplaces/ebay/callback?state='.$state.'&code=good-code')->assertSessionHasErrors('marketplace');

        // The sign-in steps above share the per-user rate limit; it isn't what this test checks.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->actingAs($this->owner)->post('/pos/marketplaces/ebay/sync')->assertSessionHasNoErrors();
        $this->assertNull(DB::table('ra_marketplace_connections')->where('platform', 'ebay')->value('last_error'));
        $o = DB::table('ra_marketplace_orders')->where('platform', 'ebay')->first();
        $this->assertSame('buyer_1', $o->customer_name);
        $this->assertNull($o->customer_email);
        $this->assertStringNotContainsString('Private Person', $o->payload);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/bulk_update_price_quantity') && $r['requests'][0]['shipToLocationAvailability']['quantity'] === 7);
        $this->actingAs($this->owner)->post("/pos/marketplaces/ebay/orders/{$o->id}/accept")->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post("/pos/marketplaces/ebay/orders/{$o->id}/ship", ['carrier' => 'Royal Mail', 'tracking_number' => 'RM2'])->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/order/12-345/shipping_fulfillment') && $r['lineItems'][0]['lineItemId'] === 'L1' && $r['trackingNumber'] === 'RM2');
    }

    public function test_amazon_reads_stock_and_orders_without_buyer_details(): void
    {
        config(['ra_marketplaces.amazon.enabled' => true, 'ra_marketplaces.amazon.app_id' => 'amzn1.sp.solution.x', 'ra_marketplaces.amazon.lwa_client_id' => 'lwa-id',
            'ra_marketplaces.amazon.lwa_client_secret' => 'lwa-secret']);
        Http::fake(function (HttpRequest $r) {
            if ($r->url() === 'https://api.amazon.com/auth/o2/token') {
                return $r['grant_type'] === 'authorization_code' ? Http::response(['access_token' => 'x', 'refresh_token' => 'Atzr|r1']) : Http::response(['access_token' => 'Atza|a2']);
            }
            if (($r->header('x-amz-access-token')[0] ?? '') !== 'Atza|a2') return Http::response([], 403);
            if (str_contains($r->url(), 'tokens')) return Http::response([], 500); // a restricted-data token must never be requested
            if (str_contains($r->url(), '/sellers/v1/marketplaceParticipations')) return Http::response(['payload' => [['marketplace' => ['id' => 'A1F83G8C2ARO7P'], 'storeName' => 'Mkt UK']]]);
            if (str_contains($r->url(), '/listings/2021-08-01/items/A2SELLER') && $r->method() === 'GET') return Http::response(['items' => [['sku' => 'IP13-CASE',
                'summaries' => [['itemName' => 'Case']], 'fulfillmentAvailability' => [['fulfillmentChannelCode' => 'DEFAULT', 'quantity' => 1]], 'offers' => [['price' => ['amount' => '15.00']]]]]]);
            if ($r->method() === 'PATCH') return Http::response(['status' => 'ACCEPTED']);
            if (str_contains($r->url(), '/orderItems')) return Http::response(['payload' => ['OrderItems' => [['OrderItemId' => 'OI1', 'SellerSKU' => 'IP13-CASE', 'QuantityOrdered' => 1, 'Title' => 'Case', 'ItemPrice' => ['Amount' => '15.00']]]]]);
            if (str_contains($r->url(), '/orders/v0/orders?')) return Http::response(['payload' => ['Orders' => [['AmazonOrderId' => '203-1', 'OrderStatus' => 'Unshipped', 'PurchaseDate' => '2026-12-18T08:00:00Z',
                'OrderTotal' => ['Amount' => '15.00', 'CurrencyCode' => 'GBP']]]]]);
            if (str_contains($r->url(), '/shipmentConfirmation')) return Http::response([], 204);
            return Http::response([], 404);
        });
        $go = $this->actingAs($this->owner)->get('/pos/marketplaces/amazon/authorize');
        $this->assertStringStartsWith('https://sellercentral.amazon.co.uk/apps/authorize/consent?', $go->headers->get('Location'));
        $state = session('ra_mkt_oauth')['state'];
        $this->actingAs($this->owner)->get('/pos/marketplaces/amazon/callback?state='.$state.'&spapi_oauth_code=c1&selling_partner_id=A2SELLER')->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/pos/marketplaces/amazon/sync')->assertSessionHasNoErrors();
        $o = DB::table('ra_marketplace_orders')->where('platform', 'amazon')->first();
        $this->assertSame('', (string) $o->customer_name);
        $this->assertNull($o->customer_email);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_contains($r->url(), '/items/A2SELLER/IP13-CASE')
            && $r['patches'][0]['value'][0]['quantity'] === 7 && count($r['patches']) === 1);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/tokens/'));
        $this->actingAs($this->owner)->post("/pos/marketplaces/amazon/orders/{$o->id}/accept")->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post("/pos/marketplaces/amazon/orders/{$o->id}/ship", ['carrier' => 'DPD', 'tracking_number' => 'D1'])->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/orders/v0/orders/203-1/shipmentConfirmation') && $r['packageDetail']['orderItems'][0]['orderItemId'] === 'OI1');
        // Another shop's owner can't act on this order.
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-mkt', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O', 'email' => 'o-mkt@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($otherOwner)->post("/pos/marketplaces/amazon/orders/{$o->id}/accept")->assertNotFound();
    }
}
