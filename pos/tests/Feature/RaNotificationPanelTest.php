<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaNotificationPanel;
use App\Support\RaSoundAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Notification bell panel. Synthetic shop data only; the switch is off by default. */
class RaNotificationPanelTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $other; private User $owner; private User $cashier; private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Bell Phones', 'slug' => 'bell-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->other = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market Hall', 'is_active' => 1] + $now);
        $make = fn ($role, $email) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $make('owner', 'bell-owner@fix.test');
        $this->cashier = $make('cashier', 'bell-cashier@fix.test');
        $this->tech = $make('technician', 'bell-tech@fix.test');
        foreach (['retail-website', 'website-order-alerts'] as $f) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => \App\Support\RaShopFeatures::DEFAULT_PLAN, 'feature' => $f]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->cashier->id] + $now);
    }

    private function order(int $branch, string $ref): int
    {
        return DB::table('ra_storefront_requests')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'request_key' => $ref, 'fingerprint' => $ref,
            'reference' => $ref, 'kind' => 'buy', 'status' => 'pending', 'customer_name' => 'Web Buyer', 'customer_email' => 'web@example.test',
            'customer_phone' => '07700900001', 'total_pence' => 1000, 'details' => '{}', 'email_state' => 'sent', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_switch_off_keeps_the_old_bell_and_the_routes_closed(): void
    {
        $this->actingAs($this->owner)->get('/pos/customers')->assertOk()->assertDontSee('data-ra-notify', false)->assertSee('class="ra-bell"', false);
        $this->get(route('ra.notifications.settings'))->assertNotFound();
        $this->assertSame(0, DB::table('ra_user_notifications')->count());
    }

    public function test_owner_gets_one_welcome_even_after_retries(): void
    {
        config(['ra_notification_panel.enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/customers')->assertOk()->assertSee('data-ra-notify', false)
            ->assertSee('Welcome to Repair Access')->assertSee('class="ra-notify-badge"', false);
        $this->get('/pos/customers')->assertOk();
        RaNotificationPanel::ensureWelcome($this->owner);
        $this->assertSame(1, DB::table('ra_user_notifications')->where('user_id', $this->owner->id)->count());

        $id = DB::table('ra_user_notifications')->where('user_id', $this->owner->id)->value('id');
        $this->get(route('ra.notifications.open', $id))->assertRedirect('/pos');
        $this->assertNotNull(DB::table('ra_user_notifications')->where('id', $id)->value('read_at'));
        $this->get('/pos/customers')->assertSee("You're all caught up.", false)->assertDontSee('class="ra-notify-badge"', false);
        $this->assertSame(1, DB::table('ra_user_notifications')->where('user_id', $this->owner->id)->count());

        // Staff don't get the signup welcome, and nobody can open someone else's notification.
        $this->actingAs($this->tech)->get('/pos/customers')->assertDontSee('Welcome to Repair Access');
        $this->get(route('ra.notifications.open', $id))->assertNotFound();
    }

    public function test_order_alerts_follow_branch_access_roles_and_read_state(): void
    {
        config(['ra_notification_panel.enabled' => true]);
        $this->order($this->branch, 'ORD-HIGH1');
        $this->order($this->other, 'ORD-MARKET1');

        $this->actingAs($this->cashier);
        $panel = RaNotificationPanel::panel($this->cashier);
        $titles = array_column($panel['items'], 'title');
        $this->assertContains('New website order ORD-HIGH1', $titles);
        $this->assertNotContains('New website order ORD-MARKET1', $titles);
        $this->assertSame(1, $panel['unread']);

        $owner = RaNotificationPanel::panel($this->owner);
        $this->assertSame(3, $owner['unread']); // welcome + both branches
        $this->assertSame(0, collect(RaNotificationPanel::panel($this->tech)['items'])->where('kind', 'website-order')->count());

        $this->post(route('ra.notifications.read-all'))->assertRedirect();
        $this->post(route('ra.notifications.read-all'))->assertRedirect(); // a retry changes nothing
        $this->assertSame(0, RaNotificationPanel::panel($this->cashier)['unread']);
        $this->assertSame(1, DB::table('ra_storefront_order_reads')->where('user_id', $this->cashier->id)->count());
        $this->assertSame(3, RaNotificationPanel::panel($this->owner)['unread']); // read state is per person
    }

    public function test_each_person_chooses_what_shows_and_sounds_start_silent(): void
    {
        $this->assertTrue(RaSoundAlerts::shopSays([], 'website-order', 0)); // unchanged while the panel is off
        config(['ra_notification_panel.enabled' => true]);
        $this->assertFalse(RaSoundAlerts::shopSays([], 'website-order', 0));
        $this->assertTrue(RaSoundAlerts::shopSays([0 => ['website-order' => true]], 'website-order', 0)); // an owner's choice still counts

        $this->order($this->branch, 'ORD-HIGH2');
        $this->actingAs($this->cashier)->get(route('ra.notifications.settings'))->assertOk()->assertSee('New website orders');
        $this->post(route('ra.notifications.settings.save'), ['in_bell' => ['website-order' => '0']])->assertRedirect(route('ra.notifications.settings'));
        $this->assertSame(0, RaNotificationPanel::panel($this->cashier)['unread']);
        $this->assertSame(1, RaNotificationPanel::panel($this->owner)['unread'] - 1); // the owner's bell is unaffected
    }
}
