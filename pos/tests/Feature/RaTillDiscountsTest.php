<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\RaTillDiscounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RaTillDiscountsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $case; private int $screen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Disc Shop', 'slug' => 'disc-shop', 'contact_email' => 'disc@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Disc Owner', 'email' => 'disc-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->cashier = User::create(['name' => 'Disc Cashier', 'email' => 'disc-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Disc Branch', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($sku, $name, $price, $cat) => DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => $name, 'category' => $cat,
            'price_pence' => $price, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->case = $mk('CASE-1', 'Phone case', 1200, 'Accessories');
        $this->screen = $mk('SCR-1', 'Screen protector', 1000, 'Protection');
        foreach ([$this->case, $this->screen] as $p) DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id,
            'ra_product_id' => $p, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sale(User $u, array $extra = [], array $items = null)
    {
        return $this->actingAs($u)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_method' => 'cash',
            'tendered' => '100.00', 'items' => $items ?? [['product_id' => $this->case, 'quantity' => 2], ['product_id' => $this->screen, 'quantity' => 1]]] + $extra);
    }

    public function test_discounts_are_refused_while_switched_off(): void
    {
        $this->assertFalse(RaTillDiscounts::available());
        $this->sale($this->owner, ['discount_percent' => 10, 'discount_reason' => 'Regular'])->assertSessionHasErrors('promo_code');
        $this->actingAs($this->owner)->get('/pos/discounts')->assertForbidden();
        $this->sale($this->owner)->assertRedirect();
        $this->assertSame(3400, (int) DB::table('ra_sales')->value('total_pence'));
    }

    public function test_manual_discount_needs_a_reason_and_respects_the_role_limit(): void
    {
        config(['ra_till_discounts.enabled' => true]);
        $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->assertSee('Discount or promo code')->assertSee('Your limit is 5%');
        $this->sale($this->cashier, ['discount_percent' => 5])->assertSessionHasErrors('discount_reason');
        $this->sale($this->cashier, ['discount_percent' => 10, 'discount_reason' => 'Regular customer'])->assertSessionHasErrors('discount_percent');
        $this->assertSame(0, DB::table('ra_sales')->count());

        $this->sale($this->cashier, ['discount_percent' => 5, 'discount_reason' => 'Regular customer'])->assertRedirect();
        $sale = DB::table('ra_sales')->first();
        // 1200 -> 1140 each, 1000 -> 950: 2 x 1140 + 950 = 3230
        $this->assertSame(3230, (int) $sale->total_pence);
        $this->assertSame(1140, (int) DB::table('ra_sale_lines')->where('ra_product_id', $this->case)->value('unit_pence'));
        $d = RaTillDiscounts::forSale((int) $sale->id);
        $this->assertSame(['manual', 5, 'Regular customer', 3400, 170, 'cashier'], [$d->kind, (int) $d->percent, $d->reason, (int) $d->before_pence, (int) $d->discount_pence, $d->given_by_role]);
        $this->actingAs($this->owner)->get('/pos/sales/'.$sale->id)->assertOk()->assertSee('£1.70 off');

        $this->actingAs($this->owner)->post('/pos/discounts/limits', ['manager' => 20, 'cashier' => 0])->assertRedirect();
        $this->sale($this->cashier, ['discount_percent' => 1, 'discount_reason' => 'Regular customer'])->assertSessionHasErrors('discount_percent');
        $this->sale($this->owner, ['discount_percent' => 50, 'discount_reason' => 'Damaged box'])->assertRedirect();
    }

    public function test_promo_code_rules_category_dates_and_use_limit(): void
    {
        config(['ra_till_discounts.enabled' => true]);
        $this->actingAs($this->cashier)->post('/pos/discounts/promos', ['code' => 'X', 'kind' => 'percent', 'value' => 10])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/discounts/promos', ['code' => 'case 2', 'kind' => 'amount', 'value' => '2.00', 'category' => 'accessories',
            'max_uses' => 1, 'min_spend' => '20'])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/discounts/promos', ['code' => 'LATER', 'kind' => 'percent', 'value' => 10, 'starts_on' => now()->addDays(3)->toDateString()])->assertRedirect();

        $this->sale($this->cashier, ['promo_code' => 'NOPE'])->assertSessionHasErrors('promo_code');
        $this->sale($this->cashier, ['promo_code' => 'later'])->assertSessionHasErrors('promo_code');
        $this->sale($this->cashier, ['promo_code' => 'case2'], [['product_id' => $this->case, 'quantity' => 1]])->assertSessionHasErrors('promo_code'); // under min spend
        $this->sale($this->cashier, ['promo_code' => 'case2', 'discount_percent' => 5, 'discount_reason' => 'x x x'])->assertSessionHasErrors('discount_percent');

        $this->sale($this->cashier, ['promo_code' => ' case2 '])->assertRedirect();
        // Only the cases (Accessories) get £2 off each: 2 x 1000 + 1000 = 3000
        $this->assertSame(3000, (int) DB::table('ra_sales')->value('total_pence'));
        $this->assertSame(1000, (int) DB::table('ra_sale_lines')->where('ra_product_id', $this->screen)->value('unit_pence'));
        $this->assertSame(1, (int) DB::table('ra_promo_codes')->where('code', 'CASE2')->value('uses'));
        $this->assertSame(400, (int) DB::table('ra_sale_discounts')->value('discount_pence'));

        $this->sale($this->cashier, ['promo_code' => 'CASE2'])->assertSessionHasErrors('promo_code'); // used up
        $this->actingAs($this->owner)->get('/pos/discounts')->assertOk()->assertSee('CASE2')->assertSee('Code CASE2');
    }

    public function test_vat_follows_the_discounted_price(): void
    {
        config(['ra_till_discounts.enabled' => true]);
        $this->sale($this->owner, ['discount_percent' => 50, 'discount_reason' => 'Ex-display'], [['product_id' => $this->case, 'quantity' => 1]])->assertRedirect();
        $sale = DB::table('ra_sales')->first();
        $this->assertSame(600, (int) $sale->total_pence);
        $this->assertSame(100, (int) $sale->vat_pence);
    }

    public function test_full_discount_cannot_make_a_zero_sale(): void
    {
        config(['ra_till_discounts.enabled' => true]);
        $this->sale($this->owner, ['discount_percent' => 100, 'discount_reason' => 'Free'])->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('ra_sale_discounts')->count());
    }
}
