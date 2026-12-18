<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Connections\RaShipStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** ShipStation tracking import (RA_SHIPSTATION). ShipStation is faked; the import is read only. */
class RaShipStationTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaShop $other; private User $owner; private User $manager;
    private string $key; private string $secret; // built at runtime so nothing looks like a real key in the repo

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = str_repeat('a', 32); $this->secret = str_repeat('b', 32);
        $this->shop = RaShop::create(['name' => 'Ss Shop', 'slug' => 'ss-shop', 'contact_email' => 'ss@example.test', 'status' => 'approved']);
        $this->other = RaShop::create(['name' => 'Other', 'slug' => 'ss-other', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'O', 'email' => 'ss-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->manager = User::create(['name' => 'M', 'email' => 'ss-man@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $order = fn (int $shop, string $platform, string $ext, string $status, array $p) => DB::table('ra_marketplace_orders')->insertGetId(['ra_shop_id' => $shop,
            'platform' => $platform, 'external_order_id' => $ext, 'status' => $status, 'payload' => json_encode($p), 'created_at' => now(), 'updated_at' => now()]);
        $order($this->shop->id, 'woocommerce', '501', 'accepted', ['id' => '501', 'number' => '501', 'lines' => []]);
        $order($this->shop->id, 'shopify', '777000', 'new', ['id' => '777000', 'name' => '#1001', 'lines' => []]);
        $order($this->shop->id, 'woocommerce', '502', 'ignored', ['id' => '502', 'number' => '502', 'lines' => []]);
        $order($this->other->id, 'woocommerce', '503', 'accepted', ['id' => '503', 'number' => '503', 'lines' => []]);
        $auth = 'Basic '.base64_encode($this->key.':'.$this->secret);
        Http::fake(function (HttpRequest $r) use ($auth) {
            if (!str_starts_with($r->url(), 'https://ssapi.shipstation.com/')) return Http::response([], 404);
            if ($r->method() !== 'GET') return Http::response([], 405); // the import never writes
            if (!$r->hasHeader('Authorization', $auth)) return Http::response([], 401);
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($path === '/carriers') return Http::response([['code' => 'royal_mail']]);
            if ($path === '/shipments') return Http::response(['page' => 1, 'pages' => 1, 'shipments' => [
                ['orderNumber' => '501', 'trackingNumber' => 'RM1', 'carrierCode' => 'royal_mail', 'voided' => false],
                ['orderNumber' => '1001', 'trackingNumber' => 'DPD2', 'carrierCode' => 'dpd', 'voided' => false],
                ['orderNumber' => '502', 'trackingNumber' => 'X3', 'carrierCode' => 'dpd', 'voided' => false],
                ['orderNumber' => '503', 'trackingNumber' => 'X4', 'carrierCode' => 'dpd', 'voided' => false],
                ['orderNumber' => '999', 'trackingNumber' => 'VOID', 'carrierCode' => 'dpd', 'voided' => true],
            ]]);
            return Http::response([], 404);
        });
    }

    public function test_off_by_default_owner_only_key_checked_and_encrypted(): void
    {
        $this->actingAs($this->owner)->get('/pos/shipstation')->assertForbidden();
        config(['ra_shipstation.enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/shipstation')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/shipstation')->assertOk()->assertSee('Connect ShipStation');
        $this->actingAs($this->owner)->post('/pos/shipstation', ['api_key' => str_repeat('c', 32), 'api_secret' => str_repeat('d', 32)])->assertSessionHasErrors('api_key');
        $this->assertDatabaseCount('ra_shipstation_connections', 0);
        $this->actingAs($this->owner)->post('/pos/shipstation', ['api_key' => $this->key, 'api_secret' => $this->secret])->assertRedirect('/pos/shipstation');
        $c = DB::table('ra_shipstation_connections')->first();
        $this->assertFalse((bool) $c->active);
        $this->assertStringNotContainsString($this->key, $c->api_key_encrypted);
        $this->assertStringNotContainsString($this->secret, $c->api_secret_encrypted);
        $this->actingAs($this->owner)->get('/pos/shipstation')->assertOk()->assertDontSee($this->key)->assertSee('Start importing');
    }

    public function test_tracking_is_copied_to_matching_orders_of_this_shop_only_and_never_written_back(): void
    {
        config(['ra_shipstation.enabled' => true]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->actingAs($this->owner)->post('/pos/shipstation', ['api_key' => $this->key, 'api_secret' => $this->secret]);
        $this->assertSame(['tracked' => 0, 'shipped' => 0, 'unmatched' => 0], RaShipStation::sync()); // not started yet
        $this->actingAs($this->owner)->post('/pos/shipstation/start');
        $this->actingAs($this->owner)->post('/pos/shipstation/sync')->assertSessionHas('status', fn ($s) => str_contains($s, 'Tracking added to 2 orders (1 marked shipped)'));
        $o = DB::table('ra_marketplace_orders')->get()->keyBy('external_order_id');
        $this->assertSame(['shipped', 'RM1', 'royal_mail'], [$o['501']->status, $o['501']->tracking_number, $o['501']->carrier]);
        $this->assertSame(['new', 'DPD2'], [$o['777000']->status, $o['777000']->tracking_number]); // not accepted: no stock taken, only tracking
        $this->assertNull($o['502']->tracking_number); // ignored order left alone
        $this->assertNull($o['503']->tracking_number); // another shop's order is never touched
        // A second run changes nothing.
        $this->assertSame(0, RaShipStation::sync($this->shop->id)['tracked']);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET');
        // A refused key pauses the import.
        DB::table('ra_shipstation_connections')->update(['api_secret_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString(str_repeat('e', 32))]);
        RaShipStation::sync();
        $c = DB::table('ra_shipstation_connections')->first();
        $this->assertFalse((bool) $c->active);
        $this->assertStringContainsString('refused', $c->last_error);
        $this->actingAs($this->owner)->post('/pos/shipstation/disconnect');
        $this->assertDatabaseCount('ra_shipstation_connections', 0);
    }
}
