<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Loyalty points: earn on sale, use as payment, reverse/restore on refund, retries. Synthetic data only. */
class RaLoyaltyTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $product; private int $customer;

    protected function setUp(): void
    {
        // The refund / cash-session routes this test drives sit behind ra_financial.actions_enabled,
        // which is off by default. Routes are registered while the app boots, so the flag has to be
        // set before parent::setUp(), and is cleared again in tearDown so other tests are unaffected.
        putenv('RA_FINANCIAL_ACTIONS_ENABLED=true');
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'LP Shop', 'slug' => 'lp-shop', 'contact_email' => 'lp@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'LP Owner', 'email' => 'lp-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'LP Branch', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'LP-1', 'name' => 'Charger', 'price_pence' => 2550, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Pat Sample', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED');
        parent::tearDown();
    }

    private function switchOn(): void
    {
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'loyalty-points', 'enabled' => true]);
    }

    private function sell(array $extra = [], int $qty = 1)
    {
        return $this->actingAs($this->owner)->post('/pos/checkout', $extra + ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'customer_id' => $this->customer, 'payment_method' => 'card_recorded', 'items' => [['product_id' => $this->product, 'quantity' => $qty]]]);
    }

    private function points(): int
    {
        return (int) DB::table('ra_loyalty_balances')->where('ra_customer_id', $this->customer)->value('points');
    }

    private function refund(int $saleId, string $method, int $amount): int
    {
        $line = DB::table('ra_sale_lines')->where('ra_sale_id', $saleId)->first();
        $this->actingAs($this->owner)->post('/pos/returns', ['sale_id' => $saleId, 'reason' => 'Unwanted', 'reason_category' => 'unwanted',
            'receipt_verified' => '1', 'items' => [['sale_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();
        $return = DB::table('ra_sale_returns')->where('ra_sale_id', $saleId)->first();
        $rl = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return->id)->first();
        $this->actingAs($this->owner)->post('/pos/returns/lines/'.$rl->id.'/condition', ['condition' => 'good', 'notes' => 'ok'])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/returns/'.$return->id.'/approve', ['condition_verified' => '1'])->assertRedirect();
        $this->actingAs($this->owner)->postJson('/pos/returns/'.$return->id.'/refund-request', ['method' => $method, 'amount_pence' => $amount, 'idempotency_key' => (string) Str::uuid()])->assertSuccessful();
        $refund = DB::table('ra_sale_refunds')->where('ra_sale_return_id', $return->id)->orderByDesc('id')->first();
        $confirm = ['settlement_reference' => 'LP-TEST', 'settlement_evidence' => 'Test settlement', 'confirmed_externally' => '1'];
        $this->actingAs($this->owner)->postJson('/pos/refunds/'.$refund->id.'/complete', $confirm)->assertOk();
        $this->actingAs($this->owner)->postJson('/pos/refunds/'.$refund->id.'/complete', $confirm)->assertOk();
        return (int) $refund->id;
    }

    public function test_no_points_while_switched_off(): void
    {
        $this->sell()->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('ra_loyalty_entries')->count());
        $this->sell(['payment_method' => 'loyalty_points', 'redeem_points' => 100])->assertForbidden();
    }

    public function test_sale_earns_per_whole_pound_and_a_retry_earns_once(): void
    {
        $this->switchOn();
        $token = (string) Str::uuid();
        $this->sell(['checkout_token' => $token])->assertSessionHasNoErrors();
        $this->sell(['checkout_token' => $token]);
        $this->assertSame(25, $this->points()); // £25.50 at 1 point per £1
        $this->assertSame(1, DB::table('ra_loyalty_entries')->where('type', 'earn')->count());
        // No customer, no points.
        $this->sell(['customer_id' => null])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_loyalty_entries')->count());
    }

    public function test_points_pay_part_of_a_sale_and_do_not_earn_on_that_part(): void
    {
        $this->switchOn();
        $this->actingAs($this->owner)->postJson('/pos/loyalty/customers/'.$this->customer.'/adjust', ['points' => 500, 'reason' => 'Welcome', 'idempotency_key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('points', 500);
        // Too few points and no rest method are refused.
        $this->sell(['payment_method' => 'loyalty_points', 'redeem_points' => 50])->assertSessionHasErrors('redeem_points');
        $this->sell(['payment_method' => 'loyalty_points', 'redeem_points' => 500])->assertSessionHasErrors('rest_method');
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->sell(['payment_method' => 'loyalty_points', 'redeem_points' => 500, 'rest_method' => 'cash', 'tendered' => '21.00'])->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->first();
        $this->assertSame('loyalty_points', $sale->payment_method);
        $this->assertSame(2550, (int) $sale->paid_pence);
        $this->assertSame(50, (int) $sale->change_pence);
        $this->assertSame(2050, (int) DB::table('ra_cash_entries')->where('type', 'cash_sale')->value('amount_pence'));
        $this->assertSame(20, $this->points()); // 500 used, £20.50 paid in money earns 20
        // Cannot use more points than the customer has.
        $this->sell(['payment_method' => 'loyalty_points', 'redeem_points' => 100, 'rest_method' => 'cash'])->assertSessionHasErrors('redeem_points');
    }

    public function test_money_refund_reverses_earned_points(): void
    {
        $this->switchOn();
        $this->sell()->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->first();
        $this->refund($sale->id, 'card_recorded', 2550);
        $this->assertSame(0, $this->points());
        $this->assertSame(1, DB::table('ra_loyalty_entries')->where('type', 'reverse')->count());
    }

    public function test_points_refund_gives_used_points_back_and_is_capped(): void
    {
        $this->switchOn();
        DB::table('ra_loyalty_settings')->insert(['ra_shop_id' => $this->shop->id, 'points_per_pound' => 0, 'point_value_pence' => 1, 'min_redeem_points' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->postJson('/pos/loyalty/customers/'.$this->customer.'/adjust', ['points' => 1000, 'reason' => 'Test', 'idempotency_key' => (string) Str::uuid()])->assertOk();
        $this->sell(['payment_method' => 'loyalty_points', 'redeem_points' => 1000, 'rest_method' => 'card_recorded'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->points());
        $sale = DB::table('ra_sales')->first();
        $line = DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->first();
        // More than the points paid is refused at request time.
        $this->actingAs($this->owner)->post('/pos/returns', ['sale_id' => $sale->id, 'reason' => 'Unwanted', 'reason_category' => 'unwanted',
            'receipt_verified' => '1', 'items' => [['sale_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();
        $return = DB::table('ra_sale_returns')->first();
        $rl = DB::table('ra_sale_return_lines')->first();
        $this->actingAs($this->owner)->post('/pos/returns/lines/'.$rl->id.'/condition', ['condition' => 'good', 'notes' => 'ok'])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/returns/'.$return->id.'/approve', ['condition_verified' => '1'])->assertRedirect();
        $this->actingAs($this->owner)->postJson('/pos/returns/'.$return->id.'/refund-request', ['method' => 'loyalty_points', 'amount_pence' => 1001, 'idempotency_key' => (string) Str::uuid()])->assertStatus(409);
        $this->actingAs($this->owner)->postJson('/pos/returns/'.$return->id.'/refund-request', ['method' => 'loyalty_points', 'amount_pence' => 1000, 'idempotency_key' => (string) Str::uuid()])->assertSuccessful();
        $refund = DB::table('ra_sale_refunds')->first();
        $this->actingAs($this->owner)->postJson('/pos/refunds/'.$refund->id.'/complete', ['settlement_reference' => 'LP-TEST', 'settlement_evidence' => 'Points returned to account', 'confirmed_externally' => '1'])->assertOk();
        $this->assertSame(1000, $this->points());
    }

    public function test_settings_owner_only_and_cross_shop_hidden(): void
    {
        $this->switchOn();
        $manager = User::create(['name' => 'M', 'email' => 'lp-m@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $this->actingAs($manager)->postJson('/pos/loyalty/settings', ['points_per_pound' => 2, 'point_value_pence' => 1, 'min_redeem_points' => 50])->assertForbidden();
        $this->actingAs($this->owner)->postJson('/pos/loyalty/settings', ['points_per_pound' => 2, 'point_value_pence' => 1, 'min_redeem_points' => 50])->assertOk()->assertJsonPath('points_per_pound', 2);
        $this->sell()->assertSessionHasNoErrors();
        $this->assertSame(50, $this->points());
        $other = RaShop::create(['name' => 'O', 'slug' => 'o-lp', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O', 'email' => 'o-lp@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $other->id, 'feature' => 'loyalty-points', 'enabled' => true]);
        $this->actingAs($otherOwner)->getJson('/pos/loyalty/customers/'.$this->customer)->assertNotFound();
        $this->actingAs($otherOwner)->postJson('/pos/loyalty/customers/'.$this->customer.'/adjust', ['points' => 5, 'reason' => 'x', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
    }
}
