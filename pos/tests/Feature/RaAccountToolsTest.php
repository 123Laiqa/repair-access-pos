<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaStaffCommissions;
use App\Services\Reports\RaShopReports;
use App\Services\Staff\RaAccountTools as A;
use App\Services\Staff\RaStaffRoles as Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Account menu, setup progress, own profile and commission, shop rules and named roles. Synthetic data only. */
class RaAccountToolsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner; private RaBranch $branch; private User $manager; private User $cashier; private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->shop, $this->owner, $this->branch] = $this->make('acc');
        $this->manager = $this->staff('manager'); $this->cashier = $this->staff('cashier'); $this->tech = $this->staff('technician');
        $this->on('account-tools', 'staff-roles', 'staff-commissions', 'shop-reports');
        $this->actingAs($this->owner);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function staff(string $role): User
    {
        $u = User::create(['name' => 'Acc '.$role, 'email' => "acc-$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function on(string ...$f): void
    {
        foreach ($f as $x) DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop, 'feature' => $x], ['enabled' => true]);
    }

    private function off(string $f): void
    {
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop)->where('feature', $f)->update(['enabled' => false]);
    }

    private function role(string $base, array $close, string $name = 'Saturday staff'): int
    {
        $open = array_values(array_diff(array_keys(array_filter(Roles::AREAS, fn ($a) => in_array($base, $a[2], true))), $close));
        $this->actingAs($this->owner)->post(route('ra.staff-roles.save'), ['name' => $name, 'base_role' => $base, 'open' => $open])->assertRedirect(route('ra.staff-roles'))->assertSessionHasNoErrors();
        return (int) DB::table('ra_staff_roles')->where('ra_shop_id', $this->shop)->where('name', $name)->value('id');
    }

    private function sale(int $user, array $lines, string $method = 'cash'): int
    {
        $total = array_sum(array_column($lines, 1));
        $id = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $user, 'subtotal_pence' => $total, 'vat_pence' => 0, 'total_pence' => $total, 'paid_pence' => $total, 'change_pence' => 0, 'status' => 'completed', 'payment_method' => $method, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($lines as [$product, $p]) DB::table('ra_sale_lines')->insert(['ra_sale_id' => $id, 'ra_product_id' => $product, 'product_name' => 'Sample item', 'sku' => DB::table('ra_products')->where('id', $product)->value('sku'), 'quantity' => 1, 'unit_pence' => $p, 'line_pence' => $p, 'vat_pence' => 0, 'vat_bps' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_payments')->insert(['ra_sale_id' => $id, 'method' => $method, 'amount_pence' => $total, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    private function product(string $sku, array $d = []): int
    {
        return DB::table('ra_products')->insertGetId($d + ['ra_shop_id' => $this->shop, 'sku' => $sku, 'name' => $sku, 'price_pence' => 1000, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_menu_ring_and_apps_show_only_when_on_and_follow_the_role(): void
    {
        $this->followingRedirects();
        $this->get(route('ra.pos'))->assertOk()->assertSee('Shop setup:', false)->assertSee('My profile')->assertSee('Transaction log')->assertSee('My commission')->assertSee('aria-label="Apps"', false);
        $this->actingAs($this->cashier)->get(route('ra.pos'))->assertOk()->assertDontSee('Shop setup:')->assertSee('cash in and out')->assertDontSee('Transaction log');
        $names = array_column(A::apps($this->cashier), 'label');
        $this->assertContains('Checkout', $names); $this->assertNotContains('Reports', $names); $this->assertNotContains('Staff', $names);
        $this->off('account-tools');
        $this->get(route('ra.pos'))->assertOk()->assertDontSee('My profile')->assertDontSee('aria-label="Apps"', false);
        $this->get(route('ra.my.profile'))->assertForbidden(); $this->actingAs($this->owner)->get(route('ra.shop-rules'))->assertForbidden();
    }

    public function test_profile_changes_only_your_own_name_and_phone(): void
    {
        $this->actingAs($this->tech)->get(route('ra.my.profile'))->assertOk()->assertSee('Acc One');
        $this->post(route('ra.my.profile.save'), ['name' => ' Sample  <b>Person</b> ', 'phone' => '07700 900123', 'ra_role' => 'owner', 'email' => 'x@example.test'])->assertSessionHasNoErrors();
        $u = $this->tech->fresh();
        $this->assertSame(['Sample Person', 'technician', 'acc-technician@example.test'], [$u->name, $u->ra_role, $u->email]);
        $this->post(route('ra.my.profile.save'), ['name' => 'A', 'phone' => '<script>'])->assertSessionHasErrors('phone');
        $this->actingAs($this->owner)->get(route('ra.staff'))->assertOk()->assertSee('07700 900123');
    }

    public function test_two_step_rule_only_adds_roles_and_survives_the_switch(): void
    {
        config(['ra_identity.mfa_enforce' => true]);
        $this->assertFalse($this->cashier->mfaRequired());
        A::saveTwoStep($this->owner, ['cashier', 'owner']);
        $this->assertSame(['cashier'], DB::table('ra_two_step_rules')->where('ra_shop_id', $this->shop)->pluck('role')->all());
        $this->assertTrue($this->cashier->fresh()->mfaRequired()); $this->assertFalse($this->tech->fresh()->mfaRequired());
        $this->actingAs($this->cashier->fresh())->get('/pos/checkout')->assertRedirect(route('ra.mfa.setup'));
        $this->get(route('ra.mfa.setup'))->assertOk();
        $this->off('account-tools');
        request()->attributes->remove('ra_two_step_roles');
        $this->assertTrue($this->cashier->fresh()->mfaRequired());
        // Nothing here can take it away from owners or managers.
        A::saveTwoStep($this->owner, []);
        $this->assertFalse($this->cashier->fresh()->mfaRequired()); $this->assertTrue($this->owner->mfaRequired()); $this->assertTrue($this->manager->mfaRequired());
        // Another shop's cashier is not affected.
        [$other, , ] = $this->make('oth');
        A::saveTwoStep($this->owner, ['cashier']);
        $x = User::create(['name' => 'Other', 'email' => 'oth-c@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->assertFalse($x->mfaRequired());
    }

    public function test_rules_pages_are_for_owners(): void
    {
        config(['ra_identity.mfa_enforce' => false]);
        $this->get(route('ra.shop-rules'))->assertOk()->assertSee('1 of 1 still need');
        $this->post(route('ra.shop-rules.two-step'), ['roles' => ['cashier']])->assertSessionHasNoErrors();
        $this->post(route('ra.shop-rules.two-step'), ['roles' => ['owner']])->assertSessionHasErrors();
        foreach ([$this->manager, $this->cashier] as $u) {
            $this->actingAs($u);
            foreach (['ra.shop-rules', 'ra.staff-roles', 'ra.staff-roles.new'] as $n) $this->get(route($n))->assertForbidden();
            $this->post(route('ra.shop-rules.two-step'), [])->assertForbidden(); $this->post(route('ra.shop-rules.deposit'), ['kind' => 'off'])->assertForbidden();
            $this->post(route('ra.staff-roles.assign', $u->id), [])->assertForbidden();
        }
        $this->assertSame(1, DB::table('ra_two_step_rules')->count());
    }

    public function test_deposit_is_worked_out_and_never_more_than_is_owed(): void
    {
        $this->post(route('ra.shop-rules.deposit'), ['kind' => 'fixed', 'amount' => '20'])->assertSessionHasNoErrors();
        $this->assertSame([2000, 1500, 0], [A::deposit($this->shop, 8000, 8000), A::deposit($this->shop, 1500, 1500), A::deposit($this->shop, 0, 0)]);
        $this->post(route('ra.shop-rules.deposit'), ['kind' => 'percent', 'amount' => '12.5'])->assertSessionHasNoErrors();
        $this->assertSame(1000, A::deposit($this->shop, 8000, 8000));
        foreach ([['percent', '101'], ['fixed', '0'], ['fixed', 'ten'], ['fixed', '']] as [$k, $a]) $this->post(route('ra.shop-rules.deposit'), ['kind' => $k, 'amount' => $a])->assertSessionHasErrors('amount');
        // On the ticket and in the till.
        $this->on('till-extras');
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Customer', 'phone' => '07700900001', 'created_at' => now(), 'updated_at' => now()]);
        $t = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => $c, 'created_by' => $this->owner->id, 'device_brand' => 'Sample', 'device_model' => 'Phone', 'fault' => 'Screen', 'status' => 'pending', 'quote_pence' => 8000, 'slug' => 'sample-phone-1', 'created_at' => now(), 'updated_at' => now()]);
        $this->followingRedirects()->get('/pos/repairs/sample-phone-1')->assertOk()->assertSee('Take £10.00 deposit')->assertSee('Take £80.00 at the till');
        $this->getJson(route('ra.till.repair', ['q' => (string) $t, 'branch_id' => $this->branch->id]))->assertOk()->assertJson(['due' => '80.00', 'deposit' => '10.00']);
        $this->post(route('ra.shop-rules.deposit'), ['kind' => 'off']);
        $this->assertSame(0, A::deposit($this->shop, 8000, 8000));
    }

    public function test_commission_by_type_of_sale(): void
    {
        $c = app(RaStaffCommissions::class);
        $phone = $this->product('PH', ['serialized' => 1]); $case = $this->product('CASE', ['category' => 'Accessories']); $other = $this->product('OTH');
        $save = fn (array $d) => $this->postJson(route('ra.staff-commissions.rules.save'), $d);
        $save(['rate_percent' => '5'])->assertCreated(); $save(['rate_percent' => '10', 'sale_type' => 'accessory'])->assertCreated(); $save(['rate_percent' => '1', 'sale_type' => 'device'])->assertCreated();
        $save(['rate_percent' => '1', 'sale_type' => 'nonsense'])->assertUnprocessable();
        $this->assertCount(3, $c->rules($this->shop));
        $this->travel(2)->seconds();
        $sale = $this->sale($this->cashier->id, [[$phone, 10000], [$case, 1000], [$other, 2000]]);
        DB::transaction(fn () => $c->recordSale($this->shop, $sale));
        $this->assertSame([100, 100, 100], DB::table('ra_staff_commission_lines')->where('ra_sale_id', $sale)->orderBy('id')->pluck('commission_pence')->map(fn ($p) => (int) $p)->all());
        // Their own general rate comes before a type rate for everyone; ending it goes back.
        $id = $save(['rate_percent' => '20', 'user_id' => $this->cashier->id])->json('id');
        $this->assertSame(2000, (int) $c->rateFor($this->shop, $this->cashier->id, now()->toImmutable()->addSecond(), 'accessory')->rate_bps);
        $this->get(route('ra.staff-commissions.report'))->assertOk()->assertSee('Accessories')->assertSee('Everything');
        $this->post(route('ra.staff-commissions.rules.end', $id))->assertSessionHasNoErrors();
        $this->post(route('ra.staff-commissions.rules.end', $id))->assertNotFound();
        $this->assertSame(1000, (int) $c->rateFor($this->shop, $this->cashier->id, now()->toImmutable()->addSecond(), 'accessory')->rate_bps);
        // My commission shows only my own.
        $this->actingAs($this->cashier)->get(route('ra.my.commission'))->assertOk()->assertSee('£3.00')->assertSee('Sample item');
        $this->actingAs($this->tech)->get(route('ra.my.commission'))->assertOk()->assertDontSee('Sample item');
        $this->actingAs($this->manager)->post(route('ra.staff-commissions.rules.end', 1))->assertForbidden();
    }

    public function test_named_role_closes_areas_everywhere(): void
    {
        config(['ra_identity.mfa_enforce' => false]);
        $id = $this->role('manager', ['reports', 'money', 'stock']);
        $this->post(route('ra.staff-roles.assign', $this->manager->id), ['role' => $id])->assertSessionHasNoErrors();
        $this->get(route('ra.staff-roles'))->assertOk()->assertSee('1 person')->assertSee('Manager without');
        $m = $this->manager->fresh();
        $this->actingAs($m);
        foreach (['ra.reports', 'ra.reports.all', 'ra.financial', 'ra.products', 'ra.stock.index', 'ra.inventory'] as $p) $this->get(route($p))->assertForbidden();
        $this->get('/pos/reports')->assertSee('Reports is not part of your role');
        $this->postJson('/pos/products', [])->assertForbidden()->assertJsonPath('message', 'Products and stock is not part of your role. Ask the shop owner.');
        foreach (['/pos', '/pos/checkout', '/pos/customers', '/pos/repairs'] as $p) $this->get($p)->assertOk();
        $paths = array_column(\App\Services\RaStarterMenus::links($m), 'path');
        $this->assertNotContains('/pos/inventory', $paths); $this->assertNotContains('/pos/financial', $paths); $this->assertContains('/pos/customers', $paths);
        $this->assertArrayNotHasKey('Open or close till, cash in and out', A::shortcuts($m));
        $urls = array_column(\App\Services\RaSearchIndex::for($m), 'url');
        $this->assertNotContains(route('ra.products'), $urls); $this->assertContains(route('ra.customers'), $urls);
        $this->product('FINDME');
        $this->getJson('/pos/lookup?q=FINDME')->assertOk()->assertJsonCount(0, 'results');
        // Limits stay when the switch goes off; the owner is never limited.
        $this->off('staff-roles');
        $this->get('/pos/reports')->assertForbidden(); $this->actingAs($this->owner)->get('/pos/reports')->assertOk();
        $this->get(route('ra.staff-roles'))->assertForbidden();
        $this->on('staff-roles');
        $this->post(route('ra.staff-roles.assign', $m->id), ['role' => ''])->assertSessionHasNoErrors();
        $this->actingAs($m->fresh())->get('/pos/reports')->assertOk();
    }

    public function test_named_role_rules_and_other_shops(): void
    {
        $id = $this->role('cashier', ['refunds']);
        $all = array_keys(array_filter(Roles::AREAS, fn ($a) => in_array('cashier', $a[2], true)));
        $post = fn (array $d, $r = null) => $this->post(route('ra.staff-roles.save', $r), $d + ['name' => 'Another', 'base_role' => 'cashier', 'open' => ['till']]);
        $post(['open' => $all])->assertSessionHasErrors('open'); $post(['open' => []])->assertSessionHasErrors('open'); $post(['name' => 'Manager'])->assertSessionHasErrors('name'); $post(['name' => 'Saturday staff'])->assertSessionHasErrors('name'); $post(['base_role' => 'owner'])->assertSessionHasErrors('base_role');
        // Giving a technician a cashier role moves them to cashier, and is recorded.
        $this->post(route('ra.staff-roles.assign', $this->tech->id), ['role' => $id])->assertSessionHasNoErrors();
        $this->assertSame('cashier', $this->tech->fresh()->ra_role);
        $this->assertStringContainsString('"role_to":"cashier"', DB::table('ra_audit_logs')->where('action', 'staff_role.assigned')->value('details'));
        $post(['name' => 'Saturday staff', 'base_role' => 'technician', 'open' => ['repairs']], $id)->assertSessionHasErrors('base_role');
        $this->post(route('ra.staff-roles.delete', $id))->assertSessionHasErrors('role');
        $this->post(route('ra.staff-roles.assign', $this->owner->id), ['role' => $id])->assertNotFound();
        [, $stranger] = $this->make('oth');
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $stranger->ra_shop_id, 'feature' => 'staff-roles', 'enabled' => true]);
        $this->actingAs($stranger)->get(route('ra.staff-roles.edit', $id))->assertNotFound();
        $this->post(route('ra.staff-roles.assign', $this->cashier->id), ['role' => $id])->assertNotFound(); $post([], $id)->assertNotFound(); $this->post(route('ra.staff-roles.delete', $id))->assertNotFound();
        $this->actingAs($this->owner)->post(route('ra.staff-roles.assign', $this->tech->id), [])->assertSessionHasNoErrors();
        $this->post(route('ra.staff-roles.delete', $id))->assertSessionHasNoErrors(); $this->assertSame(0, DB::table('ra_staff_roles')->count());
    }

    public function test_apps_follow_the_named_role(): void
    {
        $id = $this->role('cashier', ['till', 'stock']);
        Roles::assign($this->owner, $this->cashier->id, $id);
        request()->attributes->remove('ra_closed_areas');
        $u = $this->cashier->fresh();
        $this->assertTrue(Roles::blocksApp($u, 'api/v1/staff/sales')); $this->assertTrue(Roles::blocksApp($u, 'api/v1/staff/card/payments/3')); $this->assertTrue(Roles::blocksApp($u, 'api/v1/staff/stock'));
        $this->assertFalse(Roles::blocksApp($u, 'api/v1/staff/repairs/1/status')); $this->assertFalse(Roles::blocksApp($u, 'api/v1/staff/context')); $this->assertTrue(Roles::blocksApp($u, 'api/v1/agent-pro/jobs'));
        $this->assertFalse(Roles::blocksApp($this->owner, 'api/v1/agent-pro/jobs')); $this->assertFalse(Roles::tile($u, 'new_sale')); $this->assertTrue(Roles::tile($u, 'book_repair'));
    }

    public function test_every_page_prefix_belongs_to_one_area(): void
    {
        $all = array_merge(...array_column(Roles::AREAS, 3));
        $this->assertSame(count($all), count(array_unique($all)));
        foreach (['/pos', '/pos/hours', '/pos/my/profile', '/pos/lock', '/pos/c/pay/x', '/pos/w/key', '/pos/staff', '/account/two-step', '/pos/help'] as $p) $this->assertNull(Roles::area($p), $p);
        foreach (['/pos/repair-board' => 'repairs', '/pos/stock-tools/adjust' => 'stock', '/pos/website-management' => 'website', '/pos/supplier-returns/1' => 'buying', '/pos/customers/3' => 'customers'] as $p => $a) $this->assertSame($a, Roles::area($p), $p);
    }

    public function test_money_in_and_out_counts_real_money_only(): void
    {
        $p = $this->product('X');
        $this->sale($this->cashier->id, [[$p, 5000]]); $this->sale($this->cashier->id, [[$p, 3000]], 'gift_card');
        $day = now(\App\Services\RaStaffHours::TZ)->toDateString();
        $r = app(RaShopReports::class)->build('cash', $this->shop, $day, $day, null);
        $rows = array_column($r['rows'], 1, 0);
        $this->assertSame([5000, 5000, 0, 5000], [$rows['Sales and repairs paid for'], $rows['Money in'], $rows['Money out'], $rows['Left']]);
        app(RaShopReports::class)->build('cash', $this->shop, $day, $day, [$this->branch->id]);
        $this->get(route('ra.reports.view', 'cash'))->assertOk()->assertSee('Money in and out');
        $this->actingAs($this->manager)->get(route('ra.reports.view', 'cash'))->assertForbidden();
    }
}
