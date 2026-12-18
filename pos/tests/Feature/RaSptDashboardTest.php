<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Spt\RaSptDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** POS "App dashboard" = SPT Manchester's app admin. Off by default, allowlisted shops only, changes behind a second switch. Synthetic data only. */
class RaSptDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $cashier; private User $otherOwner; private int $spt;
    private const O1 = 'aaaaaaaaaaaaaaaaaaaaaaa1'; private const U1 = 'bbbbbbbbbbbbbbbbbbbbbbb1'; private const T1 = 'ccccccccccccccccccccccc1';

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->spt = DB::table('ra_shops')->insertGetId(['name' => 'Sample SPT', 'slug' => 'sample-spt', 'contact_email' => 'spt@example.test', 'status' => 'approved'] + $now);
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Sample other', 'slug' => 'sample-other', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $user = fn ($n, $role, $shop) => User::query()->forceCreate(['name' => $n, 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $user('sptowner', 'owner', $this->spt);
        $this->cashier = $user('sptcashier', 'cashier', $this->spt);
        $this->otherOwner = $user('otherowner', 'owner', $other);
        config(['ra_spt.enabled' => true, 'ra_spt.writes_enabled' => false, 'ra_spt.shop_ids' => [$this->spt], 'ra_spt.base_url' => null, 'ra_spt.token' => null,
            'ra_spt.admin_email' => null, 'ra_spt.admin_password' => null, 'ra_spt.cache_seconds' => 0, 'ra_spt.mask_contacts' => true, 'ra_identity.mfa_enforce' => false]);
    }

    private function connect(): void
    {
        config(['ra_spt.base_url' => 'https://spt-api.example.test/api', 'ra_spt.admin_email' => 'pos@example.test', 'ra_spt.admin_password' => 'synthetic-pass']);
        Http::fake([
            'spt-api.example.test/api/admin/login' => Http::response(['token' => 'synthetic-session']),
            'spt-api.example.test/api/orders' => Http::response([
                ['_id' => self::O1, 'orderId' => 'SPT-1001', 'user' => ['_id' => self::U1, 'name' => 'Sample Customer'], 'createdAt' => '2026-12-17T10:00:00Z', 'items' => [[], []], 'total' => 49.99, 'paymentStatus' => 'paid', 'paymentMethod' => 'card', 'orderStatus' => 'processing'],
                ['_id' => 'aaaaaaaaaaaaaaaaaaaaaaa2', 'orderId' => 'SPT-1002', 'user' => ['_id' => self::U1, 'name' => 'Other Sample'], 'createdAt' => '2026-12-10T10:00:00Z', 'items' => [[]], 'total' => 10, 'paymentStatus' => 'pending', 'orderStatus' => 'pending'],
            ]),
            'spt-api.example.test/api/customers*' => Http::response(['success' => true, 'data' => [['_id' => self::U1, 'name' => 'Sample Person', 'email' => 'sample.person@example.test', 'phone' => '07700 900123', 'verificationStatus' => 'approved', 'isActive' => true, 'discountType' => 'percentage', 'discountValue' => 5]], 'pagination' => ['total' => 1]]),
            'spt-api.example.test/api/verification' => Http::response(['success' => true, 'data' => [['_id' => 'ddddddddddddddddddddddd1', 'businessName' => 'Sample Fix Ltd', 'status' => 'pending']]]),
            'spt-api.example.test/api/device-login-requests*' => Http::response(['success' => true, 'data' => [['_id' => 'eeeeeeeeeeeeeeeeeeeeeee1', 'userName' => 'Sample Person', 'devicePlatform' => 'android', 'status' => 'pending']]]),
            'spt-api.example.test/api/brands' => Http::response(['success' => true, 'data' => [['_id' => 'fffffffffffffffffffffff1', 'name' => 'SampleBrand', 'categories' => ['display', 'parts'], 'isActive' => true], ['_id' => 'fffffffffffffffffffffff2', 'name' => 'OtherBrand', 'categories' => ['display'], 'isActive' => false]]]),
            'spt-api.example.test/api/price-lists' => Http::response(['success' => true, 'data' => [['_id' => '111111111111111111111111', 'name' => 'WHOLESALE', 'isActive' => true, 'isDefaultForWebsite' => true]]]),
            'spt-api.example.test/api/queries/'.self::T1 => Http::response(['success' => true, 'data' => ['_id' => self::T1, 'ticketNumber' => 'SPT-00012', 'subject' => 'Screen order', 'name' => 'Sample Person', 'status' => 'open', 'message' => 'Where is my order?', 'messages' => [['senderType' => 'admin', 'body' => 'Checking now', 'createdAt' => '2026-12-17T11:00:00Z']]]]),
            'spt-api.example.test/api/orders/*/status' => Http::response(['message' => 'Order status updated']),
            'spt-api.example.test/api/queries/*/messages' => Http::response(['success' => true]),
        ]);
    }

    public function test_off_by_default_and_allowlisted_owners_and_managers_only(): void
    {
        config(['ra_spt.enabled' => false]);
        $this->actingAs($this->owner)->get(route('ra.spt'))->assertNotFound();
        config(['ra_spt.enabled' => true]);
        $this->actingAs($this->otherOwner)->get(route('ra.spt'))->assertNotFound();
        $this->actingAs($this->cashier)->get(route('ra.spt'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'not-a-page'))->assertNotFound();
        $this->actingAs($this->owner)->get(route('ra.spt'))->assertOk()->assertSee('Not connected yet')->assertSee('Device Management')->assertSee('Support Tickets')->assertSee('App dashboard');
    }

    public function test_pages_match_spt_and_sign_in_once_with_the_pos_account(): void
    {
        $this->connect();
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['orders', 'payment' => 'paid']))->assertOk()
            ->assertSee('Order ID')->assertSee('SPT-1001')->assertDontSee('SPT-1002')->assertSee('Sample Customer')->assertSee('£49.99')->assertSee('Total Orders')->assertSee('Showing 1 to 1 of 1')
            ->assertSee('Change in SPT admin');
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['brands', 'category' => 'parts']))->assertOk()->assertSee('SampleBrand')->assertDontSee('OtherBrand')->assertSee('Parts Brands');
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'app-customers'))->assertOk()
            ->assertSee('s***@example.test')->assertDontSee('sample.person@example.test')->assertSee('••• 123')->assertSee('5% off');
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'price-lists'))->assertOk()->assertSee('WHOLESALE')->assertSee('Website default');
        $this->actingAs($this->owner)->get(route('ra.spt'))->assertOk()->assertSee('Revenue (paid)')->assertSee('£49.99')->assertSee('Business approvals waiting');
        $this->actingAs($this->owner)->get(route('ra.spt.ticket', self::T1))->assertOk()->assertSee('SPT-00012')->assertSee('Where is my order?')->assertSee('Checking now');
        $this->assertCount(1, Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/admin/login'))); // one sign-in reused for every read
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/orders') && $r->hasHeader('Authorization', 'Bearer synthetic-session'));
        Http::assertNotSent(fn (HttpRequest $r) => !str_ends_with($r->url(), '/admin/login') && $r->method() !== 'GET');
        $this->assertStringNotContainsString('synthetic-session', (string) Cache::get('ra_spt:session'));
    }

    public function test_changes_need_the_second_switch_and_confirm_cancellations(): void
    {
        $this->connect();
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['order-status', self::O1]), ['status' => 'Shipped', 'user_id' => self::U1])->assertNotFound();
        config(['ra_spt.writes_enabled' => true]);
        $this->actingAs($this->cashier)->post(route('ra.spt.do', ['order-status', self::O1]), ['status' => 'Shipped', 'user_id' => self::U1])->assertForbidden();
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['order-status', self::O1]), ['status' => 'cancelled', 'user_id' => self::U1])->assertSessionHas('spt_error');
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'PUT');
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['order-status', self::O1]), ['status' => 'Shipped', 'user_id' => self::U1])->assertSessionHas('spt_ok');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/orders/'.self::O1.'/status') && $r['status'] === 'Shipped' && $r['userId'] === self::U1);
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['ticket-reply', self::T1]), ['body' => 'On its way today'])->assertSessionHas('spt_ok');
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['order-status', self::O1]), ['status' => 'lost', 'user_id' => self::U1])->assertSessionHas('spt_error');
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['broadcast']), ['title' => 'hi', 'message' => 'test', 'confirm' => '1'])->assertSessionHas('spt_error');
        // Only changes actually sent to SPT are audited; refused or invalid ones never leave the POS.
        $this->assertSame(['spt.order-status', 'spt.ticket-reply'], DB::table('ra_audit_logs')->orderBy('id')->pluck('action')->all());
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'orders'))->assertOk()->assertSee('Update status')->assertDontSee('Change in SPT admin');
    }

    public function test_failures_and_bad_settings_never_leak(): void
    {
        config(['ra_spt.base_url' => 'https://spt-api.example.test/api', 'ra_spt.token' => 'synthetic-token']);
        Http::fake(['*' => Http::response('upstream secret detail', 500)]);
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'orders'))->assertOk()->assertSee('SPT did not answer')->assertDontSee('upstream secret detail')->assertDontSee('synthetic-token');
        config(['ra_spt.endpoints.orders' => 'https://elsewhere.example/steal']);
        $this->assertNull(RaSptDashboard::endpoint('orders'));
        config(['ra_spt.endpoints.orders' => '//elsewhere.example/x']);
        $this->assertNull(RaSptDashboard::endpoint('orders'));
        config(['ra_spt.endpoints.orders' => null]);
        $this->assertSame('/orders', RaSptDashboard::endpoint('orders'));
        config(['ra_spt.base_url' => 'http://spt-api.example.test']);
        $this->assertFalse(RaSptDashboard::configured());
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'products'))->assertOk()->assertSee('Not connected yet');
    }

    public function test_operator_check_prints_counts_and_field_names_but_no_values(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);
        $this->artisan('ra:spt-check')->assertSuccessful()
            ->expectsOutputToContain('sign-in=email+password')
            ->expectsOutputToContain('orders                 http=200 OK rows=2 total=2')
            ->expectsOutputToContain('fields: _id,orderId,user{_id,name}')
            ->doesntExpectOutputToContain('Sample Customer')
            ->doesntExpectOutputToContain('sample.person@example.test')
            ->doesntExpectOutputToContain('SPT-1001')
            ->doesntExpectOutputToContain('synthetic-pass');
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET' && !str_ends_with($r->url(), '/admin/login'));
    }
}
