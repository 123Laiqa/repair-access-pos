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
        $this->actingAs($this->owner)->get(route('ra.spt'))->assertOk()->assertSee('Not connected yet')->assertSee('Device Management')->assertSee('Support Tickets')->assertSee('Old dashboard');
    }

    public function test_pages_match_spt_and_sign_in_once_with_the_pos_account(): void
    {
        $this->connect();
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['orders', 'payment' => 'paid']))->assertOk()
            ->assertSee('Order ID')->assertSee('SPT-1001')->assertDontSee('SPT-1002')->assertSee('Sample Customer')->assertSee('£49.99')->assertSee('Total Orders')->assertSee('Showing 1 to 1 of 1')
            ->assertSee('Change in SPT admin')->assertSee('<body  class="ra-rail" >', false);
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

    public function test_product_and_price_edits_refuse_stale_pages_and_confirm_app_prices(): void
    {
        $this->connect();
        $P = '999999999999999999999991'; $L = '111111111111111111111111';
        $product = ['_id' => $P, 'name' => 'Sample Screen', 'sku' => 'SMP-1', 'category' => 'display', 'stock' => 4, 'isActive' => true, 'updatedAt' => '2026-12-18T09:00:00.000Z'];
        Http::fake([
            'spt-api.example.test/api/products/price-management' => Http::response(['success' => true, 'data' => [$product]]),
            'spt-api.example.test/api/products/'.$P => Http::sequence()->push(['success' => true, 'data' => $product])->push(['success' => true, 'data' => $product]) // check, then the save
                ->whenEmpty(Http::response(['success' => true, 'data' => ['updatedAt' => '2026-12-18T09:05:00.000Z'] + $product])), // later: changed in SPT,
            'spt-api.example.test/api/products' => Http::response(['success' => true, 'data' => [$product]]),
            'spt-api.example.test/api/product-prices/set' => Http::response(['success' => true]),
            'spt-api.example.test/api/product-prices' => Http::response(['success' => true, 'data' => [['itemId' => ['_id' => $P], 'itemType' => 'Product', 'priceList' => ['_id' => $L, 'name' => 'WHOLESALE'], 'channel' => 'web', 'price' => 12.5]]]),
        ]);
        config(['ra_spt.writes_enabled' => true]);
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'products'))->assertOk()->assertSee('Save in SPT')->assertSee('2026-12-18T09:00:00.000Z');
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'product-pricing'))->assertOk()->assertSee('Web £12.50')->assertSee('app users are told');

        $edit = ['stock' => '7', 'active' => '1', 'name' => 'Sample Screen', 'sku' => 'SMP-1', 'version' => '2026-12-18T09:00:00.000Z'];
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['product-edit', $P]), $edit)->assertSessionHas('spt_ok');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/products/'.$P) && $r['stock'] === 7 && $r['isActive'] === true);
        // SPT's copy changed after the page was opened: nothing is sent
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['product-edit', $P]), ['stock' => '1'] + $edit)->assertSessionHas('spt_error');
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['product-edit', $P]), ['stock' => '-3'] + $edit)->assertSessionHas('spt_error');
        $this->assertCount(1, Http::recorded(fn (HttpRequest $r) => $r->method() === 'PUT'));

        $price = ['price_list_id' => $L, 'channel' => 'web', 'price' => '13.00', 'was' => '12.50'];
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['price-set', $P]), $price)->assertSessionHas('spt_ok');
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['price-set', $P]), ['was' => '11.00'] + $price)->assertSessionHas('spt_error');
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['price-set', $P]), ['channel' => 'app', 'was' => ''] + $price)->assertSessionHas('spt_error', 'Tick the box to confirm, then try again.');
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['price-set', $P]), ['channel' => 'app', 'was' => '', 'confirm' => '1'] + $price)->assertSessionHas('spt_ok');
        $sets = Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/product-prices/set'));
        $this->assertCount(2, $sets);
        $this->assertSame(['itemId' => $P, 'itemType' => 'Product', 'priceListId' => $L, 'channel' => 'web', 'price' => 13.0], $sets->first()[0]->data());
        $this->assertSame(3, DB::table('ra_audit_logs')->where('action', 'like', 'spt.p%')->where('details', 'like', '%"ok":true%')->count());

        // All prices of a part in one save: only the changed ones go, and one that changed in SPT meanwhile stops the lot.
        $all = ['price' => [$L => ['web' => '14', 'app' => '11.50']], 'was' => [$L => ['web' => '12.50', 'app' => '']]]; $go = fn ($x) => $this->actingAs($this->owner)->post(route('ra.spt.do', ['prices-set', $P]), $x);
        $go($all)->assertSessionHas('spt_error', 'App users are told when an App price changes. Tick the box, then save again.');
        $go(['was' => [$L => ['web' => '11', 'app' => '']], 'confirm' => '1'] + $all)->assertSessionHas('spt_error'); $go(['price' => [$L => ['web' => '12.5', 'app' => '']]] + $all)->assertSessionHas('spt_error', 'No price was changed.');
        $go(['price' => [$L => ['web' => '', 'app' => '']]] + $all)->assertSessionHas('spt_error'); $go(['price' => ['nope' => ['web' => '3']]] + $all)->assertSessionHas('spt_error');
        $this->travel(2)->minutes();
        $sent = fn () => Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/product-prices/set'))->count(); $this->assertSame(2, $sent());
        $go(['confirm' => '1'] + $all)->assertSessionHas('spt_ok', 'All 2 prices are saved in SPT.'); $this->assertSame(4, $sent());
        $go(['price' => [$L => ['web' => '15', 'app' => '']]] + $all)->assertSessionHas('spt_ok', 'Saved in SPT.'); $this->assertSame(5, $sent()); // Web alone needs no tick

        config(['ra_spt.writes_enabled' => false]);
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['price-set', $P]), $price)->assertNotFound(); $go($all)->assertNotFound();
    }

    public function test_copy_into_the_pos_needs_the_owner_to_approve_the_exact_preview_and_can_be_undone(): void
    {
        config(['ra_spt.base_url' => 'https://spt-api.example.test/api', 'ra_spt.token' => 'synthetic-token']);
        \Illuminate\Support\Facades\Storage::fake('local');
        $id = fn ($n) => str_pad((string) $n, 24, 'a', STR_PAD_LEFT);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Main', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $existing = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->spt, 'sku' => 'KEEP-1', 'name' => 'Already here', 'price_pence' => 999, 'created_at' => now(), 'updated_at' => now()]);
        $manager = User::query()->forceCreate(['name' => 'sptmanager', 'email' => 'sptmanager@example.test', 'password' => bcrypt('x'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->spt]);
        Http::fake([
            'spt-api.example.test/api/brands' => Http::response(['data' => [['_id' => $id(1), 'name' => 'Apple']]]),
            'spt-api.example.test/api/devices' => Http::response(['data' => [['_id' => $id(2), 'name' => 'iPhone'], ['_id' => $id(3), 'name' => 'iPad']]]),
            'spt-api.example.test/api/models' => Http::response(['data' => [['_id' => $id(4), 'name' => 'iPhone 15', 'brand' => ['_id' => $id(1)], 'device' => ['_id' => $id(2)]], ['_id' => $id(5), 'name' => 'iPad Air 5', 'brand' => ['_id' => $id(1)], 'device' => ['_id' => $id(3)]]]]),
            'spt-api.example.test/api/products' => Http::response(['data' => [
                ['_id' => $id(6), 'name' => 'iPhone 15 Screen', 'sku' => 'SMP-SCR-15', 'category' => 'display', 'stock' => 5, 'model' => ['_id' => $id(4)], 'brand' => ['name' => 'Apple']],
                ['_id' => $id(7), 'name' => 'Same SKU as POS', 'sku' => 'keep-1', 'category' => 'display', 'stock' => 9, 'model' => ['_id' => $id(4)]],
            ]]),
            'spt-api.example.test/api/price-lists' => Http::response(['data' => [['_id' => $id(8), 'name' => 'WHOLESALE', 'isDefaultForWebsite' => true]]]),
            'spt-api.example.test/api/product-prices' => Http::response(['data' => [['itemId' => ['_id' => $id(6)], 'itemType' => 'Product', 'priceList' => ['_id' => $id(8)], 'channel' => 'web', 'price' => 42.5]]]),
            'spt-api.example.test/api/customers*' => Http::response(['data' => [['_id' => $id(9), 'name' => 'Sample Trade', 'email' => 'trade@example.test', 'phone' => '07700 900111', 'priceListId' => ['_id' => $id(8)], 'discountType' => 'percentage', 'discountValue' => 5]], 'pagination' => ['total' => 1, 'pages' => 1]]),
            'spt-api.example.test/api/verification' => Http::response(['data' => [['userId' => ['_id' => $id(9)], 'businessName' => 'Sample Fix Ltd', 'postcode' => 'M1 1AA']]]),
        ]);

        $this->actingAs($this->owner)->post(route('ra.spt.copy.step', 'preview'))->assertRedirect(route('ra.spt.copy'));
        $this->assertSame(0, DB::table('ra_catalog_devices')->count()); // preview writes nothing
        $page = $this->actingAs($this->owner)->get(route('ra.spt.copy'))->assertOk()->assertSee('Approve and copy')->assertSee('same SKU already in the POS');
        $plan = app(\App\Services\Spt\RaSptImport::class)->saved($this->spt);

        $this->actingAs($manager)->post(route('ra.spt.copy.step', 'apply'), ['sha' => $plan['sha'], 'confirm' => '1'])->assertForbidden();
        $this->actingAs($this->owner)->post(route('ra.spt.copy.step', 'apply'), ['sha' => str_repeat('0', 64), 'confirm' => '1'])->assertSessionHas('spt_error');
        $this->assertSame(0, DB::table('ra_catalog_devices')->count());
        $this->artisan('ra:spt-copy-apply', ['shop' => $this->spt, 'reference' => 'abcdef123456'])->assertFailed()->expectsOutputToContain('NOT APPLIED');
        $this->assertSame(0, DB::table('ra_catalog_devices')->count());
        $this->artisan('ra:spt-copy-apply', ['shop' => $this->spt, 'reference' => substr($plan['sha'], 0, 12)])->assertSuccessful()->expectsOutputToContain('APPLIED: Copied from SPT');
        $this->assertSame((int) $this->owner->id, (int) DB::table('ra_audit_logs')->where('action', 'spt.import_applied')->value('actor_id'));

        $this->assertEqualsCanonicalizing(['Phone', 'Tablet'], DB::table('ra_device_types')->where('ra_shop_id', $this->spt)->pluck('name')->all());
        $this->assertSame(2, DB::table('ra_catalog_devices')->where('ra_shop_id', $this->spt)->count());
        $new = DB::table('ra_products')->where('ra_shop_id', $this->spt)->where('sku', 'SMP-SCR-15')->first();
        $this->assertSame(4250, (int) $new->price_pence);
        $this->assertSame(5, (int) DB::table('ra_stocks')->where('ra_product_id', $new->id)->where('ra_branch_id', $branch)->value('quantity'));
        $this->assertNotNull(DB::table('ra_catalog_product_details')->where('product_id', $new->id)->value('device_id'));
        $this->assertSame(999, (int) DB::table('ra_products')->where('id', $existing)->value('price_pence')); // existing kept
        $this->assertFalse(DB::table('ra_stocks')->where('ra_product_id', $existing)->exists());
        $list = DB::table('ra_price_lists')->where('ra_shop_id', $this->spt)->where('name', 'WHOLESALE')->value('id');
        $this->assertSame(4250, (int) DB::table('ra_price_list_items')->where('price_list_id', $list)->where('ra_product_id', $new->id)->value('price_pence'));
        $cust = DB::table('ra_customers')->where('ra_shop_id', $this->spt)->where('email', 'trade@example.test')->first();
        $this->assertSame((int) $list, (int) $cust->price_list_id);
        $this->assertStringContainsString('Sample Fix Ltd', $cust->notes);
        $this->assertStringContainsString('SPT discount: 5%', $cust->notes);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET');

        // A second preview copies nothing again
        $this->actingAs($this->owner)->post(route('ra.spt.copy.step', 'preview'));
        $again = \App\Services\Spt\RaSptImport::summary(app(\App\Services\Spt\RaSptImport::class)->saved($this->spt));
        $this->assertSame(['already' => 2], $again['models']);
        $this->assertSame(0, $again['stock_units']);

        $this->actingAs($this->owner)->post(route('ra.spt.copy.step', 'undo'), ['confirm' => '1'])->assertSessionHas('spt_ok');
        $this->assertSame(0, DB::table('ra_catalog_devices')->count());
        $this->assertSame(1, DB::table('ra_products')->where('ra_shop_id', $this->spt)->count());
        $this->assertSame(0, DB::table('ra_customers')->where('ra_shop_id', $this->spt)->count());
        $this->assertSame(0, DB::table('ra_switch_links')->where('source_system', 'spt')->count());
    }

    public function test_two_way_sync_shares_stock_and_lets_the_pos_win_on_conflicts(): void
    {
        $S = 'aaaaaaaaaaaaaaaaaaaaaaa6'; $L = 'aaaaaaaaaaaaaaaaaaaaaaa8'; $S2 = 'aaaaaaaaaaaaaaaaaaaaaab7';
        config(['ra_spt.base_url' => 'https://spt-api.example.test/api', 'ra_spt.token' => 'synthetic-token', 'ra_spt.writes_enabled' => true, 'ra_spt.sync_enabled' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Main', 'is_active' => true] + $now);
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->spt, 'sku' => 'SMP-1', 'name' => 'Sample Screen', 'price_pence' => 4000] + $now);
        $p2 = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->spt, 'sku' => 'SMP-2', 'name' => 'Older Item', 'price_pence' => 100] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->spt, 'ra_branch_id' => $branch, 'ra_product_id' => $p, 'quantity' => 9] + $now); // POS sold 1 of 10
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->spt, 'ra_branch_id' => $branch, 'ra_product_id' => $p2, 'quantity' => 3] + $now);
        $list = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'WHOLESALE', 'basis' => 'retail', 'adjust_bps' => 0, 'rounding' => 'none', 'active' => true] + $now);
        DB::table('ra_price_list_items')->insert(['price_list_id' => $list, 'ra_shop_id' => $this->spt, 'ra_product_id' => $p, 'price_pence' => 4500] + $now); // POS price change from 42.50
        foreach ([['product', $S, $p], ['product', $S2, $p2], ['price_list', $L, $list]] as [$k, $src, $loc]) DB::table('ra_switch_links')->insert(['ra_shop_id' => $this->spt, 'source_system' => 'spt', 'kind' => $k, 'source_id' => $src, 'local_id' => $loc] + $now);
        DB::table('ra_spt_sync_state')->insert(['ra_shop_id' => $this->spt, 'ra_product_id' => $p, 'spt_id' => $S, 'stock' => 10, 'fields' => json_encode(['name' => 'Sample Screen', 'sku' => 'SMP-1', 'active' => true]), 'prices' => json_encode([$L => 4250]), 'status' => 'ok'] + $now);
        $sptProduct = ['_id' => $S, 'name' => 'Sample Screen (new name)', 'sku' => 'SMP-1', 'stock' => 8, 'isActive' => true, 'updatedAt' => '2026-12-18T10:00:00.000Z']; // SPT sold 2, renamed
        Http::fake([
            'spt-api.example.test/api/products/'.$S => Http::response(['data' => $sptProduct]),
            'spt-api.example.test/api/products' => Http::response(['data' => [$sptProduct, ['_id' => $S2, 'name' => 'Older Item', 'sku' => 'SMP-2', 'stock' => 7, 'isActive' => true]]]),
            'spt-api.example.test/api/product-prices/set' => Http::response(['success' => true]),
            'spt-api.example.test/api/product-prices' => Http::response(['data' => [['itemId' => $S, 'itemType' => 'Product', 'priceList' => $L, 'channel' => 'web', 'price' => 42.5]]]),
        ]);

        config(['ra_spt.sync_enabled' => false]);
        $dry = app(\App\Services\Spt\RaSptSync::class)->run($this->spt, null, true);
        $this->assertSame([1, 1, 1], [$dry['to_spt'], $dry['to_pos'], $dry['prices_to_spt']]);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET');
        $this->assertSame(9, (int) DB::table('ra_stocks')->where('ra_product_id', $p)->value('quantity'));
        config(['ra_spt.sync_enabled' => true]);
        $c = app(\App\Services\Spt\RaSptSync::class)->run($this->spt);
        // shared pool: 10 - 1 (POS) - 2 (SPT) = 7 on both sides
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/products/'.$S) && $r->data() === ['stock' => 7]);
        $this->assertSame(7, (int) DB::table('ra_stocks')->where('ra_product_id', $p)->value('quantity'));
        $this->assertSame('Sample Screen (new name)', DB::table('ra_products')->where('id', $p)->value('name')); // SPT-only change comes in
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/product-prices/set') && $r['price'] == 45.0 && $r['channel'] === 'web'); // POS price goes out
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/product-prices/set') && $r['channel'] === 'app');
        $this->assertSame(1, $c['needs_decision']); // SMP-2 differs and was never agreed
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_product_id', $p2)->value('quantity'));
        $this->assertTrue(DB::table('ra_stock_movements')->where('ra_product_id', $p)->where('reason', 'spt_sync')->where('quantity_change', -2)->exists());

        // Decide "keep SPT" for SMP-2: next run brings SPT's stock into the POS
        $this->actingAs($this->owner)->post(route('ra.spt.sync.step', 'decide'), ['product_id' => $p2, 'keep' => 'spt'])->assertSessionHas('spt_ok');
        $this->actingAs($this->owner)->post(route('ra.spt.sync.step', 'now'))->assertSessionHas('spt_ok');
        $this->assertSame(7, (int) DB::table('ra_stocks')->where('ra_product_id', $p2)->value('quantity'));
        $this->actingAs($this->owner)->get(route('ra.spt.sync'))->assertOk()->assertSee('Linked products')->assertSee('Sync now');

        config(['ra_spt.sync_enabled' => false]);
        $this->actingAs($this->owner)->post(route('ra.spt.sync.step', 'now'))->assertNotFound();
    }

    public function test_price_grid_shows_models_by_parts_and_saves_cells_for_this_shop_only(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Main', 'is_active' => true] + $now);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $this->spt, 'device_type_id' => $type, 'name' => 'Apple'] + $now);
        $model = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->spt, 'device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => 'iPhone 15', 'active' => 1] + $now);
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->spt, 'sku' => 'SMP-SCR', 'name' => 'iPhone 15 Screen', 'category' => 'Display', 'price_pence' => 4999] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $this->spt, 'product_id' => $p, 'device_id' => $model, 'channel' => 'parts'] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->spt, 'ra_branch_id' => $branch, 'ra_product_id' => $p, 'quantity' => 4] + $now);
        $list = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'WHOLESALE', 'basis' => 'retail', 'adjust_bps' => 0, 'rounding' => 'none', 'active' => true] + $now);

        config(['ra_spt.enabled' => false, 'ra_spt.price_grid_all_shops' => false]);
        $this->actingAs($this->owner)->get(route('ra.price-grid'))->assertNotFound();
        config(['ra_spt.enabled' => true]);
        $this->actingAs($this->cashier)->get(route('ra.price-grid'))->assertNotFound();
        $this->actingAs($this->owner)->get(route('ra.price-grid'))->assertOk()->assertSee('iPhone 15')->assertSee('Screen')->assertSee('49.99')->assertSee('WHOLESALE price');

        $this->actingAs($this->owner)->postJson(route('ra.price-grid.cell'), ['product_id' => $p, 'mode' => 'till', 'value' => '52.50'])->assertOk()->assertJson(['display' => '52.50']);
        $this->assertSame(5250, (int) DB::table('ra_products')->where('id', $p)->value('price_pence'));
        $this->actingAs($this->owner)->postJson(route('ra.price-grid.cell'), ['product_id' => $p, 'mode' => 'list:'.$list, 'value' => '40'])->assertOk();
        $this->assertSame(4000, (int) DB::table('ra_price_list_items')->where('price_list_id', $list)->where('ra_product_id', $p)->value('price_pence'));
        $this->actingAs($this->owner)->postJson(route('ra.price-grid.cell'), ['product_id' => $p, 'mode' => 'stock', 'value' => '7'])->assertOk();
        $this->assertSame(7, (int) DB::table('ra_stocks')->where('ra_product_id', $p)->value('quantity'));
        $this->assertTrue(DB::table('ra_stock_movements')->where('ra_product_id', $p)->where('reason', 'price_grid')->where('quantity_change', 3)->exists());
        $this->actingAs($this->owner)->postJson(route('ra.price-grid.cell'), ['product_id' => $p, 'mode' => 'till', 'value' => 'abc'])->assertStatus(422);

        config(['ra_spt.price_grid_all_shops' => true]);
        $this->actingAs($this->otherOwner)->postJson(route('ra.price-grid.cell'), ['product_id' => $p, 'mode' => 'till', 'value' => '1'])->assertNotFound();
        $this->assertSame(5250, (int) DB::table('ra_products')->where('id', $p)->value('price_pence'));
    }

    public function test_paid_spt_app_orders_become_pos_sales_once_and_follow_cancellations(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Main', 'is_active' => true] + $now);
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->spt, 'sku' => 'SMP-1', 'name' => 'Sample Screen', 'category' => 'Display', 'price_pence' => 4999] + $now);
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Sample Person'] + $now);
        foreach ([['product', 'ppppppppppppppppppppppp1', $p], ['customer', self::U1, $c]] as [$k, $src, $loc])
            DB::table('ra_switch_links')->insert(['ra_shop_id' => $this->spt, 'source_system' => 'spt', 'kind' => $k, 'source_id' => $src, 'local_id' => $loc] + $now);
        config(['ra_spt.base_url' => 'https://spt-api.example.test/api', 'ra_spt.admin_email' => 'pos@example.test', 'ra_spt.admin_password' => 'synthetic-pass']);
        $order = fn ($status) => ['_id' => self::O1, 'user' => self::U1, 'createdAt' => '2026-12-17T10:00:00Z', 'paidAt' => '2026-12-17T10:01:00Z', 'total' => 104.98,
            'items' => [['productId' => 'ppppppppppppppppppppppp1', 'name' => 'Sample Screen', 'price' => 49.99, 'quantity' => 2], ['productId' => 'unknown', 'price' => 5, 'quantity' => 1]],
            'paymentStatus' => 'paid', 'orderStatus' => $status];
        $unpaid = ['_id' => 'aaaaaaaaaaaaaaaaaaaaaaa2', 'total' => 10, 'paymentStatus' => 'pending', 'orderStatus' => 'pending'];
        Http::fake(['spt-api.example.test/api/admin/login' => Http::response(['token' => 't']),
            'spt-api.example.test/api/orders' => Http::sequence()->push([$order('processing'), $unpaid])->push([$order('processing'), $unpaid])->push([$order('cancelled'), $unpaid])]);
        $sync = app(\App\Services\Spt\RaSptSync::class);

        $this->assertSame(['orders_in' => 1, 'orders_cancelled' => 0], $sync->orders($this->spt, $branch));
        $sale = DB::table('ra_sales')->where('ra_shop_id', $this->spt)->first();
        $this->assertSame([10498, 'spt_app', 'completed', $c], [(int) $sale->total_pence, $sale->payment_method, $sale->status, (int) $sale->ra_customer_id]);
        $this->assertSame(1, DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->where('ra_product_id', $p)->where('quantity', 2)->count());
        $this->assertSame(10498, (int) DB::table('ra_payments')->where('ra_sale_id', $sale->id)->value('amount_pence'));
        $this->assertSame(0, DB::table('ra_stock_movements')->count());

        $this->assertSame(['orders_in' => 0, 'orders_cancelled' => 0], $sync->orders($this->spt, $branch));
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(['orders_in' => 0, 'orders_cancelled' => 1], $sync->orders($this->spt, $branch));
        $this->assertSame('spt_cancelled', DB::table('ra_sales')->value('status'));
    }

    public function test_price_grid_follows_spt_brand_then_device_adds_parts_and_fills_empty_till_prices(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Main', 'is_active' => true] + $now);
        $phone = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Phone'] + $now);
        $tablet = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'Tablet'] + $now);
        $b1 = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $this->spt, 'device_type_id' => $phone, 'name' => 'Apple'] + $now);
        $b2 = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $this->spt, 'device_type_id' => $tablet, 'name' => 'Apple'] + $now);
        $s1 = DB::table('ra_device_series')->insertGetId(['ra_shop_id' => $this->spt, 'device_brand_id' => $b1, 'name' => 'iPhone']);
        $s2 = DB::table('ra_device_series')->insertGetId(['ra_shop_id' => $this->spt, 'device_brand_id' => $b2, 'name' => 'iPad']);
        $m1 = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->spt, 'device_type_id' => $phone, 'device_brand_id' => $b1, 'series_id' => $s1, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => 'iPhone 15', 'active' => 1] + $now);
        DB::table('ra_catalog_devices')->insert(['ra_shop_id' => $this->spt, 'device_type_id' => $tablet, 'device_brand_id' => $b2, 'series_id' => $s2, 'device_type' => 'Tablet', 'brand' => 'Apple', 'model' => 'iPad Air 5', 'active' => 1] + $now);
        $list = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $this->spt, 'name' => 'RETAIL', 'basis' => 'retail', 'adjust_bps' => 0, 'rounding' => 'none', 'active' => true] + $now);

        $this->actingAs($this->owner)->get(route('ra.price-grid', ['brand' => 'apple', 'device' => 'iphone']))->assertOk()->assertSee('iPhone 15')->assertDontSee('iPad Air 5');
        $this->actingAs($this->owner)->get(route('ra.price-grid', ['brand' => 'apple', 'device' => 'ipad']))->assertOk()->assertSee('iPad Air 5')->assertDontSee('iPhone 15');

        // Add a part: POS only (no SPT call), stock goes in through a stock movement, a duplicate SKU is refused.
        Http::fake(['*' => Http::response([], 500)]);
        $this->actingAs($this->owner)->post(route('ra.price-grid.add'), ['device_id' => $m1, 'part' => 'Battery', 'sku' => 'SMP-BAT-15', 'category' => 'Parts', 'price' => '', 'stock' => 3])->assertRedirect()->assertSessionHas('message');
        $new = DB::table('ra_products')->where('ra_shop_id', $this->spt)->where('sku', 'SMP-BAT-15')->first();
        $this->assertSame(['iPhone 15 Battery', 0], [$new->name, (int) $new->price_pence]);
        $this->assertSame($m1, (int) DB::table('ra_catalog_product_details')->where('product_id', $new->id)->value('device_id'));
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_product_id', $new->id)->where('ra_branch_id', $branch)->value('quantity'));
        Http::assertNothingSent();
        $this->actingAs($this->owner)->post(route('ra.price-grid.add'), ['device_id' => $m1, 'part' => 'Battery', 'sku' => 'smp-bat-15', 'category' => 'Parts'])->assertSessionHas('error');
        $this->actingAs($this->otherOwner)->post(route('ra.price-grid.add'), ['device_id' => $m1, 'part' => 'X', 'sku' => 'O-1', 'category' => 'Parts'])->assertNotFound();

        // Empty filter and fill from a list: only £0.00 till prices that have a list price change.
        $this->actingAs($this->owner)->get(route('ra.price-grid', ['brand' => 'apple', 'device' => 'iphone', 'empty' => 1]))->assertOk()->assertSee('iPhone 15')->assertSee('have a £0.00 till price', false);
        $priced = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->spt, 'sku' => 'SMP-OK', 'name' => 'iPhone 15 Screen', 'category' => 'Display', 'price_pence' => 8000] + $now);
        DB::table('ra_price_list_items')->insert([['ra_shop_id' => $this->spt, 'price_list_id' => $list, 'ra_product_id' => $new->id, 'price_pence' => 2500] + $now, ['ra_shop_id' => $this->spt, 'price_list_id' => $list, 'ra_product_id' => $priced, 'price_pence' => 1] + $now]);
        $this->actingAs($this->manager())->post(route('ra.price-grid.fill'), ['list_id' => $list, 'confirm' => 1])->assertForbidden();
        $this->actingAs($this->owner)->post(route('ra.price-grid.fill'), ['list_id' => $list])->assertSessionHasErrors('confirm');
        $this->actingAs($this->owner)->post(route('ra.price-grid.fill'), ['list_id' => $list, 'confirm' => 1])->assertStatus(302)->assertSessionHasNoErrors()->assertSessionHas('message');
        $this->assertSame([2500, 8000], [(int) DB::table('ra_products')->where('id', $new->id)->value('price_pence'), (int) DB::table('ra_products')->where('id', $priced)->value('price_pence')]);
    }

    private function manager(): User
    {
        return User::query()->forceCreate(['name' => 'sptmanager', 'email' => 'sptmanager@example.test', 'password' => bcrypt('x'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->spt]);
    }
}
