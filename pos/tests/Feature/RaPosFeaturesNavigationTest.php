<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** POS-01 Manage Features, POS-02 wind-down and VAT behaviour, POS-03 sidebar destinations, POS-04 price shortcuts. */
class RaPosFeaturesNavigationTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $shopB; private int $branch; private User $owner; private User $cashier; private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        $mk = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "syn-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->shop = $mk('a'); $this->shopB = $mk('b');
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Alpha', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shopB, 'name' => 'Beta', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $u = fn ($s, $role, $e) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $e, 'password' => bcrypt('synthetic-' . $e), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->owner = $u($this->shop, 'owner', 'o@example.test');
        $this->cashier = $u($this->shop, 'cashier', 'c@example.test');
        $this->ownerB = $u($this->shopB, 'owner', 'ob@example.test');
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function toggle(string $feature, bool $on, array $extra = [])
    {
        return $this->actingAs($this->owner)->post("/pos/manage-features/{$feature}", ['enabled' => $on ? 1 : 0] + $extra);
    }

    public function test_groups_cover_every_feature_and_page_is_searchable(): void
    {
        $grouped = array_merge(...array_values(RaShopFeatures::GROUPS));
        $this->assertEqualsCanonicalizing(array_keys(RaShopFeatures::DEFINITIONS), $grouped);
        $html = $this->actingAs($this->owner)->get('/pos/manage-features')->assertOk()->getContent();
        foreach (['Repairs', 'Sales &amp; Stock', 'Storefront', 'Delivery', 'Marketplace', 'Customer Services', 'Search features', 'VAT controls', 'Changed by: shop owner',
            'Instant courier delivery', 'When off: no new jobs can start'] as $t) $this->assertStringContainsString($t, $html);
        $this->actingAs($this->cashier)->get('/pos/manage-features')->assertForbidden();
        // Existing tenants keep their effective settings: VAT controls entitled and on by default.
        $this->assertTrue(RaShopFeatures::allows($this->shop, 'retail-vat'));
    }

    public function test_dependencies_block_switching_off_a_needed_feature(): void
    {
        $this->toggle('retail-checkout', false)->assertSessionHasErrors('feature');
        $this->assertTrue(RaShopFeatures::allows($this->shop, 'retail-checkout'));
        foreach (['retail-accessories', 'retail-returns', 'retail-till'] as $f) $this->toggle($f, false);
        $this->toggle('retail-vat', false, ['confirmed' => 1]);
        $this->toggle('retail-checkout', false)->assertSessionHasNoErrors();
        $this->assertFalse(RaShopFeatures::allows($this->shop, 'retail-checkout'));
        $this->assertDatabaseHas('ra_audit_logs', ['action' => 'feature.preference_changed', 'ra_shop_id' => $this->shop]);
        $this->assertTrue(RaShopFeatures::allows($this->shopB, 'retail-checkout')); // other shop untouched
    }

    public function test_vat_switch_shows_impact_first_and_never_changes_tax(): void
    {
        DB::table('ra_tax_settings')->insert(['ra_shop_id' => $this->shop, 'vat_registration_status' => 'registered', 'default_vat_rate' => 20, 'margin_scheme_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->toggle('retail-vat', false)->assertOk()->assertSee('Tax on sales does not change')->assertSee('default rate 20%');
        $this->assertTrue(RaShopFeatures::allows($this->shop, 'retail-vat')); // nothing saved without confirmation
        $this->toggle('retail-vat', false, ['confirmed' => 1])->assertRedirect();
        $this->assertFalse(RaShopFeatures::allows($this->shop, 'retail-vat'));
        // Tax configuration itself is untouched; settings can be viewed but not changed; menu hides the links.
        $this->assertSame(1, DB::table('ra_tax_settings')->where('ra_shop_id', $this->shop)->where('default_vat_rate', 20)->count());
        $this->actingAs($this->owner)->get('/pos/tax-settings')->assertOk();
        $this->actingAs($this->owner)->post('/pos/tax-settings', ['vat_registration_status' => 'not_registered'])->assertForbidden();
        $this->actingAs($this->owner)->get('/pos')->assertDontSee('VAT Settings');
        $this->toggle('retail-vat', true);
        $this->actingAs($this->owner)->get('/pos')->assertSee('VAT Settings');
    }

    public function test_trade_and_corporate_wind_down_keep_existing_work(): void
    {
        $this->toggle('retail-trade', false);
        $this->actingAs($this->owner)->get('/pos/trade/jobs')->assertOk();                 // history stays
        $this->actingAs($this->owner)->get('/pos/trade/providers')->assertForbidden();     // no new bookings
        $this->actingAs($this->owner)->get('/pos/trade/jobs/create/1')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/trade/jobs/create/1')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/trade/offer')->assertForbidden();
        $nav = $this->actingAs($this->owner)->get('/pos')->getContent();
        $this->assertStringContainsString('Trade jobs (history)', $nav);
        $this->assertStringNotContainsString('Find Trade Providers', $nav);
        // Existing job actions pass the feature gate (they then hit the normal job checks).
        $r = $this->actingAs($this->owner)->post('/pos/trade/jobs/999999/note', ['note' => 'x']);
        $this->assertNotSame('This feature is not enabled for your shop.', $r->exception?->getMessage());

        $this->toggle('retail-corporate', false);
        $this->actingAs($this->owner)->get('/pos/corporate')->assertOk();                  // historical batches readable
        $this->actingAs($this->owner)->post('/pos/corporate/accounts', ['name' => 'New'])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/corporate/accounts/1/batches')->assertForbidden();
        $r2 = $this->actingAs($this->owner)->post('/pos/corporate/batches/999999/custody');
        $this->assertNotSame('This feature is not enabled for your shop.', $r2->exception?->getMessage());
        $this->actingAs($this->owner)->get('/pos')->assertDontSee('Corporate Accounts');
    }

    public function test_sidebar_destinations_and_hubs(): void
    {
        $html = $this->actingAs($this->owner)->get('/pos')->assertOk()->getContent();
        foreach (['Website Management', 'Marketplace', 'Customer Services', 'Free Daily Marketing Tips'] as $t) $this->assertStringContainsString($t, $html);
        $this->assertStringNotContainsString('Website Domains</a>', $html); // folded into Website Management
        $this->actingAs($this->owner)->get('/pos/website-management')->assertOk()->assertSee('Services &amp; charges', false)->assertSee('Website domains');
        $m = $this->actingAs($this->owner)->get('/pos/marketplace')->assertOk();
        foreach (['Buy Parts &amp; Accessories', 'Buy Phones', 'Book Trade Repair', 'Website &amp; Marketing Services'] as $t) $m->assertSee($t, false);
        $m->assertSee('Not connected yet'); // no CRM connection configured in tests: honest state, no fake link
        $this->actingAs($this->cashier)->get('/pos/customer-services')->assertOk()->assertSee('Raise a Ticket')->assertSee('Coming soon');
        $this->actingAs($this->cashier)->get('/pos/marketplace')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/daily-tips')->assertOk()->assertSee('not connected yet');
        $this->actingAs($this->cashier)->get('/pos/website-management')->assertForbidden();
    }

    public function test_price_shortcuts_are_contextual_and_permissioned(): void
    {
        $this->actingAs($this->owner)->get('/pos/repairs/fast/new')->assertOk()->assertSee('Manage Repair Prices')->assertSee('target="_blank"', false);
        $this->actingAs($this->owner)->get('/pos/checkout?channel=accessories')->assertOk()->assertSee('Manage Accessory Prices');
        $this->actingAs($this->owner)->get('/pos/checkout')->assertOk()->assertSee('Manage Sale Prices');
        $this->actingAs($this->owner)->get('/pos/catalog?tab=intakes')->assertOk()->assertSee('Manage Buyback Prices');
        // A cashier can sell but cannot edit prices: no shortcut, prices still shown.
        $this->actingAs($this->cashier)->get('/pos/repairs/fast/new')->assertOk()->assertDontSee('Manage Repair Prices');
    }
}
