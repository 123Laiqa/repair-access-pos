<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The header order-alert poller only renders when the shop may use website order alerts. Synthetic data only. */
class RaOrderAlertPollerGateTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Poll Phones', 'slug' => 'poll-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'Main', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'poll-owner@fix.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
    }

    public function test_switch_off_renders_no_poller_and_no_unread_link(): void
    {
        $this->actingAs($this->owner)->get('/pos/customers')->assertOk()
            ->assertDontSee('data-order-alerts', false)->assertDontSee('class="ra-order-alert"', false);
        $this->getJson(route('ra.storefront.order-alerts'))->assertForbidden();
    }

    public function test_switch_on_renders_the_poller_and_it_answers(): void
    {
        foreach (['retail-website', 'website-order-alerts'] as $f) {
            DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => \App\Support\RaShopFeatures::DEFAULT_PLAN, 'feature' => $f]);
        }
        $this->actingAs($this->owner)->get('/pos/customers')->assertOk()->assertSee('data-order-alerts', false);
        $this->getJson(route('ra.storefront.order-alerts'))->assertOk()->assertJson(['unread' => 0]);
        $this->get(route('ra.storefront.inbox'))->assertOk()->assertSee('Show my unread orders');
    }
}
