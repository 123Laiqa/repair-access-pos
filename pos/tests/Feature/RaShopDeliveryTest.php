<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaShopDelivery;
use App\Services\RaSubscriptions;
use App\Services\RaTrialBilling;
use App\Services\RaWebsiteRenewal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Trial starts on delivery (owner's request, 18 Dec 2026): no payment until the shop is delivered to the customer, and
 * the trial starts on the delivery day, which a Super Admin sets. Synthetic data only.
 */
class RaShopDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    public array $charges = []; public array $results = ['succeeded'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:00', 'Europe/London'));   // day 1
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array', 'ra_trial.gateway' => 'simulated',
            'ra_trial.schedule' => 'advance_v2', 'ra_trial.billing_enabled' => true, 'ra_trial.start_on_delivery' => true,
            'mail.mailers.array' => ['transport' => 'array']]);
        $this->admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'admin-'.Str::random(6).'@example.test', 'password' => bcrypt('x-synthetic'),
            'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $t = $this;
        $gw = fn () => new class($t) implements \App\Services\Trial\PlanChargeGateway, \App\Services\Trial\PlanRefundGateway {
            public function __construct(private $t) {}
            public function charge(object $plan, int $pence, string $key): array
            {
                $this->t->charges[] = [$pence, $key];
                $r = $this->t->results[min(count($this->t->charges), count($this->t->results)) - 1];
                return ['status' => $r, 'ref' => 'pi_'.$key, 'error' => $r === 'succeeded' ? null : 'Card declined.'];
            }
            public function refund(object $plan, string $ref, int $pence, string $key): array
            {
                return ['status' => 'succeeded', 'ref' => 're_1', 'error' => null];
            }
        };
        RaSubscriptions::$gatewayFactory = $gw;
        RaTrialBilling::$chargerFactory = $gw;
    }

    protected function tearDown(): void
    {
        RaSubscriptions::$gatewayFactory = null;
        RaTrialBilling::$chargerFactory = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function day(int $n): CarbonImmutable
    {
        $d = CarbonImmutable::parse('2027-01-01', 'Europe/London')->addDays($n - 1);
        Carbon::setTestNow($d->setTime(9, 0));
        return $d;
    }

    private function runDay(int $n): void
    {
        $d = $this->day($n);
        app(RaSubscriptions::class)->run($d);
        app(RaTrialBilling::class)->run($d);
    }

    private function shop(string $name, string $schedule = 'advance_v2', bool $held = true): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner'.$shop.'@example.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $cols = $schedule === 'advance_v2' ? RaSubscriptions::planColumns(CarbonImmutable::now('Europe/London'))
            : ['schedule' => 'monthly_v1', 'trial_ends_on' => '2027-01-31', 'first_charge_on' => '2027-02-01'];
        DB::table('ra_shop_plans')->insert($cols + ['ra_shop_id' => $shop, 'plan' => 'pos_monthly', 'status' => 'trialing', 'monthly_pence' => 2000,
            'payment_gateway' => 'simulated', 'payment_mode' => 'simulated', 'payment_method_ref' => 'pm_sim_1', 'payment_method_label' => 'Test card ending 4242',
            'terms_version' => '2026-12-14', 'awaiting_delivery' => $held] + $now);
        return $shop;
    }

    private function plan(int $shop): object { return DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first(); }
    private function owner(int $shop): User { return User::where('ra_shop_id', $shop)->where('ra_role', 'owner')->sole(); }

    public function test_switch_is_off_by_default(): void
    {
        $this->assertStringContainsString("'start_on_delivery' => (bool) env('RA_TRIAL_START_ON_DELIVERY', false)", file_get_contents(config_path('ra_trial.php')));
        config(['ra_trial.start_on_delivery' => false]);
        $this->assertFalse(RaShopDelivery::enabled());
        $this->assertFalse(RaShopDelivery::adminVisible(), 'no Super Admin page while off and nothing waits');
        $this->actingAs($this->admin)->get(route('ra.admin.billing.delivery'))->assertNotFound();
    }

    public function test_signup_with_the_switch_on_waits_for_delivery_and_is_never_charged_before_it(): void
    {
        $email = 'held@example.test';
        $this->post('/start-trial', ['shop_name' => 'Synthetic Held', 'slug' => 'synthetic-held', 'business_mode' => 'retail', 'owner_name' => 'Sam Sample',
            'email' => $email, 'phone' => '07000 000000', 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password', 'terms' => '1'])
            ->assertRedirect(route('ra.trial.sent'));
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $this->get(route('ra.trial.sent'))->getContent(), $m);
        $id = DB::table('ra_trial_signups')->where('email', $email)->value('public_id');
        $this->get('/start-trial/verify/'.$m[1])->assertRedirect(route('ra.trial.payment', ['signup' => $id]));
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertOk()->assertSee('id="trial-on-delivery"', false)
            ->assertSee('my 30-day free trial starts on the day Repair Access delivers my shop to me')->assertDontSee('Today until');
        $go = $this->post(route('ra.trial.payment.start', ['signup' => $id]), ['charge_terms' => '1', 'terms_start' => '2027-01-01']);
        $this->assertStringContainsString('/test-card', (string) $go->headers->get('Location'));
        $ref = DB::table('ra_trial_signups')->where('public_id', $id)->value('payment_ref');
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242 4242 4242 4242', 'expiry' => '12/30', 'cvc' => '123']);
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]))->assertRedirect(route('ra.trial.welcome'));
        $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('id="welcome-awaiting-delivery"', false);

        $signup = DB::table('ra_trial_signups')->where('public_id', $id)->first();
        $terms = RaSubscriptions::accepted($signup);
        $this->assertTrue($terms['starts_on_delivery']);
        $this->assertSame('2026-12-18', $terms['version']);
        $shop = (int) $signup->ra_shop_id;
        $this->assertTrue((bool) $this->plan($shop)->awaiting_delivery);
        $this->get(route('ra.subscriptions.index'))->assertOk()->assertSee('id="sub-awaiting-delivery"', false)->assertSee('Waiting for delivery')->assertDontSee('id="sub-next"', false);

        foreach ([7, 8, 13, 30, 31, 60, 90] as $n) $this->runDay($n);
        $this->assertSame([], $this->charges, 'nothing is collected before delivery');
        $this->assertSame(0, DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->count());
        $this->assertSame('trialing', $this->plan($shop)->status);
    }

    public function test_switch_off_keeps_todays_signup_dates(): void
    {
        config(['ra_trial.start_on_delivery' => false]);
        $d = RaSubscriptions::dates(CarbonImmutable::parse('2027-01-01', 'Europe/London'));
        $this->assertStringContainsString('free from 1 January 2027 to 30 January 2027', RaSubscriptions::termsText($d, 2000));
        $this->assertFalse(RaSubscriptions::snapshot(CarbonImmutable::parse('2027-01-01'), 2000)['starts_on_delivery']);
    }

    public function test_delivered_date_starts_the_trial_and_billing_from_that_day(): void
    {
        $shop = $this->shop('Delivered Shop');
        $this->day(20);
        $this->actingAs($this->admin)->get(route('ra.admin.billing.delivery'))->assertOk()->assertSee('Waiting for delivery')->assertSee('Delivered Shop');
        $this->actingAs($this->admin)->post(route('ra.admin.billing.delivery.delivered', $shop), ['delivered_on' => '2027-01-20'])
            ->assertRedirect(route('ra.admin.billing.delivery'))->assertSessionHas('message', 'Delivered on 20 January 2027. The free trial runs to 18 February 2027, and the first payment is due on 27 January 2027.');

        $p = $this->plan($shop);
        $this->assertFalse((bool) $p->awaiting_delivery);
        $this->assertSame('2027-01-20', $p->delivered_on);
        $this->assertSame('2027-01-20', $p->started_on);
        $this->assertSame('2027-02-18', $p->trial_ends_on);
        $this->assertSame('2027-01-27', $p->first_charge_on, 'day 8 of the trial, counted from delivery');
        $this->assertSame('2027-02-19', $p->next_period_start);
        $this->assertSame((int) $this->admin->id, (int) $p->delivered_by);
        $this->assertTrue(DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('action', 'plan.delivered')->exists());

        $this->runDay(26);
        $this->assertSame([], $this->charges);
        $this->runDay(27);
        $this->assertSame([[2000, 'ra-sub-'.$shop.'-20270219-a1']], $this->charges, 'one collection, for the first period after the delivered trial');
        $this->runDay(28);
        $this->assertCount(1, $this->charges);
        $this->assertSame('active', $this->plan($shop)->status);
    }

    public function test_cancelling_in_the_first_seven_days_after_delivery_still_charges_nothing(): void
    {
        $shop = $this->shop('Cancel After Delivery');
        $this->day(10);
        app(RaShopDelivery::class)->markDelivered($shop, CarbonImmutable::parse('2027-01-10', 'Europe/London'), (int) $this->admin->id);
        $this->day(15);
        $o = app(RaSubscriptions::class)->cancel($shop, (int) $this->owner($shop)->id);
        $this->assertSame('Nothing will be charged. Your POS stays available until the end of your free trial on 8 February 2027.', $o['text']);
        foreach ([16, 17, 30, 40] as $n) $this->runDay($n);
        $this->assertSame([], $this->charges);
    }

    public function test_failed_payment_after_delivery_uses_the_existing_retry_flow(): void
    {
        $this->results = ['failed', 'succeeded'];
        $shop = $this->shop('Retry Shop');
        $this->day(5);
        app(RaShopDelivery::class)->markDelivered($shop, CarbonImmutable::parse('2027-01-05', 'Europe/London'), (int) $this->admin->id);
        $this->runDay(12);   // day 8 of the trial
        $this->assertCount(1, $this->charges);
        $this->assertSame('past_due', $this->plan($shop)->status);
        $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->first();
        $this->assertSame('2027-01-17', $c->next_retry_on);
        $this->runDay(17);
        $this->assertCount(2, $this->charges);
        $this->assertSame('active', $this->plan($shop)->status);
    }

    public function test_paid_offline_shop_is_still_never_charged_after_delivery(): void
    {
        $shop = $this->shop('Offline Shop');
        DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update(['paid_offline' => true]);
        app(RaShopDelivery::class)->markDelivered($shop, CarbonImmutable::parse('2027-01-01', 'Europe/London'), (int) $this->admin->id);
        foreach ([8, 21, 60] as $n) $this->runDay($n);
        $this->assertSame([], $this->charges);
    }

    public function test_delivered_date_rules_and_super_admin_only(): void
    {
        $shop = $this->shop('Rules Shop');
        $svc = app(RaShopDelivery::class);
        try { $svc->markDelivered($shop, CarbonImmutable::parse('2027-01-02', 'Europe/London'), 1); $this->fail('future date accepted'); }
        catch (ValidationException $e) { $this->assertStringContainsString('cannot be in the future', $e->getMessage()); }
        try { $svc->markDelivered($shop, CarbonImmutable::parse('2026-12-01', 'Europe/London'), 1); $this->fail('date before the shop accepted'); }
        catch (ValidationException $e) { $this->assertStringContainsString('before the shop was created', $e->getMessage()); }

        $this->actingAs($this->owner($shop))->post(route('ra.admin.billing.delivery.delivered', $shop), ['delivered_on' => '2027-01-01'])->assertForbidden();
        $this->actingAs($this->owner($shop))->get(route('ra.admin.billing.delivery'))->assertForbidden();
        $this->assertTrue((bool) $this->plan($shop)->awaiting_delivery);

        $svc->markDelivered($shop, CarbonImmutable::parse('2027-01-01', 'Europe/London'), 1);
        try { $svc->markDelivered($shop, CarbonImmutable::parse('2027-01-01', 'Europe/London'), 1); $this->fail('set twice'); }
        catch (ValidationException $e) { $this->assertStringContainsString('not waiting for delivery', $e->getMessage()); }
    }

    public function test_super_admin_can_hold_an_existing_unpaid_shop_but_not_a_paid_one(): void
    {
        config(['ra_trial.start_on_delivery' => false]);
        $unpaid = $this->shop('Existing Unpaid', 'advance_v2', false);
        $paid = $this->shop('Existing Paid', 'advance_v2', false);
        $this->runDay(8);
        $this->assertCount(2, $this->charges, 'both collected on day 8 with nothing held');
        DB::table('ra_shop_plan_charges')->where('ra_shop_id', $unpaid)->update(['status' => 'failed', 'next_retry_on' => '2027-01-13']);
        DB::table('ra_shop_plans')->where('ra_shop_id', $unpaid)->update(['status' => 'past_due', 'past_due_since' => '2027-01-08']);

        $this->day(9);
        $svc = app(RaShopDelivery::class);
        $svc->hold($unpaid, (int) $this->admin->id);
        $p = $this->plan($unpaid);
        $this->assertTrue((bool) $p->awaiting_delivery);
        $this->assertSame('trialing', $p->status);
        $this->assertNull($p->past_due_since);
        $this->assertSame('abandoned', DB::table('ra_shop_plan_charges')->where('ra_shop_id', $unpaid)->value('status'), 'the old retry is stopped');
        try { $svc->hold($paid, (int) $this->admin->id); $this->fail('paid plan held'); }
        catch (ValidationException $e) { $this->assertStringContainsString('already paid', $e->getMessage()); }

        // The page stays reachable while a shop waits, even with the switch off.
        $this->actingAs($this->admin)->get(route('ra.admin.billing.delivery'))->assertOk()->assertSee('id="delivery-switch-off"', false);
        foreach ([13, 18, 40] as $n) $this->runDay($n);
        $this->assertCount(2, $this->charges, 'the held shop is not retried');

        $svc->markDelivered($unpaid, CarbonImmutable::parse('2027-02-09', 'Europe/London'), (int) $this->admin->id);
        $this->assertSame('2027-02-16', $this->plan($unpaid)->first_charge_on);
        $this->runDay(47);   // 16 February 2027
        $this->assertCount(3, $this->charges);
        $this->assertSame('ra-sub-'.$unpaid.'-20270311-a1', $this->charges[2][1], 'a new row for the delivered dates');
    }

    public function test_cancelling_before_delivery_charges_nothing(): void
    {
        $shop = $this->shop('Cancel Before Delivery');
        $this->day(3);
        $this->actingAs($this->owner($shop))->get(route('ra.subscriptions.index'))->assertOk()
            ->assertSee('Your shop has not been delivered yet, so your free trial has not started. Nothing will be charged.');
        $o = app(RaSubscriptions::class)->cancel($shop, (int) $this->owner($shop)->id);
        $this->assertSame(0, $o['refund_pence']);
        $this->assertNotNull($this->plan($shop)->cancelled_at);
        $this->runDay(8);
        $this->assertSame([], $this->charges);
    }

    public function test_monthly_plan_waits_too_and_counts_its_free_month_from_delivery(): void
    {
        $shop = $this->shop('Monthly Shop', 'monthly_v1');
        foreach ([32, 40] as $n) $this->runDay($n);
        $this->assertSame([], $this->charges);
        $this->actingAs($this->owner($shop))->get(route('ra.plan.index'))->assertOk()->assertSee('id="plan-awaiting-delivery"', false)->assertDontSee('Next payment');
        app(RaShopDelivery::class)->markDelivered($shop, CarbonImmutable::parse('2027-02-09', 'Europe/London'), (int) $this->admin->id);
        $p = $this->plan($shop);
        $this->assertSame('2027-03-09', $p->first_charge_on);
        $this->assertSame('2027-03-08', $p->trial_ends_on);
        $this->runDay(67);   // 8 March
        $this->assertSame([], $this->charges);
        $this->runDay(68);   // 9 March
        $this->assertCount(1, $this->charges);
    }

    public function test_website_is_never_taken_offline_before_delivery(): void
    {
        if (!RaWebsiteRenewal::installed()) $this->markTestSkipped('website renewal tables are not installed');
        config(['ra_website_renewal.enforce' => true]);
        $shop = $this->shop('Website Shop');
        $svc = app(RaWebsiteRenewal::class);
        $svc->paymentFailed($shop, 'super_admin', (int) $this->admin->id);
        Carbon::setTestNow(now()->addDays(RaWebsiteRenewal::graceDays() + 1));
        RaWebsiteRenewal::flush();
        $this->assertFalse(RaWebsiteRenewal::websiteOffline($shop), 'held for delivery');
        DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update(['awaiting_delivery' => false]);
        RaWebsiteRenewal::flush();
        $this->assertTrue(RaWebsiteRenewal::websiteOffline($shop), 'after delivery the existing grace and suspension apply');
    }
}
