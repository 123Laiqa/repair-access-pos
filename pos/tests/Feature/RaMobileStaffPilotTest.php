<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaPrivacyLock;
use App\Services\RaTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** POS staff mobile pilot screens (Q-MOB-1 to 3): home, repairs, status change, stock. Synthetic data only. */
class RaMobileStaffPilotTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    private RaShop $shop; private RaBranch $front; private RaBranch $back; private RaBranch $store;
    private User $owner; private User $cashier; private User $tech; private User $noMfa;
    private int $step = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_mobile_staff.enabled' => true]);
        $this->shop = RaShop::create(['name' => 'Mobile Shop', 'slug' => 'mobile-shop', 'contact_email' => 'm@example.test', 'status' => 'approved']);
        $this->front = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Front', 'is_active' => true]);
        $this->back = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Back', 'is_active' => true]);
        $this->store = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Store', 'is_active' => true]);
        DB::table('ra_branches')->where('id', $this->store->id)->update(['is_warehouse' => true]);
        $this->owner = $this->user('m-owner@example.test', 'owner');
        $this->cashier = $this->user('m-cash@example.test', 'cashier', [$this->front]);
        $this->tech = $this->user('m-tech@example.test', 'technician', [$this->front, $this->back]);
        $this->noMfa = $this->user('m-nomfa@example.test', 'cashier', [$this->front], false);
    }

    private function user(string $email, string $role, array $branches = [], bool $mfa = true): User
    {
        $u = User::create(['name' => strtok($email, '@'), 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
        if ($mfa) $u->forceFill(['mfa_secret' => self::SECRET, 'mfa_enabled_at' => now(), 'mfa_recovery_codes' => [hash('sha256', 'ABCDE-12345')]])->save();
        foreach ($branches as $b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $b->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function code(): string
    {
        // Each sign-in in a test uses the next 30-second window, so a code is never reused.
        $this->travel(31)->seconds();
        $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = '';
        foreach (str_split(self::SECRET) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), str_split($bits, 8)));
        $h = hash_hmac('sha1', pack('J', intdiv(now()->timestamp, 30)), $key, true);
        $o = ord($h[19]) & 15;
        return str_pad((string) (((ord($h[$o]) & 0x7f) << 24 | ord($h[$o + 1]) << 16 | ord($h[$o + 2]) << 8 | ord($h[$o + 3])) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function signIn(User $u, string $platform = 'ios'): string
    {
        $challenge = $this->postJson('/api/v1/staff/auth/login', ['email' => $u->email, 'password' => 'test-password-123456', 'device_name' => 'Test phone', 'platform' => $platform])
            ->assertOk()->assertJsonPath('mfa_required', true)->json('challenge_token');
        return $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $challenge, 'code' => $this->code()])->assertOk()->json('token');
    }

    private function api(string $token)
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function repair(RaBranch $b, string $status, ?User $assignee = null, string $name = 'Sample Person'): int
    {
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => $name, 'phone' => '07000 000000', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $b->id, 'ra_customer_id' => $c, 'assigned_to' => $assignee?->id,
            'device_brand' => 'SampleBrand', 'device_model' => 'S'.rand(1, 99), 'fault' => 'Screen', 'quote_pence' => 4900, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function choose(string $token, RaBranch $b): void
    {
        $this->api($token)->postJson('/api/v1/staff/context/branch', ['branch_id' => $b->id])->assertOk();
    }

    public function test_pilot_screens_need_a_branch_and_the_flag(): void
    {
        $t = $this->signIn($this->tech); // two branches: no branch is chosen for them
        $this->api($t)->getJson('/api/v1/staff/home')->assertStatus(409)->assertJsonPath('error', 'choose_branch');
        $this->choose($t, $this->front);
        $this->api($t)->getJson('/api/v1/staff/home')->assertOk();
        config(['ra_mobile_staff.enabled' => false]);
        $this->api($t)->getJson('/api/v1/staff/home')->assertNotFound();
        $this->api('ramob_'.str_repeat('x', 48))->getJson('/api/v1/staff/repairs')->assertNotFound();
        config(['ra_mobile_staff.enabled' => true]);
        $this->api('ramob_'.str_repeat('x', 48))->getJson('/api/v1/staff/repairs')->assertUnauthorized();
    }

    public function test_home_shows_branch_figures_and_money_only_to_owners_and_managers(): void
    {
        $this->repair($this->front, 'pending'); $this->repair($this->front, 'ready'); $this->repair($this->back, 'pending');
        DB::table('ra_sales')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->front->id, 'user_id' => $this->cashier->id, 'subtotal_pence' => 1000, 'vat_pence' => 200,
            'total_pence' => 1200, 'paid_pence' => 1200, 'payment_method' => 'cash', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        $c = $this->signIn($this->cashier); $this->choose($c, $this->front);
        $home = $this->api($c)->getJson('/api/v1/staff/home')->assertOk()->json();
        $this->assertSame(['open' => 1, 'ready' => 1, 'waiting_parts' => 0, 'due_today' => 0], $home['repairs']);
        $this->assertSame(['count' => 1], $home['sales_today']);
        $o = $this->signIn($this->owner); $this->choose($o, $this->front);
        $this->api($o)->getJson('/api/v1/staff/home')->assertJsonPath('sales_today.total_pence', 1200);
        $t = $this->signIn($this->tech); $this->choose($t, $this->front);
        $this->api($t)->getJson('/api/v1/staff/home')->assertJsonMissingPath('sales_today')->assertJsonPath('repairs.open', 0);
    }

    public function test_repairs_are_branch_scoped_and_technicians_see_their_own(): void
    {
        $mine = $this->repair($this->front, 'in_progress', $this->tech, 'Alex Sample');
        $other = $this->repair($this->front, 'pending', null, 'Jo Sample');
        $back = $this->repair($this->back, 'pending', $this->tech);
        $c = $this->signIn($this->cashier); $this->choose($c, $this->front);
        $list = collect($this->api($c)->getJson('/api/v1/staff/repairs')->assertOk()->json('repairs'));
        $this->assertEqualsCanonicalizing([$mine, $other], $list->pluck('id')->all());
        $this->assertSame('Alex', $list->firstWhere('id', $mine)['customer'], 'first name only');
        $this->api($c)->getJson('/api/v1/staff/repairs/'.$back)->assertNotFound();
        $this->assertSame([$other], collect($this->api($c)->getJson('/api/v1/staff/repairs?q=Jo')->json('repairs'))->pluck('id')->all());
        $t = $this->signIn($this->tech); $this->choose($t, $this->front);
        $this->assertSame([$mine], collect($this->api($t)->getJson('/api/v1/staff/repairs')->json('repairs'))->pluck('id')->all());
        $this->api($t)->getJson('/api/v1/staff/repairs/'.$other)->assertNotFound();
        $this->api($t)->getJson('/api/v1/staff/repairs/'.$mine)->assertOk()->assertJsonPath('quote_pence', null);
        // Feature switched off for the shop: no repair screens.
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => 'retail-repairs'], ['enabled' => false]);
        $this->api($t)->getJson('/api/v1/staff/repairs')->assertForbidden()->assertJsonPath('error', 'feature_off');
    }

    public function test_status_change_reuses_the_web_rules_and_audit(): void
    {
        $id = $this->repair($this->front, 'pending', $this->tech);
        $other = $this->repair($this->front, 'pending');
        $t = $this->signIn($this->tech); $this->choose($t, $this->front);
        $r = $this->api($t)->postJson('/api/v1/staff/repairs/'.$id.'/status', ['status' => 'in_progress', 'note' => 'Opened up'])->assertOk();
        $r->assertJsonPath('status', 'in_progress')->assertJsonPath('events.0.note', 'Opened up');
        $this->assertSame('in_progress', DB::table('ra_repairs')->where('id', $id)->value('status'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'repair.status_changed')->where('actor_id', $this->tech->id)->exists());
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'mobile.repair_status')->exists());
        $this->api($t)->postJson('/api/v1/staff/repairs/'.$id.'/status', ['status' => 'in_progress'])->assertStatus(422);
        $this->api($t)->postJson('/api/v1/staff/repairs/'.$id.'/status', ['status' => 'collected'])->assertStatus(422); // handover stays on the web
        $this->api($t)->postJson('/api/v1/staff/repairs/'.$other.'/status', ['status' => 'ready'])->assertNotFound(); // not assigned
        $this->assertSame('pending', DB::table('ra_repairs')->where('id', $other)->value('status'));
        $c = $this->signIn($this->cashier); $this->choose($c, $this->front);
        $this->api($c)->postJson('/api/v1/staff/repairs/'.$other.'/status', ['status' => 'ready'])->assertOk();
    }

    public function test_stock_lookup_is_branch_scoped_and_hides_cost_from_staff(): void
    {
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CASE-1', 'barcode' => '5000000000017', 'name' => 'Sample Case', 'price_pence' => 1200, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert([['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->front->id, 'ra_product_id' => $p, 'quantity' => 4, 'created_at' => now(), 'updated_at' => now()],
            ['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->back->id, 'ra_product_id' => $p, 'quantity' => 9, 'created_at' => now(), 'updated_at' => now()]]);
        $otherShop = RaShop::create(['name' => 'Other', 'slug' => 'other-mob', 'contact_email' => 'x@example.test', 'status' => 'approved']);
        DB::table('ra_products')->insert(['ra_shop_id' => $otherShop->id, 'sku' => 'CASE-1', 'name' => 'Sample Case elsewhere', 'price_pence' => 1, 'cost_pence' => 1, 'vat_bps' => 0, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $c = $this->signIn($this->cashier); $this->choose($c, $this->front);
        $rows = $this->api($c)->getJson('/api/v1/staff/stock?q=case')->assertOk()->json('products');
        $this->assertCount(1, $rows);
        $this->assertSame(4, $rows[0]['branch_quantity']);
        $this->assertArrayNotHasKey('cost_pence', $rows[0]);
        $this->assertCount(1, $this->api($c)->getJson('/api/v1/staff/stock?q=5000000000017')->json('products'));
        $o = $this->signIn($this->owner); $this->choose($o, $this->back);
        $this->api($o)->getJson('/api/v1/staff/stock?q=CASE-1')->assertJsonPath('products.0.branch_quantity', 9)->assertJsonPath('products.0.cost_pence', 300);
    }

    public function test_damaged_stock_can_be_logged_and_listed_from_the_phone_when_the_shop_has_it_on(): void
    {
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'SCR-9', 'name' => 'Sample screen', 'price_pence' => 100, 'cost_pence' => 50, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->front->id, 'ra_product_id' => $p, 'quantity' => 4, 'created_at' => now(), 'updated_at' => now()]);
        $supplier = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Sample Parts Ltd', 'created_at' => now(), 'updated_at' => now()]);
        $token = $this->signIn($this->cashier);
        $body = ['product_id' => $p, 'quantity' => 1, 'kind' => 'faulty', 'source' => 'customer', 'supplier_id' => $supplier, 'request_key' => (string) \Illuminate\Support\Str::uuid()];
        $this->api($token)->getJson('/api/v1/staff/damaged-stock')->assertForbidden()->assertJsonPath('error', 'feature_off');
        $this->api($token)->postJson('/api/v1/staff/damaged-stock', $body)->assertForbidden();
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'damaged-stock', 'enabled' => 1]);

        $this->assertContains('damaged-stock', $this->api($token)->getJson('/api/v1/staff/context')->json('features'));
        $this->api($token)->postJson('/api/v1/staff/damaged-stock', $body)->assertCreated();
        $this->api($token)->postJson('/api/v1/staff/damaged-stock', $body)->assertCreated(); // sent again after a lost signal
        $this->api($token)->getJson('/api/v1/staff/damaged-stock?product_id='.$p)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.supplier', 'Sample Parts Ltd')
            ->assertJsonPath('suggested_supplier_id', $supplier)->assertJsonPath('can_remove_from_shelf', false);
        // The branch always comes from the phone's session, and a cashier can't take items off the shelf.
        $this->api($token)->postJson('/api/v1/staff/damaged-stock', ['branch_id' => $this->back->id, 'request_key' => (string) \Illuminate\Support\Str::uuid()] + $body)->assertCreated();
        $this->assertSame(0, DB::table('ra_damaged_stock')->where('ra_branch_id', $this->back->id)->count());
        $this->api($token)->postJson('/api/v1/staff/damaged-stock', ['source' => 'shelf', 'request_key' => (string) \Illuminate\Support\Str::uuid()] + $body)->assertStatus(422);
        $this->assertSame(4, (int) DB::table('ra_stocks')->where('ra_product_id', $p)->value('quantity'));
    }

    public function test_the_app_is_told_whether_the_till_takes_its_sales(): void
    {
        $t = $this->signIn($this->owner);
        $this->api($t)->getJson('/api/v1/staff/context')->assertOk()->assertJsonPath('app.sales', false);
        config(['ra_mobile_staff.offline_sales' => true]);
        $this->api($t)->getJson('/api/v1/staff/context')->assertOk()->assertJsonPath('app.sales', true);
    }
}
