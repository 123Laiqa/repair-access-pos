<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\RaMultibuy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RaTillAmountDueTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $case; private int $screen; private int $charger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Offer Shop', 'slug' => 'offer-shop', 'contact_email' => 'offer@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Offer Owner', 'email' => 'offer-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->cashier = User::create(['name' => 'Offer Cashier', 'email' => 'offer-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Offer Branch', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($sku, $name, $price, $cat) => DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => $name, 'category' => $cat,
            'price_pence' => $price, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->case = $mk('CASE-1', 'Phone case', 1200, 'Accessories');
        $this->screen = $mk('SCR-1', 'Screen protector', 1000, 'Protection');
        $this->charger = $mk('CHG-1', 'Charger', 900, 'Accessories');
        foreach ([$this->case, $this->screen, $this->charger] as $p) DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id,
            'ra_product_id' => $p, 'quantity' => 20, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sale(array $items, array $extra = [])
    {
        return $this->actingAs($this->cashier)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_method' => 'cash',
            'tendered' => '200.00', 'items' => $items] + $extra);
    }

    private function offer(array $d)
    {
        return $this->actingAs($this->owner)->post('/pos/discounts/offers', $d + ['name' => 'Offer']);
    }

    private function due(array $items, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->cashier)->postJson('/pos/checkout/amount-due', ['items' => $items] + $extra);
    }

    public function test_amount_due_matches_the_recorded_sale_with_a_multibuy_offer(): void
    {
        config(['ra_till_discounts.multibuy_enabled' => true]);
        $this->offer(['name' => 'Accessories 3 for 2', 'kind' => 'free', 'buy_qty' => 2, 'free_qty' => 1, 'category' => 'accessories'])->assertRedirect('/pos/discounts');
        $cart = [['product_id' => $this->case, 'quantity' => 2], ['product_id' => $this->charger, 'quantity' => 1], ['product_id' => $this->screen, 'quantity' => 1]];

        $q = $this->due($cart)->assertOk()->json();
        $this->assertSame(1200 * 2 + 900 + 1000, $q['base_pence']);
        $this->assertSame('Accessories 3 for 2', $q['offers'][0]['name']);
        $this->assertGreaterThan(0, $q['offer_saving_pence']);

        // The till now shows exactly what the sale records, so a card terminal is asked for the right amount.
        $this->sale($cart)->assertRedirect();
        $this->assertSame($q['total_pence'], (int) DB::table('ra_sales')->orderByDesc('id')->value('total_pence'));

        // The checkout page carries the amount-due check.
        $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->assertSee('ra-offer-line', false)->assertSee('checkout\\/amount-due', false);
    }

    public function test_amount_due_includes_a_promo_code_and_reports_blocked_codes(): void
    {
        config(['ra_till_discounts.multibuy_enabled' => true, 'ra_till_discounts.enabled' => true]);
        $this->offer(['name' => 'Any 2 accessories for £15', 'kind' => 'bundle', 'buy_qty' => 2, 'bundle_price' => '15.00', 'category' => 'Accessories']);
        $this->actingAs($this->owner)->post('/pos/discounts/promos', ['code' => 'TENOFF', 'kind' => 'percent', 'value' => 10])->assertRedirect();

        $q = $this->due([['product_id' => $this->screen, 'quantity' => 1]], ['promo_code' => 'TENOFF'])->assertOk()->json();
        $this->assertSame([1000, 100, null, 900], [$q['base_pence'], $q['discount_pence'], $q['discount_error'], $q['total_pence']]);
        $this->sale([['product_id' => $this->screen, 'quantity' => 1]], ['promo_code' => 'TENOFF'])->assertRedirect();
        $this->assertSame(900, (int) DB::table('ra_sales')->orderByDesc('id')->value('total_pence'));

        // The bundle doesn't allow codes on top: the till says so and keeps the offer price.
        $q = $this->due([['product_id' => $this->case, 'quantity' => 1], ['product_id' => $this->charger, 'quantity' => 1]], ['promo_code' => 'TENOFF'])->assertOk()->json();
        $this->assertStringContainsString("can't be used with", $q['discount_error']);
        $this->assertContains($q['total_pence'], [1499, 1500]);
        $this->assertSame(0, $q['discount_pence']);

        // A wrong code is reported, not charged.
        $q = $this->due([['product_id' => $this->screen, 'quantity' => 1]], ['promo_code' => 'NOPE'])->assertOk()->json();
        $this->assertSame([1000, 'That promo code is not valid.'], [$q['total_pence'], $q['discount_error']]);

        // Nothing the check does is kept: no discount use is recorded.
        $this->assertSame(1, (int) DB::table('ra_promo_codes')->where('code', 'TENOFF')->value('uses'));
    }

    public function test_amount_due_is_scoped_to_the_signed_in_shop_and_staff(): void
    {
        config(['ra_till_discounts.multibuy_enabled' => true]);
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-due', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $foreign = DB::table('ra_products')->insertGetId(['ra_shop_id' => $other->id, 'sku' => 'X', 'name' => 'Theirs', 'price_pence' => 100, 'cost_pence' => 1, 'vat_bps' => 2000,
            'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->due([['product_id' => $foreign, 'quantity' => 1]])->assertStatus(422);
        \Illuminate\Support\Facades\Auth::logout();
        $this->postJson('/pos/checkout/amount-due', ['items' => [['product_id' => $this->case, 'quantity' => 1]]])->assertUnauthorized();
        $tech = User::create(['name' => 'Tech', 'email' => 'tech-due@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'technician', 'ra_status' => 'active']);
        $this->due([['product_id' => $this->case, 'quantity' => 1]], [], $tech)->assertForbidden();
        // No offers and no discounts: the amount due is the plain cart total.
        $this->assertSame(1200, $this->due([['product_id' => $this->case, 'quantity' => 1]])->assertOk()->json('total_pence'));
    }
}
