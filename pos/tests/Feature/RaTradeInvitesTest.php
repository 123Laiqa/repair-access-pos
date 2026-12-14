<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaTradeInvites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Trade POS invited shops (staging approval 14 Dec): invite, owner set-up, trader till pause, free core POS. Synthetic data only. */
class RaTradeInvitesTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $trader; protected User $owner; protected User $manager; protected User $cashier;
    protected RaShop $rival; protected User $rivalOwner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.send_email' => false]);
        $this->trader = RaShop::create(['name' => 'Sample Parts Trader', 'slug' => 'sample-trader', 'contact_email' => 't@example.test', 'status' => 'approved', 'business_mode' => 'trade']);
        RaBranch::create(['ra_shop_id' => $this->trader->id, 'name' => 'Warehouse counter', 'is_active' => true]);
        $this->owner = $this->user('owner', $this->trader->id);
        $this->manager = $this->user('manager', $this->trader->id);
        $this->cashier = $this->user('cashier', $this->trader->id);
        $this->rival = RaShop::create(['name' => 'Other Trader', 'slug' => 'other-trader', 'contact_email' => 'o@example.test', 'status' => 'approved', 'business_mode' => 'both']);
        $this->rivalOwner = $this->user('owner', $this->rival->id);
    }

    protected function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    protected function details(array $extra = []): array
    {
        return $extra + ['shop_name' => 'Sample High Street Repairs', 'owner_name' => 'Sam Sample', 'email' => 'Sam@Example.test', 'phone' => '0100 000 000', 'postcode' => 'ZZ1 1ZZ'];
    }

    /** Invites as the given user and returns the token from the one-time link shown to the trader. */
    protected function invite(?User $as = null, array $extra = []): string
    {
        $this->actingAs($as ?? $this->owner)->post('/pos/invited-shops', $this->details($extra))->assertRedirect('/pos/invited-shops')->assertSessionHasNoErrors();
        $link = session('invite_link');
        $this->assertNotNull($link, 'with email off the trader is given the link');
        return Str::afterLast($link, '/');
    }

    protected function guest(): static
    {
        $this->app['auth']->forgetGuards();
        return $this;
    }

    protected function accept(string $token, array $extra = [])
    {
        $this->guest();
        return $this->post('/trade-invite/'.$token, $extra + ['shop_name' => 'Sample High Street Repairs', 'owner_name' => 'Sam Sample', 'password' => 'NewOwner12345', 'password_confirmation' => 'NewOwner12345']);
    }

    public function test_switched_off_by_default_and_only_trader_managers_can_invite(): void
    {
        config(['ra_trade_invites.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/invited-shops')->assertNotFound();
        $this->guest()->get('/trade-invite/'.str_repeat('a', 48))->assertNotFound();

        config(['ra_trade_invites.enabled' => true]);
        $this->actingAs($this->cashier)->get('/pos/invited-shops')->assertForbidden();
        $retail = RaShop::create(['name' => 'Retail Only', 'slug' => 'retail-only', 'contact_email' => 'r@example.test', 'status' => 'approved', 'business_mode' => 'retail']);
        $this->actingAs($this->user('owner', $retail->id))->get('/pos/invited-shops')->assertForbidden();
        $this->actingAs($this->manager)->get('/pos/invited-shops')->assertOk()->assertSee('Invite a shop');
        $this->actingAs($this->owner)->get('/pos/invited-shops')->assertOk()->assertSee('Invited Shops');
    }

    public function test_invite_checks_for_existing_accounts_and_other_traders(): void
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/pos/invited-shops', $this->details(['email' => $this->cashier->email]))
            ->assertSessionHasErrors(['email' => 'This email belongs to a Repair Access account that is not an active shop owner, so no invite was sent. Invite the shop owner\'s email instead.']);
        $this->assertSame(0, DB::table('ra_trade_invites')->count());

        $this->invite();
        $row = DB::table('ra_trade_invites')->first();
        $this->assertSame('sam@example.test', $row->email, 'email stored in lower case');
        $this->assertSame(64, strlen($row->token_hash), 'only a hash of the link is stored');
        Mail::assertNothingOutgoing();

        $this->actingAs($this->owner)->post('/pos/invited-shops', $this->details())->assertSessionHasErrors(['email' => 'You have already invited this email. Use Resend on the invite instead.']);
        $this->actingAs($this->rivalOwner)->post('/pos/invited-shops', $this->details())->assertSessionHasErrors(['email' => 'Another trader has already invited this email to set up a new shop. Once that shop is set up you can invite it as an existing shop.']);
        $this->assertSame(1, DB::table('ra_trade_invites')->count());
        $this->actingAs($this->rivalOwner)->get('/pos/invited-shops'); // clears the failed form's kept input
        $this->actingAs($this->rivalOwner)->get('/pos/invited-shops')->assertOk()->assertDontSee('Sample High Street Repairs')->assertSee('No invited shops yet.');
    }

    public function test_owner_sets_up_their_own_account_and_gets_the_free_core_pos(): void
    {
        $token = $this->invite();
        $this->guest()->get('/trade-invite/'.$token)->assertOk()->assertSee('Sample Parts Trader has invited you')->assertSee('ZZ1 1ZZ', false);
        $this->assertNotNull(DB::table('ra_trade_invites')->value('opened_at'));
        $this->actingAs($this->owner)->get('/pos/invited-shops')->assertSee('Link opened');

        $this->accept($token, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->accept($token, ['shop_name' => 'Sam’s Repairs', 'postcode' => 'ZZ1 1ZZ'])->assertRedirect(route('ra.login'));

        $invite = DB::table('ra_trade_invites')->first();
        $shop = DB::table('ra_shops')->find($invite->ra_shop_id);
        $this->assertSame(['accepted', 'Sam’s Repairs', 'approved', 'retail'], [$invite->status, $shop->name, $shop->status, $shop->business_mode]);
        $this->assertNull($invite->token_hash);
        $owner = User::where('email', 'sam@example.test')->first();
        $this->assertSame(['owner', (int) $shop->id], [$owner->ra_role, (int) $owner->ra_shop_id]);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewOwner12345', $owner->password), 'the owner chose the password');
        $this->assertSame(1, DB::table('ra_branches')->where('ra_shop_id', $shop->id)->where('postcode', 'ZZ1 1ZZ')->count());
        $this->assertSame(0, DB::table('ra_shop_plans')->where('ra_shop_id', $shop->id)->count(), 'no POS plan, so the £20 charge can never run');
        $this->assertTrue((bool) DB::table('ra_trade_shop_links')->where('ra_shop_id', $shop->id)->where('trader_shop_id', $this->trader->id)->value('pos_enabled'));

        $this->accept($token)->assertNotFound();
        $this->assertSame(1, User::where('email', 'sam@example.test')->count(), 'the link works once');
        $this->actingAs($this->owner)->get('/pos/invited-shops')->assertSee('Set up')->assertSee('Sam’s Repairs')->assertSee('Pause till');
    }

    public function test_expired_cancelled_and_replaced_links_stop_working(): void
    {
        $first = $this->invite();
        $id = DB::table('ra_trade_invites')->value('id');
        $this->actingAs($this->owner)->post("/pos/invited-shops/invites/{$id}/resend")->assertRedirect();
        $second = Str::afterLast(session('invite_link'), '/');
        $this->assertNotSame($first, $second);
        $this->guest()->get('/trade-invite/'.$first)->assertNotFound();
        $this->assertSame(2, (int) DB::table('ra_trade_invites')->value('send_count'));

        $this->actingAs($this->rivalOwner)->post("/pos/invited-shops/invites/{$id}/cancel")->assertNotFound();
        $this->actingAs($this->owner)->post("/pos/invited-shops/invites/{$id}/cancel")->assertRedirect();
        $this->guest()->get('/trade-invite/'.$second)->assertNotFound();
        $this->assertSame('cancelled', DB::table('ra_trade_invites')->value('status'));

        $third = $this->invite(null, ['email' => 'late@example.test']);
        DB::table('ra_trade_invites')->where('email', 'late@example.test')->update(['expires_at' => now()->subMinute()]);
        $this->accept($third)->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/invited-shops')->assertSee('Link expired');
        $this->assertSame(0, User::where('email', 'late@example.test')->count());
    }

    public function test_trader_pauses_and_restores_only_its_own_invited_shops_till(): void
    {
        $this->accept($this->invite());
        $shop = (int) DB::table('ra_trade_invites')->value('ra_shop_id');
        $branch = (int) DB::table('ra_branches')->where('ra_shop_id', $shop)->value('id');
        $till = $this->user('cashier', $shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $till->id, 'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => 'CASE-9', 'name' => 'Sample Case', 'price_pence' => 900, 'cost_pence' => 100,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $sale = fn () => ['checkout_token' => (string) Str::uuid(), 'branch_id' => $branch, 'payment_method' => 'card_recorded', 'items' => [['product_id' => $product, 'quantity' => 1, 'serial' => '']]];

        $this->actingAs($this->rivalOwner)->post("/pos/invited-shops/{$shop}/pos", ['pos_enabled' => 0])->assertNotFound();
        $this->actingAs($this->cashier)->post("/pos/invited-shops/{$shop}/pos", ['pos_enabled' => 0])->assertForbidden();
        $this->actingAs($this->manager)->post("/pos/invited-shops/{$shop}/pos", ['pos_enabled' => 0])->assertRedirect();
        $this->assertTrue(RaTradeInvites::posPaused($shop));

        $this->actingAs($till)->get('/pos/checkout')->assertOk()->assertSee('New counter sales are paused for this shop');
        $this->actingAs($till)->post('/pos/checkout', $sale())
            ->assertSessionHasErrors(['items' => 'New counter sales are paused for this shop by the trader who invited it. Your records and other services are not affected.']);
        $this->assertSame(0, DB::table('ra_sales')->where('ra_shop_id', $shop)->count());
        $this->assertSame('approved', DB::table('ra_shops')->where('id', $shop)->value('status'), 'the account is not suspended');
        $this->assertSame('active', User::where('email', 'sam@example.test')->value('ra_status'));

        $this->actingAs($this->owner)->post("/pos/invited-shops/{$shop}/pos", ['pos_enabled' => 1])->assertRedirect();
        $this->actingAs($till)->post('/pos/checkout', $sale())->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_sales')->where('ra_shop_id', $shop)->count());
        $this->assertSame(2, DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->whereIn('action', ['trade_shop.pos_paused', 'trade_shop.pos_restored'])->count());

        // The trader's own counter is never affected by its invited shops.
        $this->assertFalse(RaTradeInvites::posPaused($this->trader->id));
        // Switching the feature off releases any pause (rollback is safe).
        DB::table('ra_trade_shop_links')->update(['pos_enabled' => false]);
        config(['ra_trade_invites.enabled' => false]);
        $this->assertFalse(RaTradeInvites::posPaused($shop));
    }

    public function test_accept_refuses_an_email_that_gained_an_account_meanwhile(): void
    {
        $token = $this->invite();
        User::create(['name' => 'Someone', 'email' => 'sam@example.test', 'password' => 'test-password-123456', 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->accept($token)->assertSessionHasErrors('email');
        $this->assertSame('sent', DB::table('ra_trade_invites')->value('status'));
        $this->assertSame(0, DB::table('ra_trade_shop_links')->count());
    }

    public function test_an_email_alone_is_enough_and_the_owner_completes_the_rest(): void
    {
        config(['ra_trade_invites.send_email' => true]);
        Mail::fake();
        $this->actingAs($this->owner)->post('/pos/invited-shops', ['email' => 'Only@Example.test'])->assertRedirect('/pos/invited-shops')->assertSessionHasNoErrors();
        $invite = DB::table('ra_trade_invites')->first();
        $this->assertSame('only@example.test', $invite->email);
        $this->assertSame('email', $invite->channel);
        $this->assertNull($invite->shop_name);
        $this->actingAs($this->owner)->get('/pos/invited-shops')->assertOk()->assertSee('Owner adds at sign-up');

        // the owner reviews the (empty) details and completes them; their sign-in email is the invited one
        $token = Str::random(48);
        DB::table('ra_trade_invites')->update(['token_hash' => hash('sha256', $token)]);
        $this->guest()->get('/trade-invite/'.$token)->assertOk()->assertSee('Set up your shop')->assertSee('only@example.test');
        $this->accept($token, ['shop_name' => '', 'email' => 'other@example.test'])->assertSessionHasErrors('shop_name');
        $this->accept($token, ['email' => 'other@example.test'])->assertRedirect('/login');
        $this->assertNotNull(User::where('email', 'only@example.test')->first(), 'an emailed invite keeps the invited address');
        $this->assertNull(User::where('email', 'other@example.test')->first());
        $this->assertSame('Sample High Street Repairs', DB::table('ra_trade_invites')->value('shop_name'));
    }

    public function test_a_shared_link_needs_no_email_and_links_the_shop_to_the_right_trader(): void
    {
        config(['ra_trade_invites.send_email' => true]);
        Mail::fake();
        $this->actingAs($this->owner)->post('/pos/invited-shops', ['shop_name' => 'Sample WhatsApp Shop'])->assertRedirect('/pos/invited-shops')->assertSessionHasNoErrors();
        $link = session('invite_link');
        $this->assertNotNull($link, 'a share invite always shows the link, even with email on');
        Mail::assertNothingOutgoing();
        $this->assertSame('share', DB::table('ra_trade_invites')->value('channel'));
        $page = $this->actingAs($this->owner)->get('/pos/invited-shops')->assertOk()->assertSee('Shared link');
        $this->actingAs($this->owner)->withSession(['invite_link' => $link])->get('/pos/invited-shops')->assertOk()
            ->assertSee('https://wa.me/?text=', false)->assertSee(rawurlencode($link), false);

        $token = Str::afterLast($link, '/');
        $this->guest()->get('/trade-invite/'.$token)->assertOk()->assertSee('Set up Sample WhatsApp Shop')->assertSee('name="email"', false);
        $this->accept($token, ['shop_name' => 'Sample WhatsApp Shop'])->assertSessionHasErrors('email');
        $this->accept($token, ['shop_name' => 'Sample WhatsApp Shop', 'email' => 'owner'.$this->rival->id.'@example.test'])->assertSessionHasErrors('email'); // existing account
        $this->accept($token, ['shop_name' => 'Sample WhatsApp Shop', 'email' => 'WhatsApp.Owner@Example.test'])->assertRedirect('/login');

        $user = User::where('email', 'whatsapp.owner@example.test')->first();
        $this->assertNotNull($user);
        $this->assertSame($this->trader->id, (int) DB::table('ra_trade_shop_links')->where('ra_shop_id', $user->ra_shop_id)->value('trader_shop_id'));
        $this->assertSame('whatsapp.owner@example.test', DB::table('ra_trade_invites')->value('email'));
        $this->guest()->get('/trade-invite/'.$token)->assertNotFound(); // single use
        $this->assertSame(0, DB::table('ra_shop_plans')->where('ra_shop_id', $user->ra_shop_id)->count());
    }
}
