<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\RaMobileDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** The full phone app: each login gets its own shop's app, and the Old dashboard works from the phone. Made-up records only. */
class RaMobileDeskTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/staff';
    private User $test; private User $real; private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->test, $this->real, $this->other] = [$this->person('test'), $this->person('real'), $this->person('other')];
        config(['ra_mobile_staff.enabled' => true, 'ra_mobile_staff.full_app' => true, 'ra_mobile_staff.full_app_practice_only' => false, 'ra_spt.enabled' => true, 'ra_spt.writes_enabled' => false, 'ra_spt.cache_seconds' => 60, 'ra_spt.mask_contacts' => true,
            'ra_spt.shop_ids' => [$this->real->ra_shop_id], 'ra_spt.sample_shop_ids' => [$this->test->ra_shop_id], 'ra_spt.base_url' => 'https://desk.example.test/api', 'ra_spt.token' => 'synthetic', 'ra_spt.admin_email' => null]);
    }

    private function person(string $n, string $role = 'owner', ?int $shop = null): User
    {
        $shop ??= (int) RaShop::create(['name' => "Sample $n", 'slug' => "desk-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n-$role@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    /** A signed-in phone, made directly: signing in itself is covered by RaMobileStaffApiTest. */
    private function phone(User $u): self
    {
        $token = 'ramob_'.Str::random(48);
        DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'token_hash' => hash('sha256', $token), 'credential_stamp' => \App\Services\RaMobileStaff::stamp($u->fresh()),
            'device_name' => 'Test phone', 'platform' => 'android', 'expires_at' => now()->addDay(), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_off_until_switched_on_and_needs_a_signed_in_phone(): void
    {
        $this->getJson(self::API.'/setup')->assertUnauthorized();
        $this->getJson(self::API.'/desk')->assertUnauthorized();
        config(['ra_mobile_staff.full_app' => false]);
        $phone = $this->phone($this->test);
        foreach (['/setup', '/desk', '/desk/prices', '/desk/people', '/desk/list/brands'] as $p) $phone->getJson(self::API.$p)->assertNotFound();
        $phone->postJson(self::API.'/desk/do/broadcast', ['title' => 'Sample', 'message' => 'Sample message here', 'confirm' => true])->assertNotFound();
    }

    public function test_practice_only_keeps_a_real_dashboard_off_the_phone(): void
    {
        $this->assertTrue((require config_path('ra_mobile_staff.php'))['full_app_practice_only']);
        config(['ra_mobile_staff.full_app_practice_only' => true, 'ra_spt.writes_enabled' => true]);
        $this->phone($this->test)->getJson(self::API.'/setup')->assertOk()->assertJsonPath('desk.practice', true);
        $this->phone($this->test)->getJson(self::API.'/desk')->assertOk();
        $this->phone($this->real)->getJson(self::API.'/setup')->assertOk()->assertJsonPath('desk', null)->assertJsonPath('kind.dash', false);
        foreach (['/desk', '/desk/prices', '/desk/people', '/desk/list/brands'] as $p) $this->phone($this->real)->getJson(self::API.$p)->assertNotFound();
        $this->phone($this->real)->postJson(self::API.'/desk/do/device-approve/'.str_repeat('a', 24))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_a_look_only_shop_sees_its_own_dashboard_and_can_change_nothing_from_a_phone(): void
    {
        $this->assertSame('0', (require config_path('ra_mobile_staff.php'))['read_only_shops']);
        // Changes are on for the web, and the test shop may change its practice copy: neither opens the real shop's phone.
        config(['ra_mobile_staff.full_app_practice_only' => true, 'ra_mobile_staff.read_only_shops' => (string) $this->real->ra_shop_id, 'ra_mobile_staff.offline_sales' => true, 'ra_spt.writes_enabled' => true]);
        $order = ['_id' => str_repeat('a', 24), 'orderId' => 'X-1', 'user' => ['_id' => str_repeat('b', 24), 'name' => 'Sample'], 'createdAt' => now()->toIso8601String(), 'total' => 10, 'items' => [], 'paymentStatus' => 'paid', 'orderStatus' => 'pending'];
        Http::fake(fn ($q) => Http::response(str_ends_with($q->url(), '/orders') ? [$order] : ['data' => []]));
        $b = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->real->ra_shop_id, 'name' => 'Main', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $setup = $this->phone($this->real)->getJson(self::API.'/setup')->assertOk()->json();
        $this->assertSame(['Sample real (look only)', true, false, true], [$setup['shop'], $setup['kind']['dash'], $setup['desk']['practice'], $setup['desk']['changes']]); // the steps can be clicked through
        $this->phone($this->real)->getJson(self::API.'/desk')->assertOk()->assertJsonPath('orders.0.id', 'X-1');

        // Every address of the phone app that isn't a plain read is refused, except signing in or out and choosing a branch.
        $may = ['api/v1/staff/auth/login', 'api/v1/staff/auth/mfa', 'api/v1/staff/auth/skip', 'api/v1/staff/auth/logout', 'api/v1/staff/context/branch', 'api/v1/staff/web-pass', 'api/v1/staff/sessions/{id}/revoke'];
        $tried = 0;
        foreach (app('router')->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/v1/staff/') || in_array('GET', $route->methods(), true) || in_array($route->uri(), $may, true)) continue;
            foreach (str_contains($route->uri(), '{action}') ? ['order-status', 'device-approve', 'verify-approve', 'price-set', 'broadcast', 'customer-status', 'ticket-reply'] : [''] as $do) {
                $url = '/'.strtr($route->uri(), ['{action}' => $do, '{job}' => 'sale-save', '{id?}' => $order['_id'], '{id}' => '1']);
                $this->phone($this->real)->json($route->methods()[0], $url, ['status' => 'processing', 'confirm' => '1'])->assertForbidden()->assertJsonPath('error', 'look_only');
                $tried++;
            }
        }
        $this->assertGreaterThan(18, $tried);
        Http::assertNotSent(fn ($q) => $q->method() !== 'GET');
        $this->assertSame(0, DB::table('ra_audit_logs')->where('ra_shop_id', $this->real->ra_shop_id)->where('action', 'like', 'spt.%')->count());

        $this->phone($this->real)->postJson(self::API.'/context/branch', ['branch_id' => $b])->assertOk()->assertJsonPath('app.sales', false)->assertJsonPath('app.card_payments', false);
        // Another shop, and the practice copy, are as before.
        $this->phone($this->other)->getJson(self::API.'/setup')->assertOk()->assertJsonPath('desk', null)->assertJsonPath('shop', 'Sample other');
        $this->phone($this->test)->getJson(self::API.'/setup')->assertOk()->assertJsonPath('desk.changes', true)->assertJsonPath('desk.practice', true);
        $this->phone($this->test)->postJson(self::API.'/desk/do/device-approve/'.$this->phone($this->test)->getJson(self::API.'/desk')->json('logins.0.id'))->assertOk();
    }

    public function test_each_login_gets_its_own_shops_app(): void
    {
        $mine = $this->phone($this->test)->getJson(self::API.'/setup')->assertOk()->json();
        $this->assertSame(['Sample test', true, true, true], [$mine['shop'], $mine['kind']['dash'], $mine['desk']['practice'], $mine['desk']['changes']]);
        $real = $this->phone($this->real)->getJson(self::API.'/setup')->assertOk()->json();
        $this->assertSame([true, false, false], [$real['kind']['dash'], $real['desk']['practice'], $real['desk']['changes']]);
        $other = $this->phone($this->other)->getJson(self::API.'/setup')->assertOk()->json();
        $this->assertSame([false, null], [$other['kind']['dash'], $other['desk']]);
        foreach (['/desk', '/desk/prices', '/desk/people', '/desk/list/orders', '/desk/list/brands'] as $p) $this->phone($this->other)->getJson(self::API.$p)->assertNotFound();
        $this->phone($this->other)->postJson(self::API.'/desk/do/device-approve/'.str_repeat('a', 24))->assertNotFound();
        // Counter staff of the same shop get the everyday app, not the dashboard.
        $till = $this->person('till', 'cashier', (int) $this->test->ra_shop_id);
        $this->phone($till)->getJson(self::API.'/setup')->assertOk()->assertJsonPath('desk', null);
        $this->phone($till)->getJson(self::API.'/desk')->assertForbidden();
        $this->phone($till)->postJson(self::API.'/desk/do/broadcast', ['title' => 'Sample', 'message' => 'Sample message here', 'confirm' => true])->assertForbidden();
        $this->phone($this->person('boss', 'manager', (int) $this->test->ra_shop_id))->getJson(self::API.'/desk')->assertOk();
        Http::assertNothingSent();
    }

    public function test_orders_approvals_tickets_and_prices_work_from_the_phone(): void
    {
        $get = fn (string $p = '') => $this->phone($this->test)->getJson(self::API.'/desk'.$p)->assertOk()->json();
        $do = fn (string $a, ?string $id, array $in = []) => $this->phone($this->test)->postJson(self::API."/desk/do/$a".($id ? "/$id" : ''), $in);
        $d = $get();
        $this->assertSame(['SAMPLE-2', 'Pending', 'Paid', 192, 7], [$d['orders'][0]['id'], $d['orders'][0]['st'], $d['orders'][0]['pay'], (int) $d['orders'][0]['total'], (int) $d['orders'][0]['rest']]);
        $this->assertSame([3, 1, true], [count($d['verify']), count($d['logins']), $d['tickets'][0]['wait']]);
        $this->assertStringNotContainsString('buyer@example.test', json_encode($d)); // contact details stay partly hidden
        $this->assertSame(['Week', 'Month', 'Year'], array_keys($d['figures']));

        // An order moves on; cancelling needs a yes first.
        $key = $d['orders'][0]['key'];
        $do('order-status', $key, ['status' => 'processing'])->assertOk();
        $do('order-status', $key, ['status' => 'cancelled'])->assertStatus(409)->assertJsonPath('error', 'confirm');
        $this->assertSame('Processing', $get()['orders'][0]['st']);
        $do('order-status', $key, ['status' => 'cancelled', 'confirm' => true])->assertOk();
        $this->assertSame('Cancelled', $get()['orders'][0]['st']);
        $do('order-status', $key, ['status' => 'lost'])->assertStatus(422);

        // A new shop is approved with a price list, a new device is let in.
        $do('verify-approve', $d['verify'][0]['id'])->assertStatus(422);
        $do('verify-approve', $d['verify'][0]['id'], ['price_list_id' => $d['lists'][1]['id']])->assertOk();
        $do('device-reject', $d['logins'][0]['id'])->assertStatus(409);
        $do('device-approve', $d['logins'][0]['id'])->assertOk();
        $after = $get();
        $this->assertSame(['Accepted', $d['lists'][1]['id'], 'Approved'], [$after['verify'][0]['st'], $after['verify'][0]['list'], $after['logins'][0]['st']]);

        $do('ticket-reply', $d['tickets'][0]['key'], ['body' => 'Yes, we will add them.'])->assertOk();
        $this->assertSame(['you', 'Yes, we will add them.'], array_slice($get('/tickets/'.$d['tickets'][0]['key'])['talk'][1], 0, 2));
        $this->assertFalse($get()['tickets'][0]['wait']);

        // A price: shown per part, list and channel. An App price reaches customers, so it needs a yes; an old page can't write over a newer price.
        $p = $get('/prices');
        $this->assertSame(['Apple', 'Samsung'], array_column($p['brands'], 'n'));
        $this->assertSame(['iPhone 15', 'iPhone 14', 'iPhone 13'], array_column($p['models'], 'n'));
        $part = $p['models'][0]['parts'][0]; $list = $p['lists'][0]['id'];
        $this->assertSame('OLED screen', $part['n']);
        $was = (string) $part['p'][$list]['web'];
        $set = ['price_list_id' => $list, 'channel' => 'web', 'price' => '31.50', 'was' => $was];
        $do('price-set', $part['id'], $set)->assertOk();
        $do('price-set', $part['id'], ['price' => '12.00'] + $set)->assertStatus(422);
        $do('price-set', $part['id'], ['channel' => 'app'] + $set)->assertStatus(409);
        $this->assertEquals(31.5, $get('/prices')['models'][0]['parts'][0]['p'][$list]['web']);
        $this->assertSame(['iPhone 15 OLED screen', '£31.50'], [$get()['changes'][0]['n'], $get()['changes'][0]['now']]);
        $this->assertSame(['Galaxy S23', 'Galaxy S22'], array_column($get('/prices?brand='.$p['brands'][1]['id'])['models'], 'n'));

        $who = $get('/people')['people'][0];
        $do('customer-discount', $who['id'], ['type' => 'percentage', 'value' => '5'])->assertOk();
        $this->assertSame('5% off', $get('/people')['people'][0]['off']);
        $do('customer-status', $who['id'], ['active' => false])->assertStatus(409);
        foreach (RaMobileDesk::LISTS as $page) $get('/list/'.$page);
        // Removing things is not offered on the phone.
        $do('product-delete', $part['id'], ['confirm' => true])->assertNotFound();
        $this->assertSame(1, DB::table('ra_audit_logs')->where('ra_shop_id', $this->test->ra_shop_id)->where('actor_id', $this->test->id)->where('action', 'spt.price-set')->count());
        Http::assertNothingSent();
    }

    public function test_the_real_dashboard_is_read_only_until_the_second_switch_and_hides_faults(): void
    {
        $order = ['_id' => str_repeat('a', 24), 'orderId' => 'X-1', 'user' => ['_id' => str_repeat('b', 24), 'name' => 'Sample'], 'createdAt' => now()->toIso8601String(), 'total' => 10, 'items' => [], 'paymentStatus' => 'paid', 'orderStatus' => 'pending'];
        $up = true;
        Http::fake(function ($q) use (&$up, $order) {
            if (!$up) return Http::response(['secret' => 'inner detail'], 500);
            return Http::response(str_ends_with($q->url(), '/orders') ? [$order] : ['data' => []]);
        });
        $this->phone($this->real)->getJson(self::API.'/desk')->assertOk()->assertJsonPath('orders.0.id', 'X-1');
        $send = fn () => $this->phone($this->real)->postJson(self::API.'/desk/do/order-status/'.$order['_id'], ['status' => 'processing', 'user_id' => str_repeat('c', 24)]);
        $send()->assertForbidden()->assertJsonPath('error', 'changes_off');
        Http::assertNotSent(fn ($q) => $q->method() !== 'GET');
        config(['ra_spt.writes_enabled' => true]);
        $send()->assertOk();
        Http::assertSent(fn ($q) => $q->method() === 'PUT' && $q['userId'] === str_repeat('b', 24)); // the order's own customer, not what the phone says
        $up = false;
        $this->assertStringNotContainsString('inner detail', $this->phone($this->real)->getJson(self::API.'/desk')->assertStatus(503)->getContent());
        config(['ra_spt.base_url' => null]);
        $this->phone($this->real)->getJson(self::API.'/desk')->assertStatus(503)->assertJsonPath('error', 'not_connected');
    }

    public function test_a_busy_shop_can_still_sign_in_but_guessing_is_still_limited(): void
    {
        for ($i = 0; $i < 15; $i++) $this->phone($this->test)->getJson(self::API.'/home');
        $try = fn () => $this->postJson(self::API.'/auth/login', ['email' => 'nobody@example.test', 'password' => 'wrong', 'device_name' => 'p', 'platform' => 'android']);
        for ($i = 0; $i < 10; $i++) $try()->assertUnauthorized();
        $try()->assertStatus(429);
    }

    public function test_figures_compare_with_the_same_time_before(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-16 12:00', 'Europe/London'));
        $o = fn (string $at, float $t, array $x = []) => $x + ['createdAt' => $at, 'total' => $t, 'paymentStatus' => 'paid', 'orderStatus' => 'Delivered', 'items' => [['name' => 'Sample', 'quantity' => 2]]];
        $f = RaMobileDesk::figures([$o('2026-12-15T10:00:00Z', 150), $o('2026-12-08T10:00:00Z', 100), $o('2026-12-11T10:00:00Z', 999), $o('2026-12-15T11:00:00Z', 5, ['paymentStatus' => 'pending']), $o('2026-12-15T11:00:00Z', 5, ['orderStatus' => 'cancelled'])], []);
        $this->assertSame(['£150.00', 'up 50%', 1, 2], [$f['Week']['revenue'], $f['Week']['change'], $f['Week']['orders'], $f['Week']['sold']]);
        $this->assertSame([['Mon', 0, '£0.00'], ['Tue', 100, '£150.00'], ['Wed', 0, '£0.00']], $f['Week']['bars']);
        $this->assertSame('£1,249.00', $f['Month']['revenue']);
    }

    public function test_a_card_is_not_charged_for_a_basket_the_till_would_refuse(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()]; $shop = (int) $this->other->ra_shop_id;
        $b = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Main', 'is_active' => true] + $now);
        $p = fn (string $n, bool $tracked) => DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $n, 'name' => $n, 'price_pence' => 1000, 'vat_bps' => 2000, 'serialized' => $tracked, 'is_active' => true] + $now);
        [$case, $phone] = [$p('Case', false), $p('Phone', true)];
        foreach ([$case, $phone] as $id) DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $b, 'ra_product_id' => $id, 'quantity' => 1] + $now);
        DB::table('ra_serial_units')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $b, 'ra_product_id' => $phone, 'serial' => '350000000000001', 'status' => 'in_stock'] + $now);
        $why = fn (array $items, int $amount) => app(\App\Services\RaMobileStaffPilot::class)->cannotSell($this->other, $b, $items, $amount);
        $this->assertNull($why([['product_id' => $case, 'quantity' => 1], ['product_id' => $phone, 'quantity' => 1, 'serial' => '350000000000001']], 2000));
        $this->assertStringContainsString('IMEI', $why([['product_id' => $phone, 'quantity' => 1]], 1000));
        $this->assertStringContainsString('not in stock', $why([['product_id' => $phone, 'quantity' => 1, 'serial' => '350000000000002']], 1000));
        $this->assertStringContainsString('Only 1', $why([['product_id' => $case, 'quantity' => 2]], 2000));
        $this->assertStringContainsString('price', $why([['product_id' => $case, 'quantity' => 1]], 900));
        $this->assertStringContainsString('no longer', app(\App\Services\RaMobileStaffPilot::class)->cannotSell($this->test, $b, [['product_id' => $case, 'quantity' => 1]], 1000)); // another shop's product
    }
}
