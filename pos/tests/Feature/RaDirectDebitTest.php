<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaCommercialSettings;
use App\Services\RaDirectDebit;
use App\Services\RaPlatformStore;
use App\Services\RaThemeStore;
use App\Services\RaTradeBuying;
use App\Services\RaTradeCommission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Direct Debit mandates, collections with card backup, the 1% trade commission and Direct Debit perks. Synthetic data, fake Stripe. */
class RaDirectDebitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $owner; private User $manager; private RaShop $shop;
    public array $calls = [];
    public string $sessionStatus = 'complete';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['ra_direct_debit.enabled' => true, 'ra_direct_debit.collections' => false, 'ra_direct_debit.perks' => false, 'ra_direct_debit.trade_commission' => false]);
        $this->admin = User::create(['name' => 'SA', 'email' => 'dd-sa@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->shop = $this->makeShop('DD Sample Shop');
        $this->owner = $this->user('owner', $this->shop->id);
        $this->manager = $this->user('manager', $this->shop->id);
        DB::table('ra_platform_stripe_settings')->insert(['mode' => 'test', 'secret_key_encrypted' => Crypt::encryptString('sk_test_'.str_repeat('d', 20)),
            'charging_enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $t = $this;
        RaPlatformStore::$stripeFactory = fn () => new class($t) {
            public $customers; public $checkout; public $paymentIntents;
            public function __construct($t)
            {
                $rec = fn ($name, $ret) => new class($t, $name, $ret) {
                    public function __construct(private $t, private $name, private $ret) {}
                    public function create($p, $o = []) { $this->t->calls[] = [$this->name, $p, $o]; return ($this->ret)($p); }
                    public function retrieve($id, $p = []) { return ($this->ret)(['retrieve' => $id]); }
                };
                $this->customers = $rec('customer', fn () => (object) ['id' => 'cus_dd1']);
                $this->checkout = new \stdClass();
                $this->checkout->sessions = $rec('session', fn ($p) => isset($p['retrieve']) ? json_decode(json_encode([
                    'id' => $p['retrieve'], 'status' => $t->sessionStatus, 'metadata' => ['ra_dd_shop' => (string) $t->shopId()],
                    'setup_intent' => ['status' => 'succeeded', 'mandate' => 'mandate_dd1', 'payment_method' => ['id' => 'pm_bacs1', 'bacs_debit' => ['last4' => '6789', 'sort_code' => '108800']]],
                ])) : (object) ['id' => 'cs_dd1', 'url' => 'https://checkout.stripe.test/dd']);
                $n = 0;
                $this->paymentIntents = $rec('pi', function () use (&$n) { $n++; return (object) ['id' => 'pi_dd'.$n]; });
            }
        };
    }

    protected function tearDown(): void
    {
        RaPlatformStore::$stripeFactory = null;
        parent::tearDown();
    }

    public function shopId(): int { return $this->shop->id; }

    private function makeShop(string $name): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved']);
    }

    private function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'-dd@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function activeMandate(int $shop): void
    {
        DB::table('ra_dd_mandates')->insert(['ra_shop_id' => $shop, 'stripe_customer_id' => 'cus_x'.$shop, 'payment_method_id' => 'pm_bacs'.$shop,
            'mandate_id' => 'mandate_'.$shop, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function chargingOn(): void
    {
        config(['ra_direct_debit.collections' => true]);
        DB::table('ra_platform_stripe_settings')->update(['charging_enabled' => 1]);
    }

    private function statement(int $shop, int $pence): int
    {
        return DB::table('ra_platform_statements')->insertGetId(['ra_shop_id' => $shop, 'period' => '2026-11', 'total_pence' => $pence, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function hook(string $type, array $o): void
    {
        app(RaPlatformStore::class)->handle($type, $o);
    }

    public function test_switched_off_hides_pages_and_only_the_owner_sets_up_a_mandate(): void
    {
        config(['ra_direct_debit.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/billing/how-you-pay')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/direct-debit')->assertNotFound();
        $this->assertFalse(RaDirectDebit::perk($this->shop->id, 'verified_badge'));
        config(['ra_direct_debit.enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/billing/how-you-pay')->assertForbidden();
        $this->actingAs($this->owner)->get('/admin/direct-debit')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/billing/how-you-pay')->assertOk()->assertSee('Set up Direct Debit')->assertSee('Direct Debit perks');
        $this->actingAs($this->admin)->get('/admin/direct-debit')->assertOk()->assertSee('Collections are off');
    }

    public function test_mandate_setup_on_stripe_then_confirmed_and_activated_by_webhooks(): void
    {
        $this->actingAs($this->owner)->post('/pos/billing/direct-debit')->assertRedirect('https://checkout.stripe.test/dd');
        $session = collect($this->calls)->firstWhere(0, 'session')[1];
        $this->assertSame('setup', $session['mode']);
        $this->assertSame(['bacs_debit'], $session['payment_method_types']);
        $this->assertSame('setting_up', RaDirectDebit::mandate($this->shop->id)->status);
        // A session for another shop changes nothing.
        $this->sessionStatus = 'open';
        $this->assertFalse(app(RaDirectDebit::class)->confirm($this->shop->id, 'cs_dd1'));
        $this->sessionStatus = 'complete';
        $this->hook('checkout.session.completed', ['id' => 'cs_dd1', 'mode' => 'setup', 'metadata' => ['ra_dd_shop' => (string) $this->shop->id]]);
        $m = RaDirectDebit::mandate($this->shop->id);
        $this->assertSame(['pending', '6789', 'mandate_dd1'], [$m->status, $m->bank_last4, $m->mandate_id]);
        $this->assertFalse(RaDirectDebit::active($this->shop->id));
        $this->hook('mandate.updated', ['id' => 'mandate_dd1', 'status' => 'active']);
        $this->assertTrue(RaDirectDebit::active($this->shop->id));
        $this->actingAs($this->owner)->get('/pos/billing/how-you-pay')->assertOk()->assertSee('Account ending 6789');
        // Already set up: a second start is refused.
        $this->actingAs($this->owner)->post('/pos/billing/direct-debit')->assertSessionHasErrors('direct_debit');
        $this->assertSame('direct_debit', RaDirectDebit::preference($this->shop->id));
        $this->actingAs($this->owner)->post('/pos/billing/how-you-pay', ['method' => 'card'])->assertRedirect();
        $this->assertSame('card', RaDirectDebit::preference($this->shop->id));
    }

    public function test_statement_collected_only_when_switched_on_and_card_backup_after_a_failed_first_debit(): void
    {
        $this->activeMandate($this->shop->id);
        $st = $this->statement($this->shop->id, 4800);
        $this->assertSame(['statements' => 0, 'commission' => 0], app(RaDirectDebit::class)->run());   // collections off
        $this->assertSame(0, DB::table('ra_dd_collections')->count());
        $this->chargingOn();
        $this->assertSame(1, app(RaDirectDebit::class)->run()['statements']);
        $this->assertSame(0, app(RaDirectDebit::class)->run()['statements']);   // never twice for the same statement
        $c = DB::table('ra_dd_collections')->first();
        $this->assertSame(['bacs_debit', 'processing', 4800], [$c->method, $c->status, (int) $c->amount_pence]);
        $this->assertTrue((bool) $c->first_for_mandate);
        // Paying the same statement by card while the debit runs is refused.
        DB::table('ra_shop_plans')->insert(['ra_shop_id' => $this->shop->id, 'plan' => 'pos_monthly', 'status' => 'active', 'monthly_pence' => 2000,
            'trial_ends_on' => now()->toDateString(), 'first_charge_on' => now()->toDateString(), 'payment_gateway' => 'stripe', 'payment_mode' => 'live',
            'payment_method_ref' => 'pm_card1', 'payment_customer_ref' => 'cus_card1', 'terms_version' => 'v1', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post('/pos/billing/'.$st.'/pay')->assertSessionHasErrors('billing');
        // First debit fails: the mandate is flagged for a manual check and the saved card is tried once.
        $this->hook('payment_intent.payment_failed', ['id' => $c->payment_intent_id, 'metadata' => ['ra_dd_collection_id' => (string) $c->id], 'last_payment_error' => ['message' => 'Account closed']]);
        $this->assertTrue((bool) RaDirectDebit::mandate($this->shop->id)->needs_check);
        $card = DB::table('ra_dd_collections')->where('method', 'card')->first();
        $this->assertSame([(int) $c->id, 'processing'], [(int) $card->fallback_of, $card->status]);
        $this->assertSame('pm_card1', collect($this->calls)->where(0, 'pi')->last()[1]['payment_method']);
        // A wrong amount never marks the statement paid.
        $this->hook('payment_intent.succeeded', ['id' => $card->payment_intent_id, 'amount_received' => 100, 'metadata' => ['ra_dd_collection_id' => (string) $card->id]]);
        $this->assertSame('open', DB::table('ra_platform_statements')->find($st)->status);
        $this->hook('payment_intent.succeeded', ['id' => $card->payment_intent_id, 'amount_received' => 4800, 'metadata' => ['ra_dd_collection_id' => (string) $card->id]]);
        $this->assertSame('paid', DB::table('ra_platform_statements')->find($st)->status);
    }

    public function test_keep_it_free_or_card_preference_stops_collections(): void
    {
        $this->activeMandate($this->shop->id);
        $this->statement($this->shop->id, 2000);
        $this->chargingOn();
        RaDirectDebit::setPreference($this->shop->id, 'card', $this->owner->id);
        $this->assertSame(0, app(RaDirectDebit::class)->run()['statements']);
        RaDirectDebit::setPreference($this->shop->id, 'direct_debit', $this->owner->id);
        DB::table('ra_platform_flags')->insert(['key' => \App\Services\RaKeepFree::KEY, 'value' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(app(RaDirectDebit::class)->collecting());
        $this->assertSame(0, app(RaDirectDebit::class)->run()['statements']);
    }

    public function test_trade_commission_accrues_at_one_percent_pauses_and_collects_at_the_threshold(): void
    {
        config(['ra_direct_debit.trade_commission' => true]);
        $buyer = $this->makeShop('DD Buyer Shop');
        $order = fn (int $total, string $status = 'requested') => DB::table('ra_trade_orders')->insertGetId(['trader_shop_id' => $this->shop->id, 'buyer_shop_id' => $buyer->id,
            'placed_by' => $this->owner->id, 'request_key' => Str::random(32), 'status' => $status, 'lines_count' => 1, 'total_pence' => $total, 'created_at' => now(), 'updated_at' => now()]);
        // No mandate while "needs Direct Debit" is ticked: the trader is paused.
        $this->assertNotNull(RaTradeCommission::pauseReason($this->shop->id));
        $this->activeMandate($this->shop->id);
        $this->assertNull(RaTradeCommission::pauseReason($this->shop->id));
        $a = $order(1234550);
        app(RaTradeBuying::class)->decide($this->shop->id, $this->owner->id, $a, ['decision' => 'accepted']);
        $row = DB::table('ra_trade_order_commissions')->where('trade_order_id', $a)->first();
        $this->assertSame([100, 12346], [(int) $row->rate_bps, (int) $row->amount_pence]);   // 1%, rounded to the penny
        $b = $order(5000);
        app(RaTradeBuying::class)->decide($this->shop->id, $this->owner->id, $b, ['decision' => 'rejected']);
        $this->assertSame(1, DB::table('ra_trade_order_commissions')->count());   // declined orders accrue nothing
        // Collections off: nothing is taken.
        $this->assertSame(0, app(RaTradeCommission::class)->collectDue());
        $this->chargingOn();
        $this->assertSame(0, app(RaTradeCommission::class)->collectDue());   // £123.46 is under £200 this month
        $c = $order(1000000);
        app(RaTradeBuying::class)->decide($this->shop->id, $this->owner->id, $c, ['decision' => 'accepted']);
        $this->assertSame(1, app(RaTradeCommission::class)->collectDue());
        $coll = DB::table('ra_dd_collections')->where('kind', 'commission')->first();
        $this->assertSame(22346, (int) $coll->amount_pence);
        // Debit and card backup both fail (no card saved): the commission returns to the wallet.
        $this->hook('payment_intent.payment_failed', ['id' => $coll->payment_intent_id, 'metadata' => ['ra_dd_collection_id' => (string) $coll->id]]);
        $this->assertSame(2, DB::table('ra_trade_order_commissions')->where('status', 'accrued')->count());
        // Unpaid well past month end and the pause days: new orders to this trader pause.
        DB::table('ra_trade_order_commissions')->update(['created_at' => now()->subMonths(2)]);
        $this->assertNotNull(RaTradeCommission::pauseReason($this->shop->id));
        $this->assertSame(1, app(RaTradeCommission::class)->collectDue());   // second attempt gets its own reference
        $coll2 = DB::table('ra_dd_collections')->where('kind', 'commission')->orderByDesc('id')->first();
        $this->hook('payment_intent.succeeded', ['id' => $coll2->payment_intent_id, 'amount_received' => 22346, 'metadata' => ['ra_dd_collection_id' => (string) $coll2->id]]);
        $this->assertSame(2, DB::table('ra_trade_order_commissions')->where('status', 'collected')->count());
        $this->assertNull(RaTradeCommission::pauseReason($this->shop->id));
    }

    public function test_perks_need_the_switch_the_setting_and_an_active_mandate(): void
    {
        $other = $this->makeShop('DD No Mandate Shop');
        $this->activeMandate($this->shop->id);
        $this->assertFalse(RaDirectDebit::perk($this->shop->id, 'free_premium_theme'));   // RA_DD_PERKS off
        config(['ra_direct_debit.perks' => true]);
        $this->assertTrue(RaDirectDebit::perk($this->shop->id, 'verified_badge'));
        $this->assertFalse(RaDirectDebit::perk($other->id, 'verified_badge'));
        $this->assertFalse(RaDirectDebit::perk($this->shop->id, 'unknown'));
        DB::table('ra_commercial_settings')->updateOrInsert(['key' => 'perk_verified_badge'], ['value' => '0']);
        $this->assertFalse(RaDirectDebit::perk($this->shop->id, 'verified_badge'));
        // Free first premium design.
        DB::table('ra_theme_prices')->insert(['slug' => 'dd-premium', 'price_pence' => 5000, 'tier' => 'premium', 'created_at' => now(), 'updated_at' => now()]);
        $t = ['slug' => 'dd-premium', 'name' => 'DD Premium', 'tier' => 'premium'];
        $q = RaThemeStore::quote($this->shop->id, $t);
        $theme = collect($q['lines'])->firstWhere('key', 'theme');
        $this->assertSame(0, $theme['pence']);
        $this->assertStringContainsString('free with Direct Debit', $theme['label']);
        $this->assertSame(5000, collect(RaThemeStore::quote($other->id, $t)['lines'])->firstWhere('key', 'theme')['pence']);
    }
}
