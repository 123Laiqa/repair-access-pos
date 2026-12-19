<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaCommercialSettings as C;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 19 Dec: every commercial figure is editable from Super Admin; nothing is hard-coded. */
class RaCommercialSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $shop = $role === 'super_admin' ? null : RaShop::firstOrCreate(['slug' => 'cs-shop'], ['name' => 'CS Shop', 'contact_email' => 'cs@example.test', 'status' => 'approved']);
        return User::create(['name' => $role, 'email' => $role.'@cs.example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop?->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    public function test_agreed_figures_are_the_defaults(): void
    {
        $this->assertSame(500, C::get('marketplace_commission_bps'));
        $this->assertSame(85000, C::get('website_price_pence'));
        $this->assertSame(7500, C::get('trader_share_bps'));
        $this->assertSame(1500, C::get('trader_min_shop_monthly_pence'));
        $this->assertSame(100, C::get('retail_to_trade_job_bps'));
        $this->assertSame(30, C::get('plan_notice_days'));
        $this->assertFalse(C::get('marketplace_commission_on_deposits'));
        $this->assertNull(C::get('marketplace_repair_commission_bps'));
        $this->assertSame([200, 200, 300, 300, 10000, 100], [C::get('marketplace_voucher_pool_bps'), C::get('marketplace_first_purchase_bps'),
            C::get('marketplace_referral_inviter_pence'), C::get('marketplace_referral_invited_pence'), C::get('marketplace_referral_min_order_pence'), C::get('marketplace_returning_credit_bps')]);
        $this->assertSame('Not decided yet', C::show('white_label_fee_pence'));
        $this->assertSame('5%', C::show('marketplace_commission_bps'));
        $opts = C::websiteOptions();
        $this->assertSame([1, 2, 3], array_column($opts, 'instalments'));
        $this->assertSame([42500, 42500], $opts[1]['payments']);
        $this->assertSame([28334, 28333, 28333], $opts[2]['payments']);
        $this->assertContains('Free premium theme', $opts[0]['perks']);
        $this->assertSame([], $opts[2]['perks']);
    }

    public function test_only_super_admin_edits_and_every_change_is_logged(): void
    {
        $this->actingAs($this->user('owner'))->get('/admin/commercial-settings')->assertForbidden();
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->get('/admin/commercial-settings')->assertOk()->assertSee('Commission on marketplace sales')->assertSee('Not decided yet');
        $this->actingAs($admin)->post('/admin/commercial-settings', ['marketplace_commission_bps' => '6.5', 'website_price_pence' => '900',
            'white_label_fee_pence' => '30', 'perk_verified_badge' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(650, C::get('marketplace_commission_bps'));
        $this->assertSame(90000, C::get('website_price_pence'));
        $this->assertSame(3000, C::get('white_label_fee_pence'));
        $this->assertFalse(C::get('perk_verified_badge'));
        $this->assertTrue(C::get('perk_free_premium_theme'), 'a yes/no setting not in the form is left alone');
        $this->assertSame(4, DB::table('ra_commercial_settings_audit')->count());
        $this->assertSame('500', DB::table('ra_commercial_settings_audit')->where('key', 'marketplace_commission_bps')->value('old_value'));
        $this->actingAs($admin)->post('/admin/commercial-settings', ['white_label_fee_pence' => ''])->assertSessionHasNoErrors();
        $this->assertNull(C::get('white_label_fee_pence'));
    }

    public function test_bad_values_are_refused(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post('/admin/commercial-settings', ['marketplace_commission_bps' => '150'])->assertSessionHasErrors('marketplace_commission_bps');
        $this->actingAs($admin)->post('/admin/commercial-settings', ['website_price_pence' => ''])->assertSessionHasErrors('website_price_pence');
        $this->actingAs($admin)->post('/admin/commercial-settings', ['website_max_instalments' => '6'])->assertSessionHasErrors('website_max_instalments');
        $this->actingAs($admin)->post('/admin/commercial-settings', ['trader_min_shop_monthly_pence' => '-5'])->assertSessionHasErrors('trader_min_shop_monthly_pence');
        $this->actingAs($admin)->post('/admin/commercial-settings', ['marketplace_voucher_pool_bps' => '6'])->assertSessionHasErrors('marketplace_voucher_pool_bps');
        $this->assertSame(500, C::get('marketplace_commission_bps'));
    }

    public function test_the_website_price_follows_the_setting_everywhere(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post('/admin/commercial-settings', ['website_price_pence' => '799'])->assertSessionHasNoErrors();
        config(['ra_trial.enabled' => true]);
        $this->get('/pricing')->assertOk()->assertSee('£799');
    }
}
