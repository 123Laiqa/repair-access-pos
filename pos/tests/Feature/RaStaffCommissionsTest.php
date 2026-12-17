<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Staff commissions: attribution, frozen rate, returns, per-employee report. Synthetic data only. */
class RaStaffCommissionsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $product;

    protected function setUp(): void
    {
        // The refund / cash-session routes this test drives sit behind ra_financial.actions_enabled,
        // which is off by default. Routes are registered while the app boots, so the flag has to be
        // set before parent::setUp(), and is cleared again in tearDown so other tests are unaffected.
        putenv('RA_FINANCIAL_ACTIONS_ENABLED=true');
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'SC Shop', 'slug' => 'sc-shop', 'contact_email' => 'sc@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'SC Owner', 'email' => 'sc-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->cashier = User::create(['name' => 'Sam Cashier', 'email' => 'sc-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'SC Branch', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'SC-1', 'name' => 'Screen protector', 'price_pence' => 1200, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 20, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED');
        parent::tearDown();
    }

    private function switchOn(): void
    {
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'staff-commissions', 'enabled' => true]);
    }

    private function sell(User $as, array $extra = [], int $qty = 1)
    {
        return $this->actingAs($as)->post('/pos/checkout', $extra + ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'payment_method' => 'card_recorded', 'items' => [['product_id' => $this->product, 'quantity' => $qty]]]);
    }

    public function test_nothing_recorded_while_switched_off(): void
    {
        $this->sell($this->cashier)->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('ra_staff_commission_lines')->count());
        $this->actingAs($this->owner)->postJson('/pos/commissions/rules', ['rate_percent' => '5'])->assertForbidden();
    }

    public function test_rate_is_frozen_at_sale_and_retry_credits_once(): void
    {
        $this->switchOn();
        $this->actingAs($this->owner)->postJson('/pos/commissions/rules', ['rate_percent' => '5'])->assertCreated();
        $token = (string) Str::uuid();
        $this->sell($this->cashier, ['checkout_token' => $token], 2)->assertSessionHasNoErrors();
        $this->sell($this->cashier, ['checkout_token' => $token], 2);
        $this->assertSame(1, DB::table('ra_staff_commission_lines')->count());
        $line = DB::table('ra_staff_commission_lines')->first();
        $this->assertSame(2000, (int) $line->basis_pence); // £24 incl. VAT = £20 before VAT
        $this->assertSame(100, (int) $line->commission_pence);
        $this->assertSame($this->cashier->id, (int) $line->user_id);
        // A personal rate later does not touch the earlier line.
        $this->travel(1)->minutes();
        $this->actingAs($this->owner)->postJson('/pos/commissions/rules', ['user_id' => $this->cashier->id, 'rate_percent' => '10'])->assertCreated();
        $this->sell($this->cashier)->assertSessionHasNoErrors();
        $this->assertSame([500, 1000], DB::table('ra_staff_commission_lines')->orderBy('id')->pluck('rate_bps')->map(fn ($v) => (int) $v)->all());
    }

    public function test_sale_can_be_attributed_to_another_employee_at_the_branch_only(): void
    {
        $this->switchOn();
        $this->actingAs($this->owner)->postJson('/pos/commissions/rules', ['rate_percent' => '5'])->assertCreated();
        $outsider = User::create(['name' => 'Elsewhere', 'email' => 'sc-x@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->sell($this->owner, ['sold_by_user_id' => $outsider->id])->assertSessionHasErrors('sold_by_user_id');
        $this->sell($this->owner, ['sold_by_user_id' => $this->cashier->id])->assertSessionHasNoErrors();
        $this->assertSame($this->cashier->id, (int) DB::table('ra_staff_commission_lines')->value('user_id'));
    }

    public function test_return_takes_back_commission_at_the_original_rate_and_report_nets_it(): void
    {
        $this->switchOn();
        $this->actingAs($this->owner)->postJson('/pos/commissions/rules', ['rate_percent' => '5'])->assertCreated();
        $this->sell($this->cashier, [], 2)->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->first();
        $this->travel(1)->minutes();
        $this->actingAs($this->owner)->postJson('/pos/commissions/rules', ['rate_percent' => '20'])->assertCreated();
        $line = DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->first();
        $this->actingAs($this->owner)->post('/pos/returns', ['sale_id' => $sale->id, 'reason' => 'Unwanted', 'reason_category' => 'unwanted',
            'receipt_verified' => '1', 'items' => [['sale_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();
        $return = DB::table('ra_sale_returns')->first();
        $rl = DB::table('ra_sale_return_lines')->first();
        $this->actingAs($this->owner)->post('/pos/returns/lines/'.$rl->id.'/condition', ['condition' => 'good', 'notes' => 'ok'])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/returns/'.$return->id.'/approve', ['condition_verified' => '1'])->assertRedirect();
        $this->actingAs($this->owner)->postJson('/pos/returns/'.$return->id.'/refund-request', ['method' => 'card_recorded', 'amount_pence' => 1200, 'idempotency_key' => (string) Str::uuid()])->assertSuccessful();
        $refund = DB::table('ra_sale_refunds')->first();
        $confirm = ['settlement_reference' => 'SC-TEST', 'settlement_evidence' => 'Card refund confirmed', 'confirmed_externally' => '1'];
        $this->actingAs($this->owner)->postJson('/pos/refunds/'.$refund->id.'/complete', $confirm)->assertOk();
        $this->actingAs($this->owner)->postJson('/pos/refunds/'.$refund->id.'/complete', $confirm)->assertOk();
        $back = DB::table('ra_staff_commission_lines')->where('type', 'return')->get();
        $this->assertCount(1, $back);
        $this->assertSame(-50, (int) $back[0]->commission_pence); // half of 100 at the original 5%
        $this->assertSame(500, (int) $back[0]->rate_bps);

        $report = $this->actingAs($this->owner)->getJson('/pos/commissions/report?period='.now()->format('Y-m'))->assertOk()->json();
        $this->assertSame(1, count($report['employees']));
        $this->assertSame(100, $report['employees'][0]['earned_pence']);
        $this->assertSame(-50, $report['employees'][0]['returns_pence']);
        $this->assertSame(50, $report['total_net_pence']);
        $this->actingAs($this->cashier)->getJson('/pos/commissions/report')->assertForbidden();
        $this->actingAs($this->owner)->getJson('/pos/commissions/report?period='.now()->subMonths(2)->format('Y-m'))->assertOk()->assertJsonPath('total_net_pence', 0);
    }
}
