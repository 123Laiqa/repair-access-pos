<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Delivery Methods card hub (switch off by default). Synthetic shop only. */
class RaDeliveryMethodsHubTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner; private User $manager; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Hub Phones', 'slug' => 'hub-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $make = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "hub-$role@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $make('owner'); $this->manager = $make('manager'); $this->cashier = $make('cashier');
        foreach (['retail-website', 'royal-mail', 'repair-packaging', 'repair-pickup-codes'] as $f)
            DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => RaShopFeatures::DEFAULT_PLAN, 'feature' => $f]);
    }

    public function test_hub_and_sidebar_link_stay_hidden_while_the_switch_is_off(): void
    {
        $this->actingAs($this->owner)->get('/pos/delivery-methods')->assertNotFound();
        $this->get('/pos/customers')->assertOk()->assertDontSee('Delivery Methods');
    }

    public function test_owner_sees_cards_with_guides_and_toggles_only_for_optional_features(): void
    {
        config(['ra_delivery_hub.enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/customers')->assertSee(route('ra.hub.delivery'), false);
        $page = $this->get(route('ra.hub.delivery'))->assertOk()
            ->assertSee('Website collection and UK delivery')->assertSee('Royal Mail Click &amp; Drop', false)
            ->assertSee('Postal repair packaging')->assertSee('Repair pickup codes')
            ->assertSee(route('ra.hub.delivery.guide', 'royal-mail'), false)->assertSee('Always available');
        $this->assertSame(3, substr_count($page->getContent(), 'name="return" value="delivery-methods"'));

        $this->get(route('ra.hub.delivery.guide', 'pickup-codes'))->assertOk()->assertSee('lock after five wrong tries');
        $this->get('/pos/delivery-methods/guide/nope')->assertNotFound();
    }

    public function test_switching_off_from_a_card_keeps_records_and_links_to_manage_features(): void
    {
        config(['ra_delivery_hub.enabled' => true]);
        $this->actingAs($this->owner)->post(route('ra.features.preference', 'repair-packaging'), ['enabled' => 0, 'return' => 'delivery-methods'])
            ->assertRedirect(route('ra.hub.delivery'));
        $this->assertFalse(RaShopFeatures::allows($this->shop, 'repair-packaging'));
        $this->get(route('ra.hub.delivery'))->assertSee('Feature preference saved.')->assertSee('See all features in Manage Features')
            ->assertSee('Switched off. Turn it on to use it.');
        // Without the return marker the old Manage Features redirect is unchanged.
        $this->post(route('ra.features.preference', 'repair-packaging'), ['enabled' => 1])->assertRedirect(route('ra.features.shop'));
    }

    public function test_manager_can_view_but_not_switch_and_cashier_is_kept_out(): void
    {
        config(['ra_delivery_hub.enabled' => true]);
        $page = $this->actingAs($this->manager)->get(route('ra.hub.delivery'))->assertOk()->assertSee('Royal Mail Click &amp; Drop', false)
            ->assertDontSee('Website collection and UK delivery');
        $this->assertStringNotContainsString('name="return" value="delivery-methods"', $page->getContent());
        $this->post(route('ra.features.preference', 'royal-mail'), ['enabled' => 0, 'return' => 'delivery-methods'])->assertForbidden();
        $this->actingAs($this->cashier)->get(route('ra.hub.delivery'))->assertForbidden();
    }
}
