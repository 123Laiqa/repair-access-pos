<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaMailboxPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sets_mailbox_price_and_trial_while_charging_stays_off(): void
    {
        $shop = RaShop::create(['name' => 'Alpha Phones', 'slug' => 'alpha-shop', 'contact_email' => 'a@example.test', 'status' => 'approved']);
        $owner = User::create(['name' => 'Alpha Owner', 'email' => 'a-owner@example.test', 'password' => 'test-password-123456',
            'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'test-password-123456',
            'ra_role' => 'super_admin', 'ra_status' => 'active']);

        $this->assertFalse((bool) config('ra_business_email.charging_enabled'), 'charging is off by default');
        $this->actingAs($owner)->get('/admin/mailbox-settings')->assertForbidden();
        $this->actingAs($owner)->post('/admin/mailbox-settings', ['price' => '2', 'trial_days' => 30])->assertForbidden();

        $this->actingAs($admin)->get('/admin/mailbox-settings')->assertOk()->assertSee('Mailbox charging is off.')
            ->assertSee('Shops can create mailboxes without being charged.')->assertSee('Price per mailbox a month');
        $this->actingAs($admin)->from('/admin/mailbox-settings')->post('/admin/mailbox-settings', ['price' => '-1', 'trial_days' => 30])->assertSessionHasErrors('price');
        $this->actingAs($admin)->from('/admin/mailbox-settings')->post('/admin/mailbox-settings', ['price' => '2', 'trial_days' => 999])->assertSessionHasErrors('trial_days');

        $this->actingAs($admin)->post('/admin/mailbox-settings', ['price' => '2.50', 'trial_days' => 30])->assertRedirect('/admin/mailbox-settings')
            ->assertSessionHas('message', fn ($m) => str_contains($m, 'Charging is still off'));
        $this->actingAs($admin)->post('/admin/mailbox-settings', ['price' => '', 'trial_days' => 14])->assertRedirect();
        $this->assertSame(1, DB::table('ra_mailbox_pricing')->count());
        $row = DB::table('ra_mailbox_pricing')->first();
        $this->assertSame([null, 14], [$row->price_pence, (int) $row->trial_days]);
        $this->actingAs($admin)->post('/admin/mailbox-settings', ['price' => '3', 'trial_days' => 7]);
        $this->assertSame(300, (int) DB::table('ra_mailbox_pricing')->value('price_pence'));
        $this->actingAs($admin)->get('/admin/mailbox-settings')->assertSee('£3.00 a month per mailbox, 7 days free');
        $this->assertSame(3, DB::table('ra_audit_logs')->where('action', 'email.mailbox_pricing_saved')->count());
        $this->actingAs($admin)->get('/admin/mailbox-settings')->assertSee('Mailbox settings</a>', false);
    }
}
