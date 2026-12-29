<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaServiceQuote;
use App\Services\StorefrontRequests;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RaLocalBookingReceiptLimitTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'testweb.pilot.example';
    private const EMAIL = 'synthetic-shared@example.test';
    private array $fixture = [];
    private int $mailCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp',
            'ra_website.booking_copies_enabled' => false, 'ra_accessories_theme.enabled' => false,
            'ra_website_home.enabled' => true, 'ra_website_home.repair_modes_enabled' => true,
            'ra_postcode.local_enabled' => false, 'ra_postcode.local_shops' => '3']);
        // Intercept every raw/view send; no real transport is connected or called.
        Mail::shouldReceive('send')->andReturnUsing(function () { $this->mailCalls++; });
        foreach ([1, 3] as $id) {
            $shop = RaShop::query()->forceCreate(['id' => $id, 'name' => 'Synthetic '.$id, 'slug' => 'synthetic-'.$id,
                'contact_email' => 'shop-'.$id.'@example.test', 'status' => 'approved']);
            $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'Fixture '.$id, 'is_active' => true]);
            $now = ['created_at' => now(), 'updated_at' => now()];
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $id, 'name' => 'Phones'] + $now);
            $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $id, 'device_type_id' => $type, 'name' => 'Sample'] + $now);
            $device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $id, 'brand' => 'Sample', 'model' => 'Sample Phone', 'active' => 1,
                'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $id, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone',
                'repair_name' => 'Screen', 'model_key' => 'sample-phone', 'repair_key' => 'screen', 'price_pence' => 8000,
                'is_active' => 1, 'publish_website' => true, 'device_id' => $device] + $now);
            $q = app(RaServiceQuote::class);
            $q->saveMethods($id, ['repair' => ['in_store' => ['enabled' => 1, 'charge_enabled' => 0],
                'postal' => ['enabled' => 1, 'charge_enabled' => 1]]]);
            $q->saveCharges($id, ['postal_repair' => ['price' => '10.00', 'active' => 1]]);
            $this->fixture[$id] = ['branch' => $branch->id, 'device' => $device];
        }
        DB::table('ra_frontend_sites')->insert(['host' => self::HOST, 'slug' => 'testweb-pilot', 'ra_shop_id' => 3,
            'default_branch_id' => $this->fixture[3]['branch'], 'secret' => Crypt::encryptString('synthetic-only-secret'),
            'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function bind(int $shop, ?string $host): void
    {
        StorefrontTenant::reset();
        StorefrontTenant::use($shop, $this->fixture[$shop]['branch'], $host);
    }

    private function payload(int $shop, string $email = self::EMAIL): array
    {
        return ['key' => (string) Str::uuid(), 'type' => 'repair', 'name' => 'Synthetic Tester', 'email' => $email,
            'phone' => '07700900012', 'terms' => true, 'method' => 'postal', 'model' => 'repair-'.$this->fixture[$shop]['device'], 'service' => 'Screen',
            'total' => 9000, 'fulfilment' => ['mode' => 'postal', 'serviceKey' => 'standard'],
            'address' => ['house' => '1', 'street' => 'Sample Road', 'town' => 'Sampleton', 'postcode' => 'BB11 1ZZ', 'extra' => null]];
    }

    private function key(string $email): string { return 'storefront-receipts:'.hash('sha256', strtolower(trim($email))); }

    private function rows(int $shop, string $email = self::EMAIL): int
    {
        return DB::table('ra_storefront_requests')->where('ra_shop_id', $shop)->where('customer_email', $email)->count();
    }

    private function reject(callable $action, string $expected): void
    {
        try { $action(); $this->fail('Expected limit rejection.'); }
        catch (ValidationException $e) { $this->assertSame($expected, $e->errors()['request'][0] ?? null); }
    }

    public function test_only_registered_pilot_website_repairs_get_bounded_extra_headroom(): void
    {
        $legacy = 'Too many requests for this email. Please contact the shop.';
        $sameShop = 'Too many requests for this email at this shop. Please try again later.';
        $this->bind(1, 'other-shop.example');
        for ($i = 0; $i < 8; $i++) StorefrontRequests::submit($this->payload(1));
        $this->assertSame(8, $this->rows(1));
        $this->assertSame(8, RateLimiter::attempts($this->key(self::EMAIL)));
        $this->reject(fn () => StorefrontRequests::submit($this->payload(1)), $legacy);

        // Legacy bug reproduced first, with the opt-in off and exact pilot host.
        $this->bind(3, self::HOST);
        $this->reject(fn () => StorefrontRequests::submit($this->payload(3)), $legacy);
        $this->assertSame(0, $this->rows(3));
        config(['ra_postcode.local_enabled' => true]);
        $payload = $this->payload(3);
        $accepted = StorefrontRequests::submit($payload);
        $this->assertSame(1, $this->rows(3));
        $this->assertSame(9, RateLimiter::attempts($this->key(self::EMAIL)));
        $this->assertDatabaseHas('ra_public_repair_requests', ['ra_shop_id' => 3, 'ra_branch_id' => $this->fixture[3]['branch'], 'reference' => $accepted['ref']]);
        $mailAfter = $this->mailCalls;
        $replay = StorefrontRequests::submit($payload);
        $this->assertSame($accepted['ref'], $replay['ref']);
        $this->assertSame(1, $this->rows(3));
        $this->assertSame(9, RateLimiter::attempts($this->key(self::EMAIL)));
        $this->assertSame($mailAfter, $this->mailCalls);
        $this->reject(fn () => StorefrontRequests::submit(array_replace($payload, ['notes' => 'changed'])), 'Start a new request for these changed details.');

        // The main host, other tenant, unregistered host, non-repair type, and disabled/preview-only registry stay capped at eight.
        $this->bind(3, 'main.pilot.example');
        $this->reject(fn () => StorefrontRequests::submit($this->payload(3)), $legacy);
        $this->bind(1, self::HOST);
        $this->reject(fn () => StorefrontRequests::submit($this->payload(1)), $legacy);
        $this->bind(3, self::HOST);
        $buy = ['key' => (string) Str::uuid(), 'type' => 'buy', 'name' => 'Synthetic Tester', 'email' => self::EMAIL, 'phone' => '07700900012',
            'terms' => true, 'method' => 'store', 'items' => [['id' => 'stock-1', 'qty' => 1, 'price' => 100]], 'total' => 100];
        $this->reject(fn () => StorefrontRequests::submit($buy), $legacy);
        DB::table('ra_frontend_sites')->where('host', self::HOST)->update(['preview_only' => true]);
        $this->reject(fn () => StorefrontRequests::submit($this->payload(3)), $legacy);
        DB::table('ra_frontend_sites')->where('host', self::HOST)->update(['preview_only' => false, 'status' => 'disabled']);
        $this->reject(fn () => StorefrontRequests::submit($this->payload(3)), $legacy);
        DB::table('ra_frontend_sites')->where('host', self::HOST)->update(['status' => 'active', 'storefront_enabled' => false]);
        $this->reject(fn () => StorefrontRequests::submit($this->payload(3)), $legacy);
        DB::table('ra_frontend_sites')->where('host', self::HOST)->update(['storefront_enabled' => true]);

        for ($i = 0; $i < 7; $i++) StorefrontRequests::submit($this->payload(3));
        $this->assertSame(8, $this->rows(3));
        $this->assertSame(16, RateLimiter::attempts($this->key(self::EMAIL)));
        $this->reject(fn () => StorefrontRequests::submit($this->payload(3)), $sameShop);
        // Independently test same-shop quota even if a synthetic cache reset lowered aggregate hits.
        RateLimiter::clear($this->key(self::EMAIL));
        $this->reject(fn () => StorefrontRequests::submit($this->payload(3)), $sameShop);
        // Independent synthetic address with zero existing shop rows but 16 aggregate hits.
        $globalOnly = 'synthetic-aggregate@example.test';
        for ($i = 0; $i < 16; $i++) RateLimiter::hit($this->key($globalOnly), 3600);
        $this->reject(fn () => StorefrontRequests::submit($this->payload(3, $globalOnly)), $legacy);
        $this->assertSame(0, $this->rows(3, $globalOnly));
        $this->assertSame(8, $this->rows(3));
        $this->assertSame(16, DB::table('ra_public_repair_requests')->where('customer_email', self::EMAIL)->count());
        $this->assertSame(16, $this->mailCalls); // mocked mail, no external send; no repeat or denied request sends it
        Http::assertNothingSent();
    }
}
