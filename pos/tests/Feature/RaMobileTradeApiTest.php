<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Trade buyer apps (17 Dec 2026) and the staging-locked Staff APK sign-in. Synthetic data only. */
class RaMobileTradeApiTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    private RaShop $trader; private RaShop $other; private RaShop $shop; private RaShop $rivalShop;
    private User $buyer; private User $cashier; private User $rivalBuyer;
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_mobile_staff.enabled' => true, 'ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true]);
        $this->trader = $this->makeShop('Sample Parts Trader', 'trade');
        $this->other = $this->makeShop('Second Sample Trader', 'both');
        $this->shop = $this->makeShop('Sample Corner Repairs', 'retail');
        $this->rivalShop = $this->makeShop('Rival Invited Shop', 'retail');
        $this->buyer = $this->user('manager', $this->shop->id);
        $this->cashier = $this->user('cashier', $this->shop->id);
        $this->rivalBuyer = $this->user('owner', $this->rivalShop->id);
        DB::table('ra_trade_shop_links')->insert([
            ['trader_shop_id' => $this->trader->id, 'ra_shop_id' => $this->shop->id, 'pos_enabled' => true, 'offer_parts' => true, 'offer_accessories' => true, 'offer_devices' => false, 'created_at' => now(), 'updated_at' => now()],
            ['trader_shop_id' => $this->other->id, 'ra_shop_id' => $this->shop->id, 'pos_enabled' => true, 'offer_parts' => false, 'offer_accessories' => false, 'offer_devices' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $branch = RaBranch::create(['ra_shop_id' => $this->trader->id, 'name' => 'Warehouse', 'is_active' => true]);
        $this->p['screen'] = $this->product($this->trader->id, 'SCR-1', 'Sample Screen', 'Parts', 5000, 3000, $branch->id, 4);
        $this->p['case'] = $this->product($this->trader->id, 'CASE-1', 'Sample Case', 'Accessories', 1500, null, $branch->id, 0);
        $this->p['phone'] = $this->product($this->trader->id, 'PH-1', 'Sample Phone', null, 30000, 25000, $branch->id, 1, ['serialized' => true]);
        $this->p['other'] = $this->product($this->other->id, 'OPH-1', 'Other Sample Phone', null, 20000, 18000, null, 0, ['serialized' => true]);
    }

    private function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    private function user(string $role, int $shop, bool $mfa = true, ?string $email = null): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => $email ?? $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        if ($mfa) $u->forceFill(['mfa_secret' => self::SECRET, 'mfa_enabled_at' => now(), 'mfa_recovery_codes' => []])->save();
        return $u;
    }

    private function product(int $shop, string $sku, string $name, ?string $category, int $price, ?int $trade, ?int $branch, int $qty, array $extra = []): int
    {
        $id = DB::table('ra_products')->insertGetId($extra + ['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'category' => $category, 'price_pence' => $price,
            'trade_price_pence' => $trade, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        if ($branch) DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    private function code(): string
    {
        $this->travel(31)->seconds();
        $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = '';
        foreach (str_split(self::SECRET) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), str_split($bits, 8)));
        $h = hash_hmac('sha1', pack('J', intdiv(now()->timestamp, 30)), $key, true);
        $o = ord($h[19]) & 15;
        return str_pad((string) (((ord($h[$o]) & 0x7f) << 24 | ord($h[$o + 1]) << 16 | ord($h[$o + 2]) << 8 | ord($h[$o + 3])) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function signIn(User $u): string
    {
        $challenge = $this->postJson('/api/v1/staff/auth/login', ['email' => $u->email, 'password' => 'test-password-123456', 'device_name' => 'Test phone', 'platform' => 'ios'])
            ->assertOk()->json('challenge_token');
        return $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $challenge, 'code' => $this->code()])->assertOk()->json('token');
    }

    private function api(string $token)
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_off_unless_trade_buying_and_the_staff_api_are_on(): void
    {
        $token = $this->signIn($this->buyer);
        config(['ra_trade_invites.buying' => false]);
        $this->api($token)->getJson('/api/v1/staff/trade/suppliers')->assertNotFound();
        config(['ra_trade_invites.buying' => true, 'ra_mobile_staff.enabled' => false]);
        $this->api($token)->getJson('/api/v1/staff/trade/suppliers')->assertNotFound();
        config(['ra_mobile_staff.enabled' => true]);
        $this->flushHeaders();
        $this->getJson('/api/v1/staff/trade/suppliers')->assertStatus(401);
    }

    public function test_only_managers_of_an_invited_shop_can_buy(): void
    {
        $this->api($this->signIn($this->cashier))->getJson('/api/v1/staff/trade/suppliers')->assertStatus(403)->assertJsonPath('error', 'not_allowed');
        $this->api($this->signIn($this->rivalBuyer))->getJson('/api/v1/staff/trade/suppliers')->assertStatus(403)->assertJsonPath('error', 'no_supplier');
        $this->api($this->signIn($this->buyer))->getJson('/api/v1/staff/trade/suppliers')->assertOk()
            ->assertJsonCount(2, 'suppliers')->assertJsonPath('suppliers.0.name', 'Sample Parts Trader');
    }

    public function test_catalogue_is_supplier_labelled_with_only_offered_lines_at_trade_price(): void
    {
        $token = $this->signIn($this->buyer);
        $items = $this->api($token)->getJson('/api/v1/staff/trade/catalogue?supplier='.$this->trader->id)->assertOk()
            ->assertJsonPath('supplier.name', 'Sample Parts Trader')->json('items');
        $this->assertEqualsCanonicalizing(['SCR-1', 'CASE-1'], array_column($items, 'sku'));
        $this->assertSame(3000, collect($items)->firstWhere('sku', 'SCR-1')['unit_pence']);
        $this->assertSame(['OPH-1'], array_column($this->api($token)->getJson('/api/v1/staff/trade/catalogue?supplier='.$this->other->id)->json('items'), 'sku'));
        // A supplier that does not sell to this shop (the standalone app's fixed supplier, say) gets nothing.
        $this->api($token)->getJson('/api/v1/staff/trade/catalogue?supplier='.$this->rivalShop->id)->assertNotFound();
    }

    public function test_one_supplier_per_order_retries_return_the_first_order_and_no_stock_moves(): void
    {
        $token = $this->signIn($this->buyer);
        $key = Str::random(32);
        $body = ['supplier' => $this->trader->id, 'request_key' => $key, 'qty' => [$this->p['screen'] => 2]];
        $first = $this->api($token)->postJson('/api/v1/staff/trade/orders', $body)->assertCreated()
            ->assertJsonPath('order.supplier.name', 'Sample Parts Trader')->assertJsonPath('order.total_pence', 6000)->json('order.id');
        $again = $this->api($token)->postJson('/api/v1/staff/trade/orders', $body)->assertCreated()->json('order.id');
        $this->assertSame($first, $again);
        $this->assertSame(1, DB::table('ra_trade_orders')->count());
        $this->assertSame(4, (int) DB::table('ra_stocks')->where('ra_product_id', $this->p['screen'])->value('quantity'));
        // An item from another supplier cannot ride along on this supplier's order.
        $this->api($token)->postJson('/api/v1/staff/trade/orders', ['supplier' => $this->trader->id, 'request_key' => Str::random(32), 'qty' => [$this->p['other'] => 1]])
            ->assertStatus(422);
        $this->api($token)->postJson('/api/v1/staff/trade/orders', ['supplier' => $this->rivalShop->id, 'request_key' => Str::random(32), 'qty' => [$this->p['screen'] => 1]])
            ->assertNotFound();
    }

    public function test_orders_list_and_cancel_are_scoped_to_the_buyer(): void
    {
        $token = $this->signIn($this->buyer);
        $id = $this->api($token)->postJson('/api/v1/staff/trade/orders', ['supplier' => $this->trader->id, 'request_key' => Str::random(32), 'qty' => [$this->p['case'] => 3]])->json('order.id');
        $this->api($token)->getJson('/api/v1/staff/trade/orders')->assertOk()->assertJsonCount(1, 'orders')->assertJsonPath('orders.0.status', 'requested');
        $this->api($token)->getJson('/api/v1/staff/trade/orders?supplier='.$this->other->id)->assertOk()->assertJsonCount(0, 'orders');
        DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $this->trader->id, 'ra_shop_id' => $this->rivalShop->id, 'pos_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->api($this->signIn($this->rivalBuyer))->postJson('/api/v1/staff/trade/orders/'.$id.'/cancel')->assertNotFound();
        $this->api($token)->postJson('/api/v1/staff/trade/orders/'.$id.'/cancel')->assertOk()->assertJsonPath('order.status', 'cancelled');
    }

    public function test_staging_password_only_sign_in_is_for_the_fixture_account_on_staging_only(): void
    {
        $fixture = $this->user('cashier', $this->shop->id, false, 'staging-fixture@example.test');
        $login = fn () => $this->postJson('/api/v1/staff/auth/login', ['email' => $fixture->email, 'password' => 'test-password-123456', 'device_name' => 'Staging phone', 'platform' => 'android']);
        // Not listed: two-step still needed.
        config(['ra_mobile_staff.staging_password_only' => '']);
        $this->app['env'] = 'staging';
        $login()->assertStatus(403)->assertJsonPath('error', 'mfa_setup_required');
        // Listed, but not on staging: refused.
        config(['ra_mobile_staff.staging_password_only' => strtoupper($fixture->email)]);
        foreach (['production', 'local', 'testing'] as $env) {
            $this->app['env'] = $env;
            $login()->assertStatus(403)->assertJsonPath('error', 'mfa_setup_required');
        }
        // Listed and on staging: a session without a code, recorded as such.
        $this->app['env'] = 'staging';
        $token = $login()->assertOk()->json('token');
        $this->assertNotNull($token);
        $this->api($token)->getJson('/api/v1/staff/context')->assertOk()->assertJsonPath('user.mfa', false);
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'mobile.signed_in')->where('details', 'like', '%staging_password_only%')->exists());
        // A wrong password still fails, and any other account still needs its code.
        $this->flushHeaders();
        $this->postJson('/api/v1/staff/auth/login', ['email' => $fixture->email, 'password' => 'wrong-password', 'device_name' => 'p', 'platform' => 'android'])->assertStatus(401);
        $this->postJson('/api/v1/staff/auth/login', ['email' => $this->buyer->email, 'password' => 'test-password-123456', 'device_name' => 'p', 'platform' => 'android'])
            ->assertOk()->assertJsonPath('mfa_required', true);
        // Once the fixture turns the authenticator back on, the code is needed again.
        $fixture->forceFill(['mfa_secret' => self::SECRET, 'mfa_enabled_at' => now()])->save();
        $login()->assertOk()->assertJsonPath('mfa_required', true);
        $this->app['env'] = 'testing';
    }
}
