<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\Marketplaces\Marketplaces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = RaShop::create(['name' => 'BM Shop', 'slug' => 'bm', 'contact_email' => 'bm@example.test', 'status' => 'approved']);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $owner = User::create(['name' => 'O', 'email' => 'o@bm.test', 'password' => 'example-secure-password-1234', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop->id, 'sku' => 'IP13-128-GOOD', 'name' => 'iPhone 13 128GB Good', 'price_pence' => 39900,
            'website_price_pence' => 38900, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->s = compact('shop', 'branch', 'owner', 'product');
    }

    private function fakeBackMarket(array $override = []): void
    {
        Http::fake($override + [
            'www.backmarket.co.uk/ws/listings?page=1&page-size=1' => Http::response(['count' => 1, 'results' => []]),
            'www.backmarket.co.uk/ws/listings?page=*' => Http::response(['count' => 1, 'next' => null, 'results' => [
                ['listing_id' => 555, 'sku' => 'IP13-128-GOOD', 'title' => 'iPhone 13 128GB', 'quantity' => 0, 'price' => '399.00']]]),
            'www.backmarket.co.uk/ws/listings/555' => Http::response(['ok' => true]),
            'www.backmarket.co.uk/ws/orders?state=1*' => Http::response(['next' => null, 'results' => [[
                'order_id' => 9001, 'state' => 1, 'price' => '389.00', 'currency' => 'GBP', 'date_creation' => '2026-12-02T10:00:00Z',
                'shipping_address' => ['first_name' => 'Sam', 'last_name' => 'Buyer', 'email' => 'sam@example.test'],
                'orderlines' => [['id' => 1, 'listing' => 'IP13-128-GOOD', 'quantity' => 1, 'price' => '389.00', 'product' => 'iPhone 13', 'state' => 1]]]]]),
            'www.backmarket.co.uk/ws/orders?state=3*' => Http::response(['next' => null, 'results' => []]),
            'www.backmarket.co.uk/ws/orders/9001' => Http::response(['ok' => true]),
            'www.backmarket.co.uk/ws/sav?*' => Http::response(['next' => null, 'results' => [['id' => 77, 'order_id' => 9001]]]),
            'www.backmarket.co.uk/ws/sav/77' => Http::response(['order_id' => 9001, 'messages' => [['id' => 1, 'author' => 'Sam', 'message' => 'When will it ship?', 'date_creation' => '2026-12-02T11:00:00Z']]]),
            'www.backmarket.co.uk/ws/sav/77/msg' => Http::response(['ok' => true], 201),
        ]);
    }

    private function connect(): void
    {
        $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.connect', 'backmarket'), ['token' => 'bm-token-123', 'region' => 'uk',
            'sync_orders' => 1, 'sync_stock' => 1, 'sync_prices' => 1, 'sync_messages' => 1, 'price_source' => 'web'])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_connect_sync_accept_ship_and_reply(): void
    {
        $this->fakeBackMarket();
        $this->connect();
        $row = DB::table('ra_marketplace_connections')->first();
        $this->assertStringNotContainsString('bm-token-123', $row->encrypted_credentials);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Basic bm-token-123') && $r->hasHeader('Accept-Language', 'en-gb'));

        $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.sync', 'backmarket'))->assertRedirect();
        $listing = DB::table('ra_marketplace_listings')->first();
        $this->assertSame($this->s['product'], (int) $listing->ra_product_id);
        $this->assertSame(3, (int) $listing->pushed_quantity);
        $this->assertSame(38900, (int) $listing->pushed_price_pence);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/ws/listings/555') && $r['quantity'] === 3 && $r['price'] === '389.00');
        $order = DB::table('ra_marketplace_orders')->first();
        $this->assertSame('9001', $order->external_order_id);
        $this->assertSame(38900, (int) $order->total_pence);
        $this->assertSame(1, DB::table('ra_marketplace_messages')->where('direction', 'in')->count());

        $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.accept', ['backmarket', $order->id]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, (int) DB::table('ra_stocks')->value('quantity'));
        $this->assertSame('accepted', DB::table('ra_marketplace_orders')->value('status'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/ws/orders/9001') && $r['new_state'] === 2 && $r['sku'] === 'IP13-128-GOOD');

        $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.ship', ['backmarket', $order->id]), ['carrier' => 'Royal Mail', 'tracking_number' => 'RM123'])->assertRedirect();
        $this->assertSame('shipped', DB::table('ra_marketplace_orders')->value('status'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/ws/orders/9001') && $r['new_state'] === 3 && $r['tracking_number'] === 'RM123');

        $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.reply', 'backmarket'), ['thread_id' => '77', 'body' => 'Shipping today'])->assertRedirect();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/ws/sav/77/msg') && $r['message'] === 'Shipping today');
        $this->actingAs($this->s['owner'])->get(route('ra.marketplaces.show', 'backmarket'))->assertOk()->assertSee('When will it ship?')->assertSee('9001');
    }

    public function test_accept_fails_without_stock_and_rolls_back(): void
    {
        $this->fakeBackMarket();
        $this->connect();
        app(Marketplaces::class)->sync(DB::table('ra_marketplace_connections')->first());
        DB::table('ra_stocks')->update(['quantity' => 0]);
        $order = DB::table('ra_marketplace_orders')->first();
        $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.accept', ['backmarket', $order->id]))->assertSessionHasErrors('order');
        $this->assertSame('new', DB::table('ra_marketplace_orders')->value('status'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/ws/orders/9001') && $r->method() === 'POST');
    }

    public function test_a_marketplace_refusal_returns_the_stock(): void
    {
        $this->fakeBackMarket(['www.backmarket.co.uk/ws/orders/9001' => Http::response(['error' => 'no'], 400)]);
        $this->connect();
        app(Marketplaces::class)->sync(DB::table('ra_marketplace_connections')->first());
        $order = DB::table('ra_marketplace_orders')->first();
        $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.accept', ['backmarket', $order->id]))->assertSessionHasErrors('marketplace');
        $this->assertSame(3, (int) DB::table('ra_stocks')->value('quantity'));
    }

    public function test_bad_token_is_refused_and_unavailable_platforms_are_blocked(): void
    {
        Http::fake(['*' => Http::response([], 401)]);
        $r = $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.connect', 'backmarket'), ['token' => 'wrong']);
        $r->assertSessionHasErrors('marketplace');
        $this->assertSame(0, DB::table('ra_marketplace_connections')->count());
        $this->actingAs($this->s['owner'])->post(route('ra.marketplaces.connect', 'amazon'), ['token' => 'x'])->assertSessionHasErrors('platform');
    }

    public function test_other_shops_cannot_touch_orders_and_stock_is_not_pushed_twice(): void
    {
        $this->fakeBackMarket();
        $this->connect();
        $c = DB::table('ra_marketplace_connections')->first();
        app(Marketplaces::class)->sync($c);
        $this->assertSame(0, app(Marketplaces::class)->pushStock(DB::table('ra_marketplace_connections')->first()));
        $other = RaShop::create(['name' => 'Other', 'slug' => 'oth', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $owner = User::create(['name' => 'X', 'email' => 'x@oth.test', 'password' => 'example-secure-password-1234', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $order = DB::table('ra_marketplace_orders')->first();
        $this->actingAs($owner)->post(route('ra.marketplaces.accept', ['backmarket', $order->id]))->assertNotFound();
    }

    public function test_sync_command_runs(): void
    {
        $this->artisan('ra:marketplaces-sync')->assertSuccessful();
    }
}
