<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaPlatformBilling;
use App\Services\RaPlatformStore;
use App\Services\RaWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** 18 Dec build list item 8: invite buttons, referral credit, wallet and Stripe Connect trade payments. Synthetic data only. */
class RaWalletTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $trader; private User $traderOwner; private RaShop $shop; private User $owner; private User $manager; private User $cashier;
    private RaShop $other; private User $otherOwner; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true]);
        $this->trader = $this->makeShop('Sample Parts Trader', 'trade');
        $this->traderOwner = $this->user('owner', $this->trader->id);
        $this->shop = $this->makeShop('Sample Corner Repairs', 'retail');
        $this->owner = $this->user('owner', $this->shop->id);
        $this->manager = $this->user('manager', $this->shop->id);
        $this->cashier = $this->user('cashier', $this->shop->id);
        $this->other = $this->makeShop('Other Sample Shop', 'retail');
        $this->otherOwner = $this->user('owner', $this->other->id);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $this->trader->id, 'ra_shop_id' => $this->shop->id, 'pos_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        RaPlatformStore::$stripeFactory = null;
        parent::tearDown();
    }

    private function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    private function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function order(int $total = 10000, string $status = 'accepted'): int
    {
        return DB::table('ra_trade_orders')->insertGetId(['trader_shop_id' => $this->trader->id, 'buyer_shop_id' => $this->shop->id, 'placed_by' => $this->manager->id,
            'request_key' => Str::random(20), 'status' => $status, 'lines_count' => 1, 'total_pence' => $total, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_everything_stays_off_until_switched_on(): void
    {
        $this->actingAs($this->owner)->get('/pos/invite')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/wallet')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/wallet')->assertNotFound();
        $id = $this->order();
        $this->actingAs($this->manager)->post("/pos/trade-buying/orders/{$id}/pay")->assertNotFound();
        $page = $this->actingAs($this->manager)->get('/pos/trade-buying/orders')->assertOk();
        $page->assertDontSee('ra-invite-tip', false)->assertDontSee('by card');
        $this->assertSame(0, DB::table('ra_wallet_entries')->count());
    }

    public function test_invite_button_and_see_more_page_for_retailers_and_traders(): void
    {
        config(['ra_wallet.invites_enabled' => true]);
        $page = $this->actingAs($this->owner)->get('/pos/invite')->assertOk()->assertSee('Invite shops and get credit')
            ->assertSee('ra-invite-tip', false)->assertSee('ra-invite-nav', false)->assertSee('amount will be confirmed soon');
        $code = DB::table('ra_referral_codes')->where('ra_shop_id', $this->shop->id)->value('code');
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $code);
        $page->assertSee('ref='.$code, false);
        $this->actingAs($this->manager)->get('/pos/invite')->assertOk()->assertSee($code);
        $this->actingAs($this->cashier)->get('/pos/invite')->assertForbidden();

        $this->actingAs($this->traderOwner)->get('/pos/invite')->assertOk()->assertSee('Invite shops for free')
            ->assertSee('buy only from you')->assertSee(route('ra.trade-invites.index'), false);
        $this->assertFalse(DB::table('ra_referral_codes')->where('ra_shop_id', $this->trader->id)->exists());
    }

    public function test_referral_credit_after_the_first_month_once_super_admin_sets_an_amount(): void
    {
        config(['ra_wallet.invites_enabled' => true, 'ra_wallet.wallet_enabled' => true]);
        $code = RaWallet::codeFor($this->shop->id);
        $this->get('/register?ref='.strtolower($code))->assertOk()->assertSee('invited by another Repair Access shop');
        $this->post('/register', ['shop_name' => 'Sample Invited Shop', 'name' => 'Sample Owner', 'email' => 'invited@example.test',
            'password' => 'long-sample-password-1', 'password_confirmation' => 'long-sample-password-1', 'business_mode' => 'retail'])->assertRedirect();
        $newShop = (int) DB::table('ra_shops')->where('name', 'Sample Invited Shop')->value('id');
        $this->assertSame($this->shop->id, (int) DB::table('ra_shop_referrals')->where('referred_shop_id', $newShop)->value('referrer_shop_id'));

        // Self-referral, unknown codes and trader codes never count; a shop is only referred once.
        $this->assertFalse(RaWallet::attachReferral($this->shop->id, $code));
        $this->assertFalse(RaWallet::attachReferral($this->other->id, 'NOPE1234'));
        DB::table('ra_referral_codes')->insert(['ra_shop_id' => $this->trader->id, 'code' => 'TRADER01', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(RaWallet::attachReferral($this->other->id, 'TRADER01'));
        $this->assertFalse(RaWallet::attachReferral($newShop, RaWallet::codeFor($this->other->id)));

        // No amount set: nothing credited even after a month.
        DB::table('ra_shops')->where('id', $newShop)->update(['status' => 'approved']);
        $this->travel(32)->days();
        $this->assertSame(0, RaWallet::settleReferrals());

        // Super Admin sets £5; only Super Admin may.
        $this->actingAs($this->owner)->post('/admin/wallet/credit', ['credit' => '50'])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/wallet/credit', ['credit' => '5'])->assertRedirect();
        $this->assertSame(500, RaWallet::creditAmount());
        $this->actingAs($this->owner)->get('/pos/wallet')->assertOk()->assertSee('£5.00');
        $this->assertSame(0, RaWallet::settleReferrals(), 'settling twice never credits twice');
        $this->assertSame(500, (int) DB::table('ra_wallet_entries')->where('ra_shop_id', $this->shop->id)->where('kind', 'referral_credit')->sum('amount_pence'));
        $this->actingAs($this->owner)->get('/pos/invite')->assertOk()->assertSee('Credit added')->assertSee('Sample Invited Shop');
        $this->actingAs($this->admin)->get('/admin/wallet')->assertOk()->assertSee('Sample Invited Shop')->assertSee('credited');
    }

    public function test_referral_waits_for_a_month_and_approval(): void
    {
        config(['ra_wallet.invites_enabled' => true]);
        RaWallet::setCreditAmount($this->admin->id, 500);
        $new = $this->makeShop('Sample Pending Shop', 'retail');
        DB::table('ra_shops')->where('id', $new->id)->update(['status' => 'pending']);
        $this->assertTrue(RaWallet::attachReferral($new->id, RaWallet::codeFor($this->shop->id)));
        $this->travel(40)->days();
        $this->assertSame(0, RaWallet::settleReferrals(), 'not approved yet');
        DB::table('ra_shops')->where('id', $new->id)->update(['status' => 'approved', 'created_at' => now()->subDays(10)]);
        $this->assertSame(0, RaWallet::settleReferrals(), 'first month not over');
        $this->artisan('ra:wallet-referrals')->assertSuccessful();
        $this->assertSame(0, DB::table('ra_wallet_entries')->count());
    }

    public function test_connect_and_pay_a_trade_order_in_sample_mode_with_one_percent_commission(): void
    {
        config(['ra_wallet.wallet_enabled' => true]);
        $id = $this->order(12345);
        $this->actingAs($this->manager)->get('/pos/trade-buying/orders')->assertOk()->assertSee('Your supplier has not connected their payment account yet.');
        $this->actingAs($this->manager)->from('/pos/trade-buying/orders')->post("/pos/trade-buying/orders/{$id}/pay")->assertSessionHasErrors('payment');

        // Trader owner connects (sample mode); managers cannot open the wallet.
        $this->actingAs($this->traderOwner)->get('/pos/wallet')->assertOk()->assertSee('Sample mode')->assertSee('Connect with Stripe');
        $this->actingAs($this->manager)->get('/pos/wallet')->assertForbidden();
        $this->actingAs($this->traderOwner)->post('/pos/wallet/connect')->assertRedirect(route('ra.wallet.connected'));
        $this->assertSame('pending', RaWallet::account($this->trader->id)->status);
        $this->actingAs($this->traderOwner)->get('/pos/wallet/connected')->assertRedirect('/pos/wallet')->assertSessionHas('message', 'Your payment account is connected.');

        // Another shop cannot pay this order; the buyer can, once.
        $this->actingAs($this->otherOwner)->post("/pos/trade-buying/orders/{$id}/pay")->assertNotFound();
        $this->actingAs($this->manager)->get('/pos/trade-buying/orders')->assertOk()->assertSee('Pay £123.45 by card');
        $this->actingAs($this->manager)->post("/pos/trade-buying/orders/{$id}/pay")->assertRedirect(route('ra.wallet.trade-paid', $id));
        $p = RaWallet::payment($id);
        $this->assertSame(['paid', 123, 12222, 100], [$p->status, (int) $p->commission_pence, (int) $p->net_pence, (int) $p->commission_bps]);
        $this->actingAs($this->manager)->from('/pos/trade-buying/orders')->post("/pos/trade-buying/orders/{$id}/pay")->assertSessionHasErrors('payment');
        $this->assertSame(1, DB::table('ra_trade_payments')->count());

        $s = RaWallet::summary($this->trader->id);
        $this->assertSame([12345, 123, 12222, 0], [$s['earnings'], $s['commission'], $s['net'], $s['spendable']]);
        $this->actingAs($this->traderOwner)->get('/pos/wallet')->assertOk()->assertSee('£123.45')->assertSee('£122.22')->assertSee('Repair Access commission 1%');
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops/orders')->assertOk()->assertSee('you receive £122.22');
        $this->assertSame(0, DB::table('ra_wallet_entries')->where('ra_shop_id', $this->shop->id)->count());

        // Requested orders cannot be paid; Super Admin's commission rule replaces the 1% default.
        $requested = $this->order(5000, 'requested');
        $this->actingAs($this->manager)->from('/pos/trade-buying/orders')->post("/pos/trade-buying/orders/{$requested}/pay")->assertSessionHasErrors('payment');
        app(RaPlatformBilling::class)->saveRule($this->admin->id, 'trade_payment', null, '2.5', '0', now()->format('Y-m-d H:i'), 'Sample rate');
        $this->assertSame(250, RaWallet::commissionBps($this->trader->id));
        $this->assertSame(125, RaWallet::quote((object) ['trader_shop_id' => $this->trader->id, 'total_pence' => 5000])['commission']);
    }

    public function test_stripe_connect_sends_the_money_to_the_trader_with_the_commission_as_application_fee(): void
    {
        config(['ra_wallet.wallet_enabled' => true, 'ra_wallet.provider' => 'stripe']);
        $log = new \ArrayObject();
        RaPlatformStore::$stripeFactory = fn () => (object) [
            'accounts' => new class($log) { public function __construct(private $log) {}
                public function create($p, $o = []) { $this->log['account'] = [$p, $o]; return (object) ['id' => 'acct_sample1']; }
                public function retrieve($id) { return (object) ['id' => $id, 'charges_enabled' => true]; } },
            'accountLinks' => new class($log) { public function __construct(private $log) {}
                public function create($p) { $this->log['link'] = $p; return (object) ['url' => 'https://connect.stripe.test/onboard']; } },
            'checkout' => (object) ['sessions' => new class($log) { public function __construct(private $log) {}
                public function create($p, $o = []) { $this->log['session'] = $p; return (object) ['id' => 'cs_sample1', 'url' => 'https://checkout.stripe.test/pay']; }
                public function retrieve($id) { return (object) ['id' => $id, 'payment_status' => $this->log['paid'] ?? 'unpaid', 'amount_total' => 20000]; } }],
        ];
        $this->actingAs($this->traderOwner)->post('/pos/wallet/connect')->assertRedirect('https://connect.stripe.test/onboard');
        $this->assertSame(['express', 'GB', (string) $this->trader->id], [$log['account'][0]['type'], $log['account'][0]['country'], $log['account'][0]['metadata']['ra_shop_id']]);
        $this->actingAs($this->traderOwner)->get('/pos/wallet/connected')->assertRedirect('/pos/wallet');
        $this->assertSame(['active', 'acct_sample1'], [RaWallet::account($this->trader->id)->status, RaWallet::account($this->trader->id)->stripe_account_id]);

        $id = $this->order(20000);
        $this->actingAs($this->manager)->post("/pos/trade-buying/orders/{$id}/pay")->assertRedirect('https://checkout.stripe.test/pay');
        $this->assertSame(200, $log['session']['payment_intent_data']['application_fee_amount']);
        $this->assertSame('acct_sample1', $log['session']['payment_intent_data']['transfer_data']['destination']);
        $this->assertSame(20000, $log['session']['line_items'][0]['price_data']['unit_amount']);

        // Not paid yet at Stripe: nothing recorded. Paid: recorded once.
        $this->actingAs($this->manager)->get("/pos/trade-buying/orders/{$id}/paid")->assertSessionHas('message', fn ($m) => str_contains($m, 'not had confirmation'));
        $this->assertSame('pending', RaWallet::payment($id)->status);
        $log['paid'] = 'paid';
        $this->actingAs($this->otherOwner)->get("/pos/trade-buying/orders/{$id}/paid");
        $this->assertSame('pending', RaWallet::payment($id)->status, 'another shop cannot confirm it');
        $this->actingAs($this->manager)->get("/pos/trade-buying/orders/{$id}/paid")->assertSessionHas('message', fn ($m) => str_contains($m, 'is paid'));
        $this->actingAs($this->manager)->get("/pos/trade-buying/orders/{$id}/paid");
        $this->assertSame(2, DB::table('ra_wallet_entries')->where('ra_shop_id', $this->trader->id)->count());
        $this->assertSame(19800, RaWallet::summary($this->trader->id)['net']);
    }

    public function test_wallet_credit_pays_subscriptions_first_unless_switched_off(): void
    {
        config(['ra_wallet.wallet_enabled' => true]);
        DB::table('ra_wallet_entries')->insert(['ra_shop_id' => $this->shop->id, 'kind' => 'referral_credit', 'amount_pence' => 500, 'source_type' => 'referral',
            'source_id' => 1, 'description' => 'Invite credit', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['wallet' => 0, 'card' => 300], RaWallet::splitSubscription($this->other->id, 300));
        $this->assertSame(['wallet' => 300, 'card' => 0], RaWallet::splitSubscription($this->shop->id, 300, 'statement', 7));
        $this->assertSame(['wallet' => 300, 'card' => 0], RaWallet::splitSubscription($this->shop->id, 300, 'statement', 7), 'retry takes no more credit');
        $this->assertSame(['wallet' => 200, 'card' => 800], RaWallet::splitSubscription($this->shop->id, 1000, 'statement', 8));
        $this->assertSame(0, RaWallet::spendable($this->shop->id));

        $this->actingAs($this->owner)->post('/pos/wallet/subscriptions', ['use_for_subscriptions' => '0'])->assertRedirect('/pos/wallet');
        DB::table('ra_wallet_entries')->insert(['ra_shop_id' => $this->shop->id, 'kind' => 'adjustment', 'amount_pence' => 400, 'source_type' => 'admin',
            'source_id' => 1, 'description' => 'Sample adjustment', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['wallet' => 0, 'card' => 300], RaWallet::splitSubscription($this->shop->id, 300, 'statement', 9));
        $this->actingAs($this->manager)->post('/pos/wallet/subscriptions', ['use_for_subscriptions' => '1'])->assertForbidden();
    }

    public function test_sample_mode_is_refused_on_production(): void
    {
        config(['ra_wallet.wallet_enabled' => true]);
        $this->app['env'] = 'production';
        $this->expectException(ValidationException::class);
        RaWallet::connectUrl($this->trader->id, $this->traderOwner->id, 'https://example.test/a', 'https://example.test/b');
    }
}
