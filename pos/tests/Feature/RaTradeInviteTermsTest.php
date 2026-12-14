<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Staging addendum 14 Dec: Super Admin sets the core POS price of each trader's invitations. Synthetic data; nothing is charged. */
class RaTradeInviteTermsTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $trader; protected User $owner; protected RaShop $rival; protected User $rivalOwner; protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.send_email' => false]);
        $this->trader = $this->makeShop('Sample Pricing Trader', 'trade');
        $this->owner = $this->user('owner', $this->trader->id);
        $this->rival = $this->makeShop('Other Pricing Trader', 'both');
        $this->rivalOwner = $this->user('owner', $this->rival->id);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
    }

    protected function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    protected function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    protected function setTerms(RaShop $trader, string $tier, ?string $custom = null, bool $allowed = true)
    {
        return $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/traders/'.$trader->id, array_filter(['tier' => $tier, 'custom_pounds' => $custom, 'invites_allowed' => $allowed ? '1' : null], fn ($v) => $v !== null));
    }

    /** Invites as the trader (plus any extra fields) and returns [invite id, token]. */
    protected function invite(?User $as = null, array $extra = []): array
    {
        $this->actingAs($as ?? $this->owner)->post('/pos/invited-shops', $extra + ['email' => Str::random(8).'@example.test'])->assertSessionHasNoErrors();
        return [(int) DB::table('ra_trade_invites')->max('id'), Str::afterLast(session('invite_link'), '/')];
    }

    protected function accept(string $token, array $extra = [])
    {
        $this->app['auth']->forgetGuards();
        return $this->post('/trade-invite/'.$token, $extra + ['shop_name' => 'Sample Shop', 'owner_name' => 'Sam', 'password' => 'NewOwner12345', 'password_confirmation' => 'NewOwner12345']);
    }

    public function test_free_by_default_and_the_owner_sees_free_before_accepting(): void
    {
        [$id, $token] = $this->invite();
        $this->assertSame(0, (int) DB::table('ra_trade_invites')->where('id', $id)->value('offer_monthly_pence'));
        $this->actingAs($this->owner)->get('/pos/invited-shops')->assertOk()->assertSee('Price of your invitations: <strong>Free</strong>', false);
        $this->app['auth']->forgetGuards();
        $this->get('/trade-invite/'.$token)->assertOk()->assertSee('Your price: Free')->assertSee('no monthly charge')->assertDontSee('name="accept_terms"', false);
        $this->accept($token)->assertRedirect('/login');
        $link = DB::table('ra_trade_shop_links')->first();
        $this->assertSame(0, (int) $link->core_monthly_pence);
        $this->assertNotNull($link->core_terms_accepted_at);
        $this->assertSame(0, DB::table('ra_shop_plans')->count(), 'no plan row, nothing billed');
    }

    public function test_discounted_standard_and_custom_offers_are_shown_and_must_be_accepted(): void
    {
        foreach ([['1000', null, 1000, '£10.00 per month'], ['1500', null, 1500, '£15.00 per month'], ['2000', null, 2000, '£20.00 per month'], ['custom', '12.50', 1250, '£12.50 per month']] as [$tier, $custom, $pence, $label]) {
            $this->travel(61)->seconds();   // the setup page allows 10 posts a minute
            $this->setTerms($this->trader, $tier, $custom)->assertRedirect('/admin/invited-shop-pricing')->assertSessionHasNoErrors();
            [$id, $token] = $this->invite();
            $this->assertSame($pence, (int) DB::table('ra_trade_invites')->where('id', $id)->value('offer_monthly_pence'));
            $this->app['auth']->forgetGuards();
            $this->get('/trade-invite/'.$token)->assertOk()->assertSee('Your price: '.$label)->assertSee('billed by Repair Access')
                ->assertSee('No payment is taken when you sign up')->assertSee('name="offer_pence" value="'.$pence.'"', false);
            $this->accept($token, ['offer_pence' => $pence])->assertSessionHasErrors('accept_terms');   // must tick
            $this->accept($token, ['offer_pence' => 0, 'accept_terms' => '1'])->assertSessionHasErrors('offer_pence'); // not the price shown
            $this->accept($token, ['offer_pence' => $pence, 'accept_terms' => '1', 'email' => null])->assertRedirect('/login');
            $shop = (int) DB::table('ra_trade_invites')->where('id', $id)->value('ra_shop_id');
            $this->assertSame($pence, (int) DB::table('ra_trade_shop_links')->where('ra_shop_id', $shop)->value('core_monthly_pence'));
        }
        $this->setTerms($this->trader, 'custom', '600')->assertSessionHasErrors('custom_pounds');   // over the £500 ceiling
        $this->setTerms($this->trader, 'custom')->assertSessionHasErrors('custom_pounds');
        $this->setTerms($this->trader, '1234')->assertSessionHasErrors('tier');
        $this->assertSame(0, DB::table('ra_shop_plans')->count(), 'recording only: no plan row, nothing billed');
    }

    public function test_only_super_admin_sets_prices_and_the_trader_cannot_change_the_amount(): void
    {
        $this->actingAs($this->owner)->get('/admin/invited-shop-pricing')->assertForbidden();
        $this->setTerms($this->trader, '1500');
        $this->actingAs($this->owner)->post('/admin/invited-shop-pricing/traders/'.$this->trader->id, ['tier' => '0', 'invites_allowed' => '1'])->assertForbidden();
        // amounts posted by the trader are ignored
        [$id] = $this->invite(null, ['offer_monthly_pence' => 0, 'offer_pence' => 0, 'tier' => '0']);
        $this->assertSame(1500, (int) DB::table('ra_trade_invites')->where('id', $id)->value('offer_monthly_pence'));
        $this->actingAs($this->owner)->post('/admin/invited-shop-pricing/invites/'.$id, ['tier' => '0'])->assertForbidden();
        $this->assertSame(1500, (int) DB::table('ra_trade_invites')->where('id', $id)->value('offer_monthly_pence'));

        // Super Admin can switch a trader's invitations off
        $this->setTerms($this->trader, '1500', null, false);
        $this->actingAs($this->owner)->post('/pos/invited-shops', ['email' => 'blocked@example.test'])->assertSessionHasErrors('email');
        $this->actingAs($this->owner)->get('/pos/invited-shops')->assertOk()->assertSee('has not enabled invitations');
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'trade_invite.terms_changed')->count());

        // feature off: the admin page is gone
        config(['ra_trade_invites.enabled' => false]);
        $this->actingAs($this->admin)->get('/admin/invited-shop-pricing')->assertNotFound();
    }

    public function test_per_shop_override_is_isolated_and_a_changed_price_is_shown_again(): void
    {
        $this->setTerms($this->trader, '2000');
        $this->setTerms($this->rival, '1000');
        [$a, $tokenA] = $this->invite();
        [$b] = $this->invite();
        [$c] = $this->invite($this->rivalOwner);

        // the owner of A opened the page at £20; Super Admin then discounts only A
        $this->app['auth']->forgetGuards();
        $this->get('/trade-invite/'.$tokenA)->assertOk()->assertSee('£20.00 per month');
        $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/invites/'.$a, ['tier' => 'custom', 'custom_pounds' => '7.5'])->assertSessionHasNoErrors();
        $this->assertSame([750, 2000, 1000], array_map(fn ($id) => (int) DB::table('ra_trade_invites')->where('id', $id)->value('offer_monthly_pence'), [$a, $b, $c]));
        $this->assertSame('override', DB::table('ra_trade_invites')->where('id', $a)->value('offer_source'));
        $this->actingAs($this->admin)->get('/admin/invited-shop-pricing')->assertOk()->assertSee('£7.50 per month')->assertSee('(set for this shop)');

        // the old price posted from the open page is refused and the new one shown
        $this->accept($tokenA, ['offer_pence' => 2000, 'accept_terms' => '1'])->assertSessionHasErrors(['offer_pence' => 'The price for this invite has changed to £7.50 per month. Please review it and accept again.']);
        $this->assertSame('sent', DB::table('ra_trade_invites')->where('id', $a)->value('status'));
        $this->accept($tokenA, ['offer_pence' => 750, 'accept_terms' => '1'])->assertRedirect('/login');

        // accepted offers are never repriced, and changing a trader's default leaves open invites as they are
        $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/invites/'.$a, ['tier' => '0'])->assertSessionHasErrors('tier');
        $this->setTerms($this->trader, '0');
        $this->assertSame(750, (int) DB::table('ra_trade_shop_links')->value('core_monthly_pence'));
        $this->assertSame(2000, (int) DB::table('ra_trade_invites')->where('id', $b)->value('offer_monthly_pence'));
        // back to the trader's (new) default
        $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/invites/'.$b, ['tier' => 'default'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('ra_trade_invites')->where('id', $b)->value('offer_monthly_pence'));
    }

    public function test_existing_plans_are_never_touched(): void
    {
        $existing = $this->makeShop('Sample Paying Shop', 'retail');
        $plan = ['ra_shop_id' => $existing->id, 'plan' => 'pos_monthly', 'status' => 'active', 'monthly_pence' => 2000, 'trial_ends_on' => '2026-11-01',
            'first_charge_on' => '2026-11-01', 'payment_gateway' => 'stripe', 'payment_mode' => 'test', 'terms_version' => 'v1', 'created_at' => now(), 'updated_at' => now()];
        DB::table('ra_shop_plans')->insert($plan);
        $before = (array) DB::table('ra_shop_plans')->first();

        $this->setTerms($this->trader, '1000');
        [$id, $token] = $this->invite();
        $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/invites/'.$id, ['tier' => '1500']);
        $this->accept($token, ['offer_pence' => 1500, 'accept_terms' => '1'])->assertRedirect('/login');
        // an existing account's email still cannot be invited (no supplier-only link to existing shops yet)
        $this->actingAs($this->owner)->post('/pos/invited-shops', ['email' => 'owner'.$this->rival->id.'@example.test'])->assertSessionHasErrors('email');

        $this->assertSame($before, (array) DB::table('ra_shop_plans')->first());
        $this->assertSame(1, DB::table('ra_shop_plans')->count());
    }
}
