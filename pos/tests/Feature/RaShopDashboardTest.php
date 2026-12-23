<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Reports\RaShopDashboard as D;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Dashboard, targets and business figures. Synthetic data only. */
class RaShopDashboardTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager; private User $cashier; private int $case; private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 12:00:00');
        [$this->shop, $this->owner, $this->a] = $this->make('dash');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Dash Two', 'is_active' => true]);
        [$this->manager, $this->cashier] = [$this->staff('manager'), $this->staff('cashier')];
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Person', 'created_at' => '2026-07-15 09:00:00', 'updated_at' => now()]);
        $this->case = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'CASE', 'name' => 'Clear case', 'category' => 'Cases', 'price_pence' => 1200, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => 'shop-dashboard', 'enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function staff(string $role): User
    {
        $u = User::create(['name' => 'Dash '.$role, 'email' => "dash-$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function sale(int $qty, string $at, ?RaBranch $branch = null, ?User $by = null, ?int $customer = null, ?int $paid = null): int
    {
        $t = $qty * 1200; $v = intdiv($t, 6); $branch ??= $this->a;
        $s = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch->id, 'user_id' => ($by ?? $this->owner)->id, 'ra_customer_id' => $customer, 'subtotal_pence' => $t - $v, 'vat_pence' => $v, 'total_pence' => $t, 'paid_pence' => $paid ?? $t, 'tendered_pence' => $paid ?? $t, 'change_pence' => 0, 'payment_method' => 'cash', 'status' => 'completed', 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_payments')->insert(['ra_sale_id' => $s, 'method' => 'cash', 'amount_pence' => $paid ?? $t, 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_sale_lines')->insert(['ra_sale_id' => $s, 'ra_product_id' => $this->case, 'product_name' => 'Clear case', 'sku' => 'CASE', 'quantity' => $qty, 'unit_pence' => 1200, 'line_pence' => $t, 'vat_bps' => 2000, 'vat_pence' => $v, 'created_at' => $at, 'updated_at' => $at]);
        if ($paid !== null) {
            $acc = DB::table('ra_retail_payment_accounts')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch->id, 'ra_sale_id' => $s, 'ra_customer_id' => $customer, 'original_total_pence' => $t, 'original_vat_pence' => $v, 'initial_paid_pence' => $paid, 'initial_tendered_pence' => $paid, 'initial_change_pence' => 0, 'created_at' => $at]);
            DB::table('ra_retail_payment_events')->insert(['ra_retail_payment_account_id' => $acc, 'ra_shop_id' => $this->shop, 'ra_branch_id' => $branch->id, 'ra_sale_id' => $s, 'event_kind' => 'initial', 'initial_sale_id' => $s, 'request_key' => (string) Str::uuid(), 'request_sha256' => str_repeat('a', 64), 'received_pence' => $paid, 'applied_pence' => $paid, 'change_pence' => 0, 'received_at' => $at, 'snapshot' => '{}', 'snapshot_sha256' => str_repeat('b', 64), 'created_at' => $at]);
        }
        return $s;
    }

    private function repair(array $d, ?string $done = null): int
    {
        $id = DB::table('ra_repairs')->insertGetId($d + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_customer_id' => $this->customer, 'created_by' => $this->owner->id, 'device_brand' => 'Sample', 'device_model' => 'One', 'fault' => 'Screen', 'quote_pence' => 6000, 'status' => $done ? 'ready' : 'in_progress', 'created_at' => '2026-07-13 12:00:00', 'updated_at' => now()]);
        if ($done) foreach (['ready' => $done, 'completed' => '2026-07-15 11:00:00'] as $st => $at) DB::table('ra_repair_events')->insert(['ra_repair_id' => $id, 'user_id' => $this->owner->id, 'old_status' => 'in_progress', 'new_status' => $st, 'created_at' => $at, 'updated_at' => $at]);
        return $id;
    }

    private function tiles(?array $branches = null, ?int $seller = null, bool $owner = true, string $from = '2026-07-15'): array
    {
        return array_map(fn ($t) => $t[1], app(D::class)->tiles($this->shop, $from, '2026-07-15', $branches, $seller, $owner));
    }

    public function test_off_and_who_may_look(): void
    {
        foreach (['', '/targets', '/business'] as $p) {
            $this->actingAs($this->cashier)->get('/pos/dashboard'.$p)->assertForbidden();
            foreach ([$this->owner, $this->manager] as $u) $this->actingAs($u)->get('/pos/dashboard'.$p)->assertOk();
        }
        $this->get('/pos')->assertOk()->assertSee('db-tabs', false);
        $this->get('/pos/dashboard?branch='.$this->b->id)->assertForbidden();
        $this->get('/pos/dashboard?from=2025-01-01&to=2026-07-01')->assertSessionHasErrors('from');
        [, $other] = $this->make('other');
        $this->actingAs($other)->get('/pos/dashboard?staff='.$this->cashier->id)->assertNotFound();
        DB::table('ra_feature_preferences')->delete();
        $this->actingAs($this->owner)->get('/pos/dashboard')->assertForbidden();
        $this->get('/pos')->assertOk()->assertDontSee('db-tabs', false);
    }

    public function test_tiles_match_the_sales_and_filters(): void
    {
        $this->sale(2, '2026-07-15 10:00:00');
        $this->sale(1, '2026-07-15 10:00:00', $this->b, $this->cashier);
        $this->sale(5, '2026-07-14 10:00:00');
        $part = $this->sale(3, '2026-07-10 10:00:00', null, null, $this->customer, 1000);
        $t = $this->tiles();
        $this->assertSame([3600, 600, 900, 2100, 2100, 0, 2600], [$t['sales'], $t['vat'], $t['cost'], $t['gross'], $t['net'], $t['owed'], $t['owed_all']]);
        $this->assertSame(2600, $this->tiles(null, null, true, '2026-07-10')['owed']);
        $this->assertSame(1200, $this->tiles([$this->b->id])['sales']);
        $one = $this->tiles(null, $this->cashier->id);
        $this->assertSame([1200, 700], [$one['sales'], $one['gross']]);
        $this->assertArrayNotHasKey('net', $one);
        $this->assertArrayNotHasKey('net', $this->tiles([$this->a->id], null, false));
        // Goods sent back lower what is owed.
        $r = DB::table('ra_sale_returns')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_sale_id' => $part, 'created_by' => $this->owner->id, 'status' => 'approved', 'reason' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_retail_account_credits')->insert(['ra_retail_payment_account_id' => DB::table('ra_retail_payment_accounts')->value('id'), 'ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_sale_id' => $part, 'ra_sale_return_id' => $r, 'total_pence' => 1200, 'vat_pence' => 200, 'net_pence' => 1000, 'issued_at' => '2026-07-14 10:00:00', 'snapshot' => '{}', 'snapshot_sha256' => str_repeat('c', 64), 'created_at' => now()]);
        $this->assertSame(1400, $this->tiles()['owed_all']);
        $this->actingAs($this->owner)->get('/pos/dashboard')->assertOk()->assertSee('£36.00')->assertSee('the day before');
        $this->get('/pos/dashboard?staff='.$this->cashier->id)->assertOk()->assertSee('sales by Dash cashier');
        $this->actingAs($this->manager)->get('/pos/dashboard')->assertOk()->assertSee('£24.00')->assertDontSee('Net profit');
    }

    public function test_widgets_and_own_arrangement(): void
    {
        $this->sale(2, '2026-07-15 10:00:00');
        $this->repair(['due_date' => '2026-07-14']);
        $this->repair(['due_date' => '2026-07-20', 'device_model' => 'Later']);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->case, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stock_thresholds')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->case, 'minimum_quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/dashboard')->assertOk()->assertSee('1 left')->assertSee('Late')->assertDontSee('Sample Later')->assertSee('Cost of items');
        $this->postJson('/pos/dashboard/layout', ['order' => ['due', 'stock'], 'closed' => ['stock'], 'hidden' => ['cost']])->assertOk();
        $l = D::layout($this->owner->id);
        $this->assertSame(['due', 'stock', 'days', 'types', 'payments', 'cost'], $l['order']);
        $this->get('/pos/dashboard')->assertSeeInOrder(['data-w="due"', 'data-w="stock"', 'data-w="days"'], false)->assertDontSee('data-w="cost"', false);
        $this->postJson('/pos/dashboard/layout', ['order' => ['nonsense']])->assertStatus(422);
        $this->assertSame([], D::layout($this->manager->id)['hidden']);
        $this->post('/pos/dashboard/layout', ['reset' => 1])->assertRedirect();
        $this->assertSame([], D::layout($this->owner->id)['hidden']);
    }

    public function test_targets_stay_until_changed_and_respect_branches(): void
    {
        $this->sale(2, '2026-07-05 10:00:00');
        $save = fn ($branch, $month, $t) => $this->post('/pos/dashboard/targets', ['branch' => $branch, 'month' => $month, 'targets' => $t]);
        $this->actingAs($this->owner);
        $save(0, '2026-06', ['sales' => '40', 'repairs_in' => '10'])->assertSessionHasNoErrors();
        $save(0, '2026-08', ['sales' => '90', 'repairs_in' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['sales' => 4000, 'repairs_in' => 10], D::targets($this->shop, 0, '2026-07-01'));
        $this->assertSame(['sales' => 9000], D::targets($this->shop, 0, '2026-08-01'));
        $this->assertSame([], D::targets($this->shop, 0, '2026-05-01'));
        // £24 of £40 on 15 July: expected £19.35 by today.
        $this->get('/pos/dashboard/targets?month=2026-07')->assertOk()->assertSee('On track')->assertSee('£19.35')->assertSee('Behind');
        $this->get('/pos/dashboard/targets?edit=0')->assertOk()->assertSee('value="40"', false);
        $this->get('/pos/dashboard')->assertSee('Targets for July');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'targets.saved')->where('details', 'like', '%2026-06%')->count());
        $save(0, '2026-08', ['sales' => 'lots'])->assertSessionHasErrors();
        $this->actingAs($this->manager);
        $save(0, '2026-07', ['sales' => '1'])->assertForbidden();
        $save($this->b->id, '2026-07', ['sales' => '1'])->assertForbidden();
        $save($this->a->id, '2026-07', ['sales' => '20'])->assertSessionHasNoErrors();
        $this->get('/pos/dashboard/targets')->assertSee('Reached')->assertDontSee('Dash Two')->assertDontSee('Whole shop');
    }

    public function test_business_figures(): void
    {
        $this->sale(3, '2026-07-02 10:00:00', null, null, $this->customer);
        $this->sale(1, '2026-07-15 10:00:00', null, null, $this->customer);
        $this->sale(2, '2026-07-15 10:00:00');
        $this->repair(['due_date' => '2026-07-15'], '2026-07-15 12:00:00'); // two days, on time; counted once
        $this->repair(['due_date' => '2026-07-14'], '2026-07-15 12:00:00');
        $b = array_map(fn ($x) => $x[1], app(D::class)->business($this->shop, '2026-07-15', '2026-07-15', null));
        $this->assertSame([1800, 1.5, 70.0, 0.0], [$b['average'], $b['items'], $b['margin'], $b['returned']]);
        $this->assertSame([2, 50.0, 1, 100.0, 50.0], [$b['repairs_done'], $b['on_time'], $b['customers'], $b['again'], $b['known']]);
        $this->assertSame(2.0, $b['days']);
        $this->actingAs($this->owner)->get('/pos/dashboard/business?from=2026-07-15&to=2026-07-15')->assertOk()->assertSee('£18.00')->assertSee('Customers who came back')->assertSee('better');
        $this->assertSame(['2026-07-01', '2026-07-07'], D::before('2026-07-08', '2026-07-14'));
    }
}
