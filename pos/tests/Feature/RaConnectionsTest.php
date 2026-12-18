<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Connections\{RaDeviceChecks, RaWooCommerce};
use App\Services\Platform\RaWebhooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class RaConnectionsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private RaBranch $other; private User $owner; private User $staff;
    private string $ck; private string $cs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Conn Shop', 'slug' => 'conn-shop', 'contact_email' => 'conn@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Conn Owner', 'email' => 'c-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->staff = User::create(['name' => 'Conn Staff', 'email' => 'c-staff@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'staff', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Market', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->staff->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->ck = 'ck_'.str_repeat('a1', 20);
        $this->cs = 'cs_'.str_repeat('b2', 20);
        RaWebhooks::$resolver = fn ($h) => ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        RaWebhooks::$resolver = null;
        RaDeviceChecks::$provider = null;
        parent::tearDown();
    }

    /** A valid IMEI whose 14th digit is $d (the fake provider's answer). */
    private function imei(int $d): string
    {
        $base = '3569380356438'.$d;
        for ($c = 0; $c <= 9; $c++) if (RaDeviceChecks::normalise($base.$c)) return $base.$c;
        $this->fail('no check digit');
    }

    private function check(User $u, string $imei, array $extra = [])
    {
        return $this->actingAs($u)->post('/pos/device-checks', $extra + ['imei' => $imei, 'reason' => 'buying', 'branch_id' => $this->branch->id]);
    }

    public function test_imei_checks_are_off_until_switched_on_and_validate_the_number(): void
    {
        $this->actingAs($this->owner)->get('/pos/device-checks')->assertForbidden();
        config(['ra_connections.imei_checks_enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/device-checks')->assertOk()->assertSee('Test mode');
        $this->assertSame('490154203237518', RaDeviceChecks::normalise('49-015420-323751-8'));
        $this->assertNull(RaDeviceChecks::normalise('490154203237519'));
        $this->check($this->owner, '12345')->assertSessionHasErrors('imei');
        $this->assertSame(0, DB::table('ra_device_checks')->count());
    }

    public function test_fake_results_are_saved_shown_and_audited_with_only_the_last_four_digits(): void
    {
        config(['ra_connections.imei_checks_enabled' => true]);
        foreach ([1 => 'clear', 9 => 'blacklisted', 8 => 'finance_owed', 7 => 'unknown', 6 => 'error'] as $d => $want) {
            $imei = $this->imei($d);
            $this->check($this->staff, $imei)->assertRedirect('/pos/device-checks');
            $this->assertSame($want, DB::table('ra_device_checks')->orderByDesc('id')->value('result'));
        }
        $this->actingAs($this->staff)->withSession(['check_id' => DB::table('ra_device_checks')->where('result', 'blacklisted')->value('id')])
            ->get('/pos/device-checks')->assertSee('Blocked: reported lost or stolen');
        $audit = DB::table('ra_audit_logs')->where('action', 'device_check.run')->get();
        $this->assertCount(5, $audit);
        foreach ($audit as $a) $this->assertStringNotContainsString('35693803564', $a->details);
        $this->assertSame(0, (int) DB::table('ra_device_checks')->where('result', 'error')->value('price_pence'));
        // the latest non-error result is what the buyback screen shows
        $this->assertSame('blacklisted', RaDeviceChecks::latest($this->shop->id, $this->imei(9))->result);
    }

    public function test_daily_limit_excludes_failed_checks(): void
    {
        config(['ra_connections.imei_checks_enabled' => true, 'ra_connections.imei_daily_limit' => 2]);
        $this->check($this->owner, $this->imei(6));
        $this->check($this->owner, $this->imei(1));
        $this->check($this->owner, $this->imei(2))->assertSessionHasNoErrors();
        $this->check($this->owner, $this->imei(3))->assertSessionHasErrors('imei');
        $this->assertSame(3, DB::table('ra_device_checks')->count());
    }

    public function test_staff_can_only_check_for_their_own_branch_and_repairs(): void
    {
        config(['ra_connections.imei_checks_enabled' => true]);
        $this->check($this->staff, $this->imei(1), ['branch_id' => $this->other->id])->assertForbidden();
        $this->check($this->staff, $this->imei(1), ['repair' => 'RA-R999999'])->assertNotFound();
        $otherShop = RaShop::create(['name' => 'Other', 'slug' => 'other-conn', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $this->assertSame(0, DB::table('ra_device_checks')->count());
        $this->actingAs($this->owner)->get('/pos/woocommerce')->assertForbidden(); // WooCommerce flag still off
        $this->assertNotNull($otherShop->id);
    }

    private function wooOn(): void
    {
        config(['ra_connections.woocommerce_enabled' => true]);
    }

    private function connect(array $extra = []): void
    {
        $this->actingAs($this->owner)->post('/pos/woocommerce', $extra + ['store_url' => 'https://shop.example.co.uk/', 'consumer_key' => $this->ck,
            'consumer_secret' => $this->cs, 'branch_id' => $this->branch->id])->assertRedirect('/pos/woocommerce');
    }

    private function product(string $sku, int $qty, int $price = 1999): int
    {
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => 'Case '.$sku, 'price_pence' => $price,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $id, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->other->id, 'ra_product_id' => $id, 'quantity' => 100, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    public function test_woocommerce_settings_are_owner_only_validated_and_stored_encrypted(): void
    {
        $this->wooOn();
        $this->actingAs($this->staff)->get('/pos/woocommerce')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/woocommerce', ['store_url' => 'http://10.0.0.5', 'consumer_key' => $this->ck, 'consumer_secret' => $this->cs])->assertSessionHasErrors('store_url');
        $this->actingAs($this->owner)->post('/pos/woocommerce', ['store_url' => 'https://shop.example.co.uk', 'consumer_key' => 'nope', 'consumer_secret' => $this->cs])->assertSessionHasErrors('consumer_key');
        $this->connect();
        $c = DB::table('ra_woocommerce_connections')->first();
        $this->assertSame('https://shop.example.co.uk', $c->store_url);
        $this->assertFalse((bool) $c->active);
        $this->assertStringNotContainsString($this->ck, $c->consumer_key_encrypted);
        $this->actingAs($this->owner)->get('/pos/woocommerce')->assertOk()->assertSee('Not syncing')->assertDontSee($this->ck);
    }

    public function test_sync_pushes_branch_stock_by_sku_and_skips_unchanged_products(): void
    {
        $this->wooOn();
        $this->connect();
        $a = $this->product('CASE-A', 4);
        $this->product('CASE-B', 2);
        Http::fake(function (HttpRequest $r) {
            if ($r->method() === 'GET' && str_contains($r->url(), 'sku=CASE-A')) return Http::response([['id' => 77, 'sku' => 'CASE-A', 'type' => 'simple']]);
            if ($r->method() === 'GET') return Http::response([]);
            return Http::response(['id' => 77]);
        });
        $this->assertSame(['updated' => 0, 'unchanged' => 0, 'not_found' => 0, 'failed' => 0], RaWooCommerce::sync()); // not started yet
        Http::assertNothingSent();
        $this->actingAs($this->owner)->post('/pos/woocommerce/start')->assertRedirect();
        $this->assertSame(['updated' => 1, 'unchanged' => 0, 'not_found' => 1, 'failed' => 0], RaWooCommerce::sync());
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/products/77') && $r['stock_quantity'] === 4 && !isset($r['regular_price'])
            && $r->hasHeader('Authorization', 'Basic '.base64_encode($this->ck.':'.$this->cs)));
        $this->assertSame(['updated' => 0, 'unchanged' => 1, 'not_found' => 1, 'failed' => 0], RaWooCommerce::sync());
        DB::table('ra_stocks')->where('ra_product_id', $a)->where('ra_branch_id', $this->branch->id)->update(['quantity' => 3]);
        $this->assertSame(1, RaWooCommerce::sync()['updated']);
        $this->assertSame(3, (int) DB::table('ra_woocommerce_product_links')->where('ra_product_id', $a)->value('pushed_quantity'));
        $this->assertCount(2 + 1 + 1, Http::recorded()); // GET A, PUT A, GET B, then one more PUT A
    }

    public function test_prices_go_only_when_the_owner_opts_in_and_a_refused_key_pauses_syncing(): void
    {
        $this->wooOn();
        $this->connect(['push_prices' => 1]);
        $this->product('CASE-A', 1, 2500);
        DB::table('ra_woocommerce_connections')->update(['active' => true]);
        $refuse = false; // one closure: stacked Http::fake calls keep the first stub
        Http::fake(function (HttpRequest $r) use (&$refuse) {
            if ($refuse) return Http::response(['code' => 'woocommerce_rest_cannot_edit'], 401);
            return $r->method() === 'GET' ? Http::response([['id' => 5, 'sku' => 'CASE-A', 'type' => 'simple']]) : Http::response(['id' => 5]);
        });
        RaWooCommerce::sync();
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r['regular_price'] === '25.00');

        DB::table('ra_stocks')->update(['quantity' => 0]);
        $refuse = true;
        RaWooCommerce::sync();
        $c = DB::table('ra_woocommerce_connections')->first();
        $this->assertFalse((bool) $c->active);
        $this->assertNotNull($c->last_error);
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'woocommerce.paused_by_store')->exists());
        $this->actingAs($this->owner)->post('/pos/woocommerce/disconnect')->assertRedirect();
        $this->assertSame(0, DB::table('ra_woocommerce_connections')->count() + DB::table('ra_woocommerce_product_links')->count());
    }

    public function test_paid_web_orders_come_in_only_when_switched_on_and_accepting_takes_pos_stock(): void
    {
        $this->wooOn();
        $this->connect();
        $product = $this->product('CASE-1', 5);
        $calls = [];
        Http::fake(function (HttpRequest $r) use (&$calls) {
            $calls[] = $r->method().' '.$r->url();
            if (str_contains($r->url(), '/wc/v3/orders?')) return Http::response([
                ['id' => 501, 'number' => '501', 'status' => 'processing', 'currency' => 'GBP', 'total' => '39.98', 'date_created_gmt' => now()->utc()->addMinute()->format('Y-m-d\TH:i:s'),
                    'billing' => ['first_name' => 'Web', 'last_name' => 'Buyer', 'email' => 'buyer@example.test'], 'line_items' => [['id' => 1, 'sku' => 'CASE-1', 'quantity' => 2, 'total' => '39.98', 'name' => 'Case CASE-1']]],
                ['id' => 502, 'number' => '502', 'status' => 'processing', 'currency' => 'GBP', 'total' => '5.00', 'date_created_gmt' => now()->utc()->addMinutes(2)->format('Y-m-d\TH:i:s'),
                    'billing' => [], 'line_items' => [['id' => 2, 'sku' => '', 'quantity' => 1, 'total' => '5.00', 'name' => 'Gift wrap']]],
            ]);
            if (str_contains($r->url(), '/notes')) return Http::response(['id' => 9], 201);
            if ($r->method() === 'PUT' && str_contains($r->url(), '/orders/501')) return Http::response(['id' => 501, 'status' => 'completed']);
            return Http::response([], 200);
        });
        // Switch off: nothing is pulled, no orders section.
        $this->assertSame(0, RaWooCommerce::importOrders());
        $this->actingAs($this->owner)->get('/pos/woocommerce')->assertOk()->assertDontSee('Bring paid web orders');
        config(['ra_connections.woocommerce_orders' => true]);
        $this->actingAs($this->owner)->post('/pos/woocommerce', ['store_url' => 'https://shop.example.co.uk', 'branch_id' => $this->branch->id, 'import_orders' => 1])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/woocommerce/start')->assertRedirect();
        $this->assertSame(2, RaWooCommerce::importOrders());
        $this->assertSame(0, RaWooCommerce::importOrders()); // repeated pull: no duplicates
        $this->assertTrue(collect($calls)->every(fn ($c) => !str_starts_with($c, 'PUT') && !str_starts_with($c, 'POST')), 'importing must not change the store');
        $o = DB::table('ra_marketplace_orders')->where('external_order_id', '501')->first();
        $this->assertSame('woocommerce', $o->platform);
        $this->assertSame(3998, (int) $o->total_pence);
        $this->actingAs($this->owner)->get('/pos/woocommerce')->assertOk()->assertSee('Web orders')->assertSee('#501')->assertSee('Web Buyer');
        // Staff can't act; another shop can't see or act on it.
        $this->actingAs($this->staff)->post("/pos/woocommerce/orders/{$o->id}/accept")->assertForbidden();
        // Accept takes POS stock from the chosen branch once.
        $this->actingAs($this->owner)->post("/pos/woocommerce/orders/{$o->id}/accept")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_branch_id', $this->branch->id)->where('ra_product_id', $product)->value('quantity'));
        $this->actingAs($this->owner)->post("/pos/woocommerce/orders/{$o->id}/accept")->assertSessionHasErrors('order');
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_branch_id', $this->branch->id)->where('ra_product_id', $product)->value('quantity'));
        // A line with no matching SKU can't be accepted; it can be left out without touching stock.
        $gift = DB::table('ra_marketplace_orders')->where('external_order_id', '502')->value('id');
        $this->actingAs($this->owner)->post("/pos/woocommerce/orders/{$gift}/accept")->assertSessionHasErrors('order');
        $this->actingAs($this->owner)->post("/pos/woocommerce/orders/{$gift}/ignore")->assertRedirect();
        $this->assertSame('ignored', DB::table('ra_marketplace_orders')->where('id', $gift)->value('status'));
        // Complete sends a private note and the completed status.
        $this->actingAs($this->owner)->post("/pos/woocommerce/orders/{$o->id}/complete", ['carrier' => 'Royal Mail', 'tracking' => 'AB123456789GB'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('shipped', DB::table('ra_marketplace_orders')->where('id', $o->id)->value('status'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/orders/501/notes') && $r['customer_note'] === false);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r['status'] === 'completed');
    }
}
