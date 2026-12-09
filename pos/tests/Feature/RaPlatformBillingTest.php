<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPlatformBilling;
use App\Services\RaPlatformStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Super Admin commissions & billing through the platform's own Stripe. Synthetic shops, fake Stripe. */
class RaPlatformBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $ownerA; private User $ownerB; private int $shopA; private int $shopB; private int $branchA;
    public array $stripeCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00', 'Europe/London'));
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Billing $s", 'slug' => "billing-$s", 'contact_email' => "b-$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $shop('a'); $this->shopB = $shop('b');
        $this->branchA = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shopA, 'name' => 'A1', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($role, $shop) => User::query()->forceCreate(['name' => $role, 'email' => Str::random(8).'@example.test', 'password' => bcrypt('x-synthetic'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->admin = $mk('super_admin', null); $this->ownerA = $mk('owner', $this->shopA); $this->ownerB = $mk('owner', $this->shopB);
        $test = $this;
        RaPlatformStore::$stripeFactory = fn () => new class($test) {
            public object $checkout; public object $accounts;
            public function __construct($t) {
                $this->checkout = (object) ['sessions' => new class($t) { public function __construct(private $t) {}
                    public function create(array $p, array $o = []) { $this->t->stripeCalls[] = [$p, $o]; return (object) ['id' => 'cs_test_'.count($this->t->stripeCalls), 'url' => 'https://checkout.stripe.test/'.count($this->t->stripeCalls)]; } }];
                $this->accounts = new class { public function retrieve() { return (object) ['id' => 'acct_x', 'settings' => (object) ['dashboard' => (object) ['display_name' => 'Synthetic Platform']]]; } };
            }
        };
    }

    protected function tearDown(): void
    {
        RaPlatformStore::$stripeFactory = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rule(string $type, string $pct, string $fixed, ?int $shop = null): void
    {
        $this->actingAs($this->admin)->post('/admin/billing/rules', ['fee_type' => $type, 'ra_shop_id' => $shop, 'percentage' => $pct, 'fixed' => $fixed,
            'effective_from' => now()->format('Y-m-d\TH:i'), 'reason' => 'Synthetic test rate'])->assertSessionHasNoErrors();
    }

    public function test_only_super_admin_can_see_and_change_billing(): void
    {
        $this->actingAs($this->ownerA)->get('/admin/billing')->assertForbidden();
        $this->actingAs($this->ownerA)->post('/admin/billing/stripe', ['mode' => 'test'])->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/billing')->assertOk()->assertSee('Commissions &amp; billing', false)->assertSee('Trade repair commission');
        $this->actingAs($this->admin)->get('/pos/billing')->assertForbidden();
    }

    public function test_stripe_keys_are_encrypted_masked_and_mode_checked(): void
    {
        $sk = 'sk_test_'.str_repeat('A1b2', 6);
        $this->actingAs($this->admin)->post('/admin/billing/stripe', ['mode' => 'test', 'secret_key' => 'sk_live_'.str_repeat('Z', 24)])->assertSessionHasErrors('secret_key');
        $this->actingAs($this->admin)->post('/admin/billing/stripe', ['mode' => 'test', 'publishable_key' => 'pk_test_abc123', 'secret_key' => $sk, 'webhook_secret' => 'whsec_'.str_repeat('w', 20)])->assertSessionHasNoErrors();
        $row = DB::table('ra_platform_stripe_settings')->first();
        $this->assertStringNotContainsString($sk, json_encode($row));
        $this->assertSame($sk, app(RaPlatformBilling::class)->secret());
        $this->assertStringNotContainsString($sk, DB::table('ra_platform_billing_audit')->pluck('details')->implode(' '));
        $this->actingAs($this->admin)->get('/admin/billing')->assertOk()->assertDontSee($sk)->assertSee('sk_test_…A1b2', false);
        // Switching to live without a live key is refused; blank keeps the saved key.
        $this->actingAs($this->admin)->post('/admin/billing/stripe', ['mode' => 'live'])->assertSessionHasErrors('secret_key');
        $this->actingAs($this->admin)->post('/admin/billing/stripe', ['mode' => 'test', 'charging_enabled' => 1])->assertSessionHasNoErrors();
        $this->assertSame($sk, app(RaPlatformBilling::class)->secret());
        $this->assertTrue(app(RaPlatformBilling::class)->chargingEnabled());
        $this->actingAs($this->admin)->post('/admin/billing/stripe/check')->assertSessionHas('message', 'Connected to Synthetic Platform (test mode)');
    }

    public function test_rates_are_versioned_and_never_backdated(): void
    {
        $this->actingAs($this->admin)->post('/admin/billing/rules', ['fee_type' => 'online_payment', 'percentage' => '2', 'effective_from' => now()->subDay()->format('Y-m-d\TH:i'), 'reason' => 'x'])->assertSessionHasErrors('effective_from');
        $this->actingAs($this->admin)->post('/admin/billing/rules', ['fee_type' => 'monthly_subscription', 'percentage' => '2', 'effective_from' => now()->format('Y-m-d\TH:i'), 'reason' => 'x'])->assertSessionHasErrors('percentage');
        $this->rule('online_payment', '2.5', '0.20');
        Carbon::setTestNow(now()->addHour());
        $this->rule('online_payment', '3', '0');
        $this->rule('online_payment', '1.25', '0', $this->shopB);
        $b = app(RaPlatformBilling::class);
        $this->assertSame(300, (int) $b->ruleFor('online_payment', $this->shopA, now())->rate_bps);
        $this->assertSame(125, (int) $b->ruleFor('online_payment', $this->shopB, now())->rate_bps);
        $this->assertSame([250, 20], [(int) ($r = $b->ruleFor('online_payment', $this->shopA, now()->subMinutes(30)))->rate_bps, (int) $r->fixed_pence]);
        $this->assertSame(1, DB::table('ra_platform_fee_rules')->where('fee_type', 'online_payment')->whereNull('ra_shop_id')->whereNull('effective_until')->count());
    }

    public function test_charges_are_worked_out_once_and_paid_by_card(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 00:05', 'Europe/London'));
        $this->rule('monthly_subscription', '', '29.99');
        $this->rule('online_payment', '2', '0.20');
        $this->rule('online_booking', '', '0.50');
        $this->rule('monthly_subscription', '', '0', $this->shopB); // free for shop B
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00', 'Europe/London'));
        DB::table('ra_stripe_payment_attempts')->insert(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->branchA, 'user_id' => $this->ownerA->id, 'checkout_token' => (string) Str::uuid(),
            'request_hash' => str_repeat('a', 64), 'mode' => 'live', 'amount_pence' => 10000, 'currency' => 'gbp', 'cart_snapshot' => '[]', 'status' => 'verified_paid', 'paid_at' => now()->subDays(3), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stripe_payment_attempts')->insert(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->branchA, 'user_id' => $this->ownerA->id, 'checkout_token' => (string) Str::uuid(),
            'request_hash' => str_repeat('b', 64), 'mode' => 'test', 'amount_pence' => 5000, 'currency' => 'gbp', 'cart_snapshot' => '[]', 'status' => 'verified_paid', 'paid_at' => now()->subDays(2), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_storefront_requests')->insert(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->branchA, 'request_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('c', 64),
            'reference' => 'REP-SYNTH1', 'kind' => 'repair', 'customer_name' => 'Synthetic', 'customer_email' => 'c@example.test', 'customer_phone' => '07000000000', 'details' => '{}', 'created_at' => now()->subDay(), 'updated_at' => now()]);
        Carbon::setTestNow(now()->addMinutes(5));

        $this->actingAs($this->admin)->post('/admin/billing/charges', ['period' => '2026-12'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/billing/charges', ['period' => '2026-12'])->assertSessionHasNoErrors(); // again: no duplicates
        $a = DB::table('ra_platform_charges')->where('ra_shop_id', $this->shopA)->orderBy('id')->pluck('amount_pence', 'fee_type')->map(fn ($v) => (int) $v)->all();
        $this->assertSame(['monthly_subscription' => 2999, 'online_payment' => 220, 'online_booking' => 50], $a); // test-mode payment not charged
        $this->assertSame(0, DB::table('ra_platform_charges')->where('ra_shop_id', $this->shopB)->count());
        $st = DB::table('ra_platform_statements')->where('ra_shop_id', $this->shopA)->first();
        $this->assertSame(3269, (int) $st->total_pence);

        // Owner B cannot see or pay A's statement; card payment is off until switched on.
        $this->actingAs($this->ownerB)->post("/pos/billing/{$st->id}/pay")->assertSessionHasErrors();
        $this->actingAs($this->ownerA)->post("/pos/billing/{$st->id}/pay")->assertSessionHasErrors('billing');
        DB::table('ra_platform_stripe_settings')->insert(['mode' => 'test', 'secret_key_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('sk_test_'.str_repeat('q', 20)), 'charging_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->ownerB)->post("/pos/billing/{$st->id}/pay")->assertNotFound();
        $this->actingAs($this->ownerA)->get('/pos/billing')->assertOk()->assertSee('£32.69');

        // Waive a line before paying: the total follows.
        $booking = DB::table('ra_platform_charges')->where('fee_type', 'online_booking')->value('id');
        $this->actingAs($this->admin)->post("/admin/billing/charges/$booking/waive", ['reason' => 'Goodwill'])->assertSessionHasNoErrors();
        $this->assertSame(3219, (int) DB::table('ra_platform_statements')->where('id', $st->id)->value('total_pence'));

        $this->actingAs($this->ownerA)->post("/pos/billing/{$st->id}/pay")->assertRedirect('https://checkout.stripe.test/1');
        $this->assertSame(3219, $this->stripeCalls[0][0]['line_items'][0]['price_data']['unit_amount']);
        $session = DB::table('ra_platform_statements')->where('id', $st->id)->value('stripe_session_id');

        $store = app(RaPlatformStore::class);
        $store->handle('checkout.session.completed', ['id' => 'cs_wrong', 'payment_status' => 'paid', 'amount_total' => 3219, 'metadata' => ['ra_platform_statement_id' => (string) $st->id]]);
        $this->assertSame('open', DB::table('ra_platform_statements')->where('id', $st->id)->value('status'));
        $store->handle('checkout.session.completed', ['id' => $session, 'payment_status' => 'paid', 'amount_total' => 3219, 'payment_intent' => 'pi_x', 'metadata' => ['ra_platform_statement_id' => (string) $st->id]]);
        $store->handle('checkout.session.completed', ['id' => $session, 'payment_status' => 'paid', 'amount_total' => 3219, 'metadata' => ['ra_platform_statement_id' => (string) $st->id]]);
        $this->assertSame('paid', DB::table('ra_platform_statements')->where('id', $st->id)->value('status'));
        $this->assertSame(2, DB::table('ra_platform_charges')->where('status', 'paid')->count());
        $this->actingAs($this->admin)->post("/admin/billing/charges/$booking/waive", ['reason' => 'x'])->assertSessionHasNoErrors(); // already waived: no-op
        $sub = DB::table('ra_platform_charges')->where('fee_type', 'monthly_subscription')->value('id');
        $this->actingAs($this->admin)->post("/admin/billing/charges/$sub/waive", ['reason' => 'late'])->assertSessionHasErrors('charge');
    }

    public function test_wholesale_estimate_uses_the_commission_rule_when_no_rate_is_typed(): void
    {
        $this->rule('wholesale_order', '4.5', '');
        $this->assertSame(450, (int) app(RaPlatformBilling::class)->ruleFor('wholesale_order', $this->shopB, now())->rate_bps);
    }

    public function test_migration_rolls_back(): void
    {
        $m = require database_path('migrations/2026_12_09_100000_create_ra_platform_billing.php');
        $m->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('ra_platform_charges'));
        $this->assertNull(app(RaPlatformBilling::class)->settings()->id);
        $m->up();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('ra_platform_statements'));
    }
}
