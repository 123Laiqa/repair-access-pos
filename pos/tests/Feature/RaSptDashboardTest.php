<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Spt\RaSptDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** SPT Manchester app dashboard under App Management: read-only, off by default, allowlisted shops only. Synthetic data only. */
class RaSptDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $cashier; private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $spt = DB::table('ra_shops')->insertGetId(['name' => 'Sample SPT', 'slug' => 'sample-spt', 'contact_email' => 'spt@example.test', 'status' => 'approved'] + $now);
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Sample other', 'slug' => 'sample-other', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $user = fn ($n, $role, $shop) => User::query()->forceCreate(['name' => $n, 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $user('sptowner', 'owner', $spt);
        $this->cashier = $user('sptcashier', 'cashier', $spt);
        $this->otherOwner = $user('otherowner', 'owner', $other);
        config(['ra_spt.enabled' => true, 'ra_spt.shop_ids' => [$spt], 'ra_spt.base_url' => null, 'ra_spt.token' => null, 'ra_spt.cache_seconds' => 0, 'ra_identity.mfa_enforce' => false]);
    }

    private function connect(): void
    {
        config(['ra_spt.base_url' => 'https://spt-api.example.test', 'ra_spt.token' => 'synthetic-token', 'ra_spt.endpoints.orders' => '/admin/orders', 'ra_spt.endpoints.app-customers' => 'admin/customers', 'ra_spt.endpoints.dashboard' => '/admin/summary']);
    }

    public function test_off_by_default_and_allowlisted_owners_only(): void
    {
        config(['ra_spt.enabled' => false]);
        $this->actingAs($this->owner)->get(route('ra.spt'))->assertNotFound();
        config(['ra_spt.enabled' => true]);
        $this->actingAs($this->otherOwner)->get(route('ra.spt'))->assertNotFound();
        $this->actingAs($this->cashier)->get(route('ra.spt'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'not-a-page'))->assertNotFound();
        $this->actingAs($this->owner)->get(route('ra.spt'))->assertOk()->assertSee('Not connected')->assertSee('Device Management')->assertSee('Support Tickets');
    }

    public function test_only_get_routes_exist(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'pos/app-management/spt')) $this->assertSame(['GET', 'HEAD'], $route->methods());
        }
        $this->actingAs($this->owner)->post('/pos/app-management/spt/orders')->assertStatus(405);
    }

    public function test_orders_read_with_spt_columns_and_masks_contacts(): void
    {
        $this->connect();
        Http::fake([
            'spt-api.example.test/admin/orders*' => Http::response(['data' => [['order_number' => 'SPT-1001', 'customer' => ['name' => 'Sample Customer'], 'created_at' => '2026-12-17', 'items' => [1, 2], 'total' => '49.99', 'payment_status' => 'Paid', 'payment_method' => 'Card', 'status' => 'Processing']], 'meta' => ['total' => 1]]),
            'spt-api.example.test/admin/customers*' => Http::response([['name' => 'Sample Person', 'email' => 'sample.person@example.test', 'phone' => '07700 900123', 'status' => 'Active']]),
            'spt-api.example.test/admin/summary*' => Http::response(['data' => ['orders_today' => 4, 'open_tickets' => 2]]),
        ]);
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['orders', 'status' => 'Processing', 'q' => 'SPT']))->assertOk()
            ->assertSee('Order ID')->assertSee('SPT-1001')->assertSee('Sample Customer')->assertSee('Processing')->assertSee('Payment')->assertSee('Method');
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'app-customers'))->assertOk()
            ->assertSee('s***@example.test')->assertDontSee('sample.person@example.test')->assertSee('••• 123')->assertDontSee('900123');
        $this->actingAs($this->owner)->get(route('ra.spt'))->assertOk()->assertSee('Orders Today')->assertSee('4');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && $r->hasHeader('Authorization', 'Bearer synthetic-token'));
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'status=Processing'));
    }

    public function test_failures_and_bad_settings_never_leak(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response('upstream secret detail', 500)]);
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'orders'))->assertOk()->assertSee('SPT did not answer')->assertDontSee('upstream secret detail')->assertDontSee('synthetic-token');
        config(['ra_spt.endpoints.orders' => 'https://elsewhere.example/steal']);
        $this->assertNull(RaSptDashboard::endpoint('orders'));
        config(['ra_spt.endpoints.orders' => '//elsewhere.example/x']);
        $this->assertNull(RaSptDashboard::endpoint('orders'));
        config(['ra_spt.base_url' => 'http://spt-api.example.test']);
        $this->assertFalse(RaSptDashboard::configured());
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'products'))->assertOk()->assertSee('Not connected');
    }
}
