<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Gift card, loyalty and commission screens: switched-off gating, role limits, shop isolation. Synthetic data. */
class RaRetailExtrasScreensTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $manager; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'RX Shop', 'slug' => 'rx-shop', 'contact_email' => 'rx@example.test', 'status' => 'approved']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'RX Branch', 'is_active' => true]);
        $mk = fn ($n, $role) => User::create(['name' => "RX $n", 'email' => "rx-$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
        $this->owner = $mk('owner', 'owner'); $this->manager = $mk('manager', 'manager'); $this->cashier = $mk('cashier', 'cashier');
        foreach ([$this->manager, $this->cashier] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function on(string ...$f): void
    {
        foreach ($f as $x) DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => $x], ['enabled' => true]);
    }

    public function test_pages_refused_while_switched_off(): void
    {
        $this->actingAs($this->owner)->get('/pos/gift-cards')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/loyalty/settings')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/commissions/report')->assertForbidden();
    }

    public function test_gift_card_page_for_staff_with_list_for_managers_only(): void
    {
        $this->on('gift-cards');
        DB::table('ra_gift_cards')->insert(['ra_shop_id' => $this->shop->id, 'issued_branch_id' => $this->branch->id, 'created_by' => $this->owner->id, 'code_hash' => str_repeat('a', 64), 'code_last4' => 'WXYZ', 'balance_pence' => 1500, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->cashier)->get('/pos/gift-cards')->assertOk()->assertSee('Sell a new card')->assertDontSee('…WXYZ')->assertDontSee('Cancel this card');
        $this->actingAs($this->manager)->get('/pos/gift-cards')->assertOk()->assertSee('…WXYZ')->assertDontSee('Cancel this card');
        $this->actingAs($this->owner)->get('/pos/gift-cards')->assertOk()->assertSee('Cancel this card');
        $this->actingAs($this->owner)->get('/pos/checkout')->assertSee(route('ra.gift-cards.index'), false);
    }

    public function test_loyalty_page_editable_by_owner_read_only_for_manager_refused_for_cashier(): void
    {
        $this->on('loyalty-points');
        $this->actingAs($this->owner)->get('/pos/loyalty/settings')->assertOk()->assertSee('Save rules')->assertSee('Correct points');
        $this->actingAs($this->manager)->get('/pos/loyalty/settings')->assertOk()->assertDontSee('Save rules')->assertSee('Only the shop owner can change these rules.');
        $this->actingAs($this->cashier)->get('/pos/loyalty/settings')->assertForbidden();
        $this->actingAs($this->owner)->getJson('/pos/loyalty/settings')->assertOk()->assertJsonStructure(['enabled', 'points_per_pound']);
    }

    public function test_commission_page_rules_for_owner_report_for_manager_and_isolated(): void
    {
        $this->on('staff-commissions');
        $this->actingAs($this->owner)->postJson('/pos/commissions/rules', ['rate_percent' => '5'])->assertCreated();
        $this->actingAs($this->owner)->get('/pos/commissions/report')->assertOk()->assertSee('Commission rates')->assertSee('Everyone (default)')->assertSee('5%');
        $this->actingAs($this->manager)->get('/pos/commissions/report')->assertOk()->assertSee('No commission in this period.')->assertDontSee('Commission rates');
        $this->actingAs($this->cashier)->get('/pos/commissions/report')->assertForbidden();
        $other = RaShop::create(['name' => 'RX2', 'slug' => 'rx2', 'contact_email' => 'rx2@example.test', 'status' => 'approved']);
        $stranger = User::create(['name' => 'Stranger', 'email' => 'rx2-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($stranger)->get('/pos/commissions/report')->assertForbidden();
    }
}
