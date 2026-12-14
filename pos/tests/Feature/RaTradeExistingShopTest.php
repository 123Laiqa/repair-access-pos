<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaTradeInvites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Staging brief 14 Dec (03:08): existing POS shops accept a trader as supplier; optional sponsorship needs the trader's
 * Super Admin permission and the owner's own tick; the owner can switch back to direct management at once. Synthetic data only.
 */
class RaTradeExistingShopTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $trader; protected User $traderOwner; protected RaShop $shop; protected User $shopOwner; protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.send_email' => false]);
        $this->trader = $this->makeShop('Sample Supplier Trader', 'trade');
        $this->traderOwner = $this->user('owner', $this->trader->id, 'trader-owner@example.test');
        $this->shop = $this->makeShop('Sample Existing Retailer', 'retail');
        $this->shopOwner = $this->user('owner', $this->shop->id, 'Retail-Owner@example.test');
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        // The existing shop's paid plan, add-on preference and stock: none of it may change.
        DB::table('ra_shop_plans')->insert(['ra_shop_id' => $this->shop->id, 'plan' => 'pos_monthly', 'status' => 'active', 'monthly_pence' => 2000,
            'trial_ends_on' => '2026-11-01', 'first_charge_on' => '2026-11-01', 'payment_gateway' => 'stripe', 'payment_mode' => 'test', 'terms_version' => 't1',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'website', 'enabled' => true]);
    }

    protected function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    protected function user(string $role, int $shop, ?string $email = null): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $email ?? $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    /** Everything about the existing shop that a supplier link must leave alone. */
    protected function snapshot(): array
    {
        $rows = fn (string $t) => DB::table($t)->where('ra_shop_id', $this->shop->id)->get()->map(fn ($r) => (array) $r)->all();
        return ['shop' => (array) DB::table('ra_shops')->where('id', $this->shop->id)->first(), 'plans' => $rows('ra_shop_plans'),
            'features' => $rows('ra_feature_preferences'), 'products' => $rows('ra_products'), 'users' => DB::table('users')->where('ra_shop_id', $this->shop->id)->get()->map(fn ($r) => (array) $r)->all()];
    }

    protected function allowSponsorship(int $tier = 1000, bool $directSwitch = false): void
    {
        $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/traders/'.$this->trader->id, ['tier' => (string) $tier, 'invites_allowed' => '1', 'sponsored_transfers_allowed' => '1']
            + ($directSwitch ? ['direct_switch_allowed' => '1'] : []))->assertSessionHasNoErrors();
    }

    /** [invite, token] for an invite to the existing shop owner's email. */
    protected function inviteExisting(): array
    {
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops', ['email' => 'retail-owner@example.test'])->assertSessionHasNoErrors();
        $link = session('invite_link');
        $this->assertStringContainsString('/pos/supplier-invite/', $link);
        return [DB::table('ra_trade_invites')->orderByDesc('id')->first(), Str::afterLast($link, '/')];
    }

    public function test_supplier_only_acceptance_has_no_billing_till_or_stock_effect(): void
    {
        $before = $this->snapshot();
        [$invite, $token] = $this->inviteExisting();
        $this->assertSame('existing', $invite->kind);
        $this->assertSame($this->shop->id, (int) $invite->target_shop_id);
        $this->assertFalse((bool) $invite->sponsor_offered, 'sponsorship is off by default');
        $this->assertSame('Sample Existing Retailer', $invite->shop_name);

        $this->actingAs($this->shopOwner)->get('/pos/supplier-invite/'.$token)->assertOk()
            ->assertSee('Accept Sample Supplier Trader as my supplier')->assertSee('does not see your stock')->assertDontSee('name="sponsor"', false);
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token)->assertRedirect('/pos/trade-supplier')->assertSessionHasNoErrors();

        $link = DB::table('ra_trade_shop_links')->where('ra_shop_id', $this->shop->id)->first();
        $this->assertSame('supplier', $link->kind);
        $this->assertNull($link->core_monthly_pence);
        $this->assertNull($link->sponsored_at);
        $this->assertSame('accepted', DB::table('ra_trade_invites')->where('id', $invite->id)->value('status'));
        $this->assertNull(DB::table('ra_trade_invites')->where('id', $invite->id)->value('token_hash'));
        $this->assertSame($before, $this->snapshot(), 'shop, plan, add-ons, stock and users unchanged');

        // The trader cannot pause a supplier-only shop's till, even if the flag were off.
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/'.$this->shop->id.'/pos', ['pos_enabled' => 0])
            ->assertSessionHasErrors(['pos_enabled' => 'This shop manages its own till: you are its supplier only.']);
        DB::table('ra_trade_shop_links')->where('id', $link->id)->update(['pos_enabled' => false]);
        $this->assertFalse(RaTradeInvites::posPaused($this->shop->id));
        $this->assertNull(RaTradeInvites::repairProviderFor($this->shop->id), 'repair booking choice unchanged');
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops')->assertOk()->assertSee('Shop manages its own till')->assertSee('You are their supplier')
            ->assertDontSee('Pause till');
        $this->actingAs($this->shopOwner)->get('/pos/trade-supplier')->assertOk()->assertSee('Supplier only')->assertDontSee('Switch now');
    }

    public function test_the_link_is_only_for_the_signed_in_owner_of_that_shop(): void
    {
        [, $token] = $this->inviteExisting();
        $this->app['auth']->forgetGuards();
        $this->get('/pos/supplier-invite/'.$token)->assertRedirect('/auth/login');
        $manager = $this->user('manager', $this->shop->id);
        $other = $this->makeShop('Another Retailer', 'retail');
        foreach ([$manager, $this->user('owner', $other->id), $this->traderOwner] as $u) {
            $this->actingAs($u)->get('/pos/supplier-invite/'.$token)->assertStatus($u->ra_role === 'owner' ? 404 : 403);
            $this->actingAs($u)->post('/pos/supplier-invite/'.$token)->assertStatus($u->ra_role === 'owner' ? 404 : 403);
        }
        $this->assertSame(0, DB::table('ra_trade_shop_links')->count());
        // A new-shop sign-up page never accepts an existing-shop link.
        $this->app['auth']->forgetGuards();
        $this->get('/trade-invite/'.$token)->assertNotFound();
    }

    public function test_sponsorship_needs_trader_permission_and_the_owners_separate_opt_in(): void
    {
        // Without Super Admin permission the owner cannot opt in, even by posting the field.
        [, $token] = $this->inviteExisting();
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token, ['sponsor' => '1', 'offer_pence' => 0])
            ->assertSessionHasErrors(['sponsor' => 'Sponsorship is not available for this invite.']);
        $this->assertSame(0, DB::table('ra_trade_shop_links')->count());
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/invites/'.DB::table('ra_trade_invites')->value('id').'/cancel');

        $this->allowSponsorship(1000);
        [$invite, $token] = $this->inviteExisting();
        $this->assertTrue((bool) $invite->sponsor_offered);
        $this->actingAs($this->shopOwner)->get('/pos/supplier-invite/'.$token)->assertOk()->assertSee('Optional: sponsorship')->assertSee('£10.00 per month')
            ->assertSee('name="sponsor"', false);
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token, ['sponsor' => '1', 'offer_pence' => 1000])
            ->assertSessionHasErrors(['accept_terms']);
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token, ['sponsor' => '1', 'offer_pence' => 500, 'accept_terms' => '1'])
            ->assertSessionHasErrors(['offer_pence']);

        // Super Admin withdraws the permission before the owner accepts: sponsorship is refused.
        $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/traders/'.$this->trader->id, ['tier' => '1000', 'invites_allowed' => '1']);
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token, ['sponsor' => '1', 'offer_pence' => 1000, 'accept_terms' => '1'])
            ->assertSessionHasErrors(['sponsor']);
        $this->allowSponsorship(1000);

        $before = $this->snapshot();
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token, ['sponsor' => '1', 'offer_pence' => 1000, 'accept_terms' => '1'])->assertSessionHasNoErrors();
        $link = DB::table('ra_trade_shop_links')->where('ra_shop_id', $this->shop->id)->first();
        $this->assertSame('sponsored', $link->kind);
        $this->assertSame(1000, (int) $link->core_monthly_pence);
        $this->assertNotNull($link->core_terms_accepted_at);
        $this->assertSame($before, $this->snapshot(), 'recorded only: plan and add-ons untouched, nothing charged');

        // Sponsored: the trader may pause and restore counter sales only.
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/'.$this->shop->id.'/pos', ['pos_enabled' => 0])->assertSessionHasNoErrors();
        $this->assertTrue(RaTradeInvites::posPaused($this->shop->id));
        $this->assertSame($before['features'], $this->snapshot()['features'], 'website and other add-ons stay on');
    }

    public function test_declining_sponsorship_still_gives_a_supplier_only_link(): void
    {
        $this->allowSponsorship(1500);
        [, $token] = $this->inviteExisting();
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token, ['offer_pence' => 1500])->assertSessionHasNoErrors();
        $link = DB::table('ra_trade_shop_links')->first();
        $this->assertSame('supplier', $link->kind);
        $this->assertNull($link->core_monthly_pence);
    }

    public function test_owner_switches_back_to_direct_management_immediately(): void
    {
        $this->allowSponsorship(0, true);
        [, $token] = $this->inviteExisting();
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token, ['sponsor' => '1', 'offer_pence' => 0])->assertSessionHasNoErrors();
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/'.$this->shop->id.'/pos', ['pos_enabled' => 0]);
        $this->assertTrue(RaTradeInvites::posPaused($this->shop->id));
        $manager = $this->user('manager', $this->shop->id);
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00', 'Europe/London'));
        $before = $this->snapshot();

        // Only the owner; a manager cannot, and the box must be ticked.
        $this->actingAs($manager)->post('/pos/trade-supplier/direct', ['confirm' => '1'])->assertForbidden();
        $this->actingAs($this->shopOwner)->get('/pos/trade-supplier')->assertOk()->assertSee('Paused by Sample Supplier Trader')->assertSee('Switch now')
            ->assertSee('£20.00 per month</strong> from today, 14 Dec 2026, with no new free trial', false);
        // The owner must confirm the price shown; a stale or missing price is refused.
        $this->actingAs($this->shopOwner)->post('/pos/trade-supplier/direct', ['confirm' => '1', 'direct_pence' => 1000])->assertSessionHasErrors(['confirm']);
        $this->actingAs($this->shopOwner)->post('/pos/trade-supplier/direct')->assertSessionHasErrors(['confirm']);
        $this->assertTrue(RaTradeInvites::posPaused($this->shop->id));

        $this->actingAs($this->shopOwner)->post('/pos/trade-supplier/direct', ['confirm' => '1', 'direct_pence' => 2000])->assertRedirect('/pos/trade-supplier')->assertSessionHasNoErrors();
        $link = DB::table('ra_trade_shop_links')->first();
        $this->assertSame('supplier', $link->kind);
        $this->assertTrue((bool) $link->pos_enabled);
        $this->assertNull($link->core_monthly_pence);
        $this->assertNotNull($link->direct_since);
        $this->assertSame($this->shopOwner->id, (int) $link->direct_by);
        $this->assertSame(2000, (int) $link->direct_monthly_pence);
        $this->assertSame(0, DB::table('ra_shop_plan_charges')->count(), 'nothing charged');
        $this->assertFalse(RaTradeInvites::posPaused($this->shop->id), 'counter sales restored at once');
        $this->assertSame($before, $this->snapshot(), 'account, records and paid services kept');
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/'.$this->shop->id.'/pos', ['pos_enabled' => 0])->assertSessionHasErrors(['pos_enabled']);
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'trade_supplier.direct_management')->count());
        $this->actingAs($this->shopOwner)->post('/pos/trade-supplier/direct', ['confirm' => '1', 'direct_pence' => 2000])->assertSessionHasErrors(['confirm']);
        Carbon::setTestNow();
    }

    public function test_without_super_admin_permission_there_is_no_self_service_switch(): void
    {
        $this->allowSponsorship(0);   // sponsorship on, switching back off (the default)
        [, $token] = $this->inviteExisting();
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token, ['sponsor' => '1', 'offer_pence' => 0])->assertSessionHasNoErrors();
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/'.$this->shop->id.'/pos', ['pos_enabled' => 0]);
        $before = $this->snapshot();
        $this->actingAs($this->shopOwner)->get('/pos/trade-supplier')->assertOk()->assertDontSee('Switch now')->assertSee('please contact Repair Access');
        $this->actingAs($this->shopOwner)->post('/pos/trade-supplier/direct', ['confirm' => '1', 'direct_pence' => 2000])
            ->assertSessionHasErrors(['confirm' => 'Switching to direct management is not available for your shop. Please contact Repair Access.']);
        $this->assertTrue(RaTradeInvites::posPaused($this->shop->id), 'an already paused till stays paused');
        $this->assertSame($before, $this->snapshot(), 'paid add-ons stay available');
        $this->assertSame('sponsored', DB::table('ra_trade_shop_links')->value('kind'));
    }

    public function test_an_invited_new_shop_can_also_go_direct(): void
    {
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops', ['email' => 'new-owner@example.test'])->assertSessionHasNoErrors();
        $token = Str::afterLast(session('invite_link'), '/');
        $this->app['auth']->forgetGuards();
        $this->post('/trade-invite/'.$token, ['shop_name' => 'Fresh Shop', 'owner_name' => 'Sam', 'password' => 'NewOwner12345', 'password_confirmation' => 'NewOwner12345']);
        $owner = User::where('email', 'new-owner@example.test')->firstOrFail();
        $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/traders/'.$this->trader->id, ['tier' => '0', 'invites_allowed' => '1', 'direct_switch_allowed' => '1']);
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/'.$owner->ra_shop_id.'/pos', ['pos_enabled' => 0])->assertSessionHasNoErrors();
        $this->actingAs($owner)->get('/pos/trade-supplier')->assertOk()->assertSee('Set up by your supplier');
        $this->actingAs($owner)->post('/pos/trade-supplier/direct', ['confirm' => '1', 'direct_pence' => 2000])->assertSessionHasNoErrors();
        $this->assertFalse(RaTradeInvites::posPaused((int) $owner->ra_shop_id));
    }

    public function test_existing_shop_invites_refuse_trade_shops_staff_and_already_linked_shops(): void
    {
        $other = $this->makeShop('Other Supplier', 'both');
        $otherOwner = $this->user('owner', $other->id);
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops', ['email' => $otherOwner->email])
            ->assertSessionHasErrors(['email' => 'This email belongs to a trade shop. Trade shops cannot be invited as retailers, so no invite was sent.']);
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops', ['email' => $this->user('cashier', $this->shop->id)->email])->assertSessionHasErrors(['email']);
        [, $token] = $this->inviteExisting();
        $this->actingAs($this->shopOwner)->post('/pos/supplier-invite/'.$token)->assertSessionHasNoErrors();
        // A second trader may now supply the same shop.
        $this->actingAs($otherOwner)->post('/pos/invited-shops', ['email' => 'retail-owner@example.test'])->assertSessionHasNoErrors();
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops', ['email' => 'retail-owner@example.test'])
            ->assertSessionHasErrors(['email' => 'This shop is already linked to you.']);
    }
}
