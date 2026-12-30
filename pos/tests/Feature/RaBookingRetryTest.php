<?php

namespace Tests\Feature;

use App\Support\{RaFrontendSites, StorefrontTenant};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail};
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// A booking whose answer was lost, tried again (owner, 31 Dec 2026). Synthetic shops only. The page itself: tests/browser/booking-retry.cjs.
final class RaBookingRetryTest extends TestCase
{
    use RefreshDatabase;

    private const TEST = 'testweb.sample-shop.example';
    private const MAIN = 'sample-shop.example';
    private const OTHER = 'testweb.other-shop.example';
    private const SECRET = 'synthetic-retry';
    private const SCRIPT = 'Added by RaBookingRetry';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach ([[190, 290], [191, 291]] as [$shop, $branch]) {
            DB::table('ra_shops')->insert(['id' => $shop, 'name' => 'Fixture '.$shop, 'slug' => 'fixture-'.$shop, 'contact_email' => 's'.$shop.'@example.test', 'status' => 'approved'] + $now);
            DB::table('ra_branches')->insert(['id' => $branch, 'ra_shop_id' => $shop, 'name' => 'Main '.$shop, 'is_active' => true] + $now);
        }
        DB::table('ra_branches')->insert(['id' => 292, 'ra_shop_id' => 190, 'name' => 'Second', 'is_active' => true] + $now);
        foreach ([self::TEST => [190, 290], self::MAIN => [190, 290], self::OTHER => [191, 291]] as $host => [$shop, $branch]) $this->site($host, $shop, $branch);
        config(['ra_booking_retry.shops' => '190']);
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function site(string $host, int $shop, int $branch): void
    {
        DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => str_replace('.', '-', $host), 'ra_shop_id' => $shop, 'default_branch_id' => $branch, 'secret' => Crypt::encryptString(self::SECRET),
            'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false, 'created_at' => now(), 'updated_at' => now()]);
        RaFrontendSites::forgetInstalled();
    }

    private function visit(string $host, string $uri = '/', array $body = []): TestResponse
    {
        StorefrontTenant::reset(); $this->flushHeaders();
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, $body ? 'POST' : 'GET', $uri, '203.0.113.9'), self::SECRET);
        $this->withHeaders(['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9', 'Origin' => 'https://'.$host]);
        $url = 'https://pos-origin.phonelabsburnley.co.uk'.$uri;
        return $body ? $this->postJson($url, $body) : $this->get($url);
    }

    /** One real thing in a section, the way the shop's own POS stores it. */
    private function own(string $channel, int $quantity = 3): int
    {
        $now = ['ra_shop_id' => 190, 'created_at' => now(), 'updated_at' => now()];
        $type = DB::table('ra_device_types')->insertGetId(['name' => 'Phone '.$channel] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['device_type_id' => $type, 'name' => 'Example'] + $now);
        $model = DB::table('ra_catalog_devices')->insertGetId(['device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Example', 'model' => 'Real '.$channel, 'active' => 1] + $now);
        $id = DB::table('ra_products')->insertGetId(['sku' => $channel, 'name' => 'Real '.$channel, 'price_pence' => 5000, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true] + $now);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['name' => 'Real '.$channel, 'channel' => $channel, 'active' => true] + $now);
        DB::table('ra_catalog_product_details')->insert(['product_id' => $id, 'category_id' => $cat, 'channel' => $channel, 'device_id' => $channel === 'buy' ? $model : null] + $now);
        DB::table('ra_stocks')->insert(['ra_branch_id' => 290, 'ra_product_id' => $id, 'quantity' => $quantity] + $now);
        return $id;
    }

    private function order(int $product, string $key, array $over = []): TestResponse
    {
        return $this->visit(self::TEST, '/shop-request.php', $over + ['key' => $key, 'type' => 'buy', 'method' => 'store', 'branch' => 290, 'name' => 'Sam Example', 'email' => 'sam@example.test', 'phone' => '07000000000',
            'terms' => true, 'items' => [['id' => 'stock-'.$product, 'qty' => 1, 'price' => 5000]], 'total' => 5000]);
    }

    private function state(string $key, string $host = self::TEST): TestResponse
    {
        return $this->visit($host, '/shop-request.php', ['action' => 'request_state', 'key' => $key]);
    }

    public function test_only_on_the_named_shops_own_test_website_and_off_by_default(): void
    {
        $this->assertSame('0', (require base_path('config/ra_booking_retry.php'))['shops']);
        $this->assertStringContainsString(self::SCRIPT, $this->visit(self::TEST)->assertOk()->getContent());
        $this->assertStringNotContainsString(self::SCRIPT, $this->visit(self::MAIN)->assertOk()->getContent());
        $this->assertStringNotContainsString(self::SCRIPT, $this->visit(self::OTHER)->assertOk()->getContent());
        config(['ra_booking_retry.shops' => '0']);
        $this->assertStringNotContainsString(self::SCRIPT, $this->visit(self::TEST)->assertOk()->getContent());
        $this->assertNull($this->state((string) Str::uuid())->json('found'));
    }

    public function test_the_same_booking_tried_again_is_one_booking_and_a_changed_one_can_ask_about_the_first(): void
    {
        $product = $this->own('buy'); $key = (string) Str::uuid();
        $this->state($key)->assertOk()->assertExactJson(['found' => false]);
        $first = $this->order($product, $key)->assertOk()->json('ref');
        $this->assertSame($first, $this->order($product, $key)->assertOk()->json('ref')); // the answer was lost: same key, same reference
        $this->assertSame(1, DB::table('ra_storefront_requests')->count());
        $this->state($key)->assertOk()->assertExactJson(['found' => true, 'ref' => $first]);

        // Another shop, a made-up key, a payment still open and a cancelled booking are not "went through".
        config(['ra_booking_retry.shops' => 'all']);
        $this->state($key, self::OTHER)->assertExactJson(['found' => false]);
        $this->state('not-a-key')->assertExactJson(['found' => false]);
        DB::table('ra_storefront_requests')->update(['status' => 'awaiting_payment']);
        $this->state($key)->assertExactJson(['found' => false, 'waiting' => true]);
        DB::table('ra_storefront_requests')->update(['status' => 'cancelled']);
        $this->state($key)->assertExactJson(['found' => false]);
    }
}
