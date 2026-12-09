<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Checkout screen: gift card, loyalty points and seller controls appear only when the shop switches those features on. Synthetic data. */
class RaCheckoutTenderScreenTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private RaBranch $other; private User $owner; private User $cashier; private User $elsewhere;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'CT Shop', 'slug' => 'ct-shop', 'contact_email' => 'ct@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'CT Owner', 'email' => 'ct-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'CT Branch', 'is_active' => true]);
        $this->other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'CT Other', 'is_active' => true]);
        $this->cashier = User::create(['name' => 'CT Cashier', 'email' => 'ct-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->elsewhere = User::create(['name' => 'CT Elsewhere', 'email' => 'ct-else@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert([
            ['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()],
            ['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->other->id, 'user_id' => $this->elsewhere->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('ra_products')->insert(['ra_shop_id' => $this->shop->id, 'sku' => 'CT-1', 'name' => 'Case', 'price_pence' => 1200, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function on(string ...$features): void
    {
        foreach ($features as $f) DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => $f], ['enabled' => true]);
    }

    public function test_controls_hidden_when_features_are_off(): void
    {
        $html = $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->getContent();
        $this->assertStringNotContainsString('value="gift_card"', $html);
        $this->assertStringNotContainsString('value="loyalty_points"', $html);
        $this->assertStringNotContainsString('name="sold_by_user_id"', $html);
        $this->assertStringNotContainsString('id="ra-gift-box"', $html);
    }

    public function test_controls_shown_when_features_are_on_and_sellers_carry_their_branches(): void
    {
        $this->on('gift-cards', 'loyalty-points', 'staff-commissions');
        $html = $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->getContent();
        $this->assertStringContainsString('<option value="gift_card"', $html);
        $this->assertStringContainsString('<option value="loyalty_points"', $html);
        $this->assertStringContainsString('name="gift_card_code"', $html);
        $this->assertStringContainsString('name="redeem_points"', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$this->cashier->id.'" data-branches="'.$this->branch->id.'" selected/', $html);
        $this->assertStringContainsString('value="'.$this->owner->id.'" data-branches="all"', $html);
        $this->assertStringContainsString('value="'.$this->elsewhere->id.'" data-branches="'.$this->other->id.'"', $html);
    }

    public function test_other_shop_staff_never_listed_as_sellers(): void
    {
        $this->on('staff-commissions');
        $shop2 = RaShop::create(['name' => 'CT2', 'slug' => 'ct2', 'contact_email' => 'ct2@example.test', 'status' => 'approved']);
        User::create(['name' => 'Stranger Seller', 'email' => 'ct2@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop2->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->assertDontSee('Stranger Seller');
    }
}
