<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPlatformStore;
use App\Services\RaTrialBilling;
use App\Services\RaTrialSignup;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Charging trial shops when the free month ends. Synthetic data; fake Stripe or simulated card only. */
class RaTrialBillingTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private User $owner;
    public array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-10 09:00', 'Europe/London'));
        config(['ra_trial.billing_enabled' => true, 'ra_trial.retry_days' => [3, 4]]);
        [$this->shop, $this->owner] = $this->shopWithPlan('Billing Phones', '2027-01-10');
    }

    protected function tearDown(): void
    {
        RaTrialBilling::$chargerFactory = null;
        RaPlatformStore::$stripeFactory = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function shopWithPlan(string $name, string $firstCharge, array $plan = []): array
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'Main branch', 'is_active' => 1] + $now);
        $owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner'.$shop.'@example.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        DB::table('ra_shop_plans')->insert($plan + ['ra_shop_id' => $shop, 'plan' => 'pos_monthly', 'status' => 'trialing', 'monthly_pence' => 2000,
            'trial_ends_on' => CarbonImmutable::parse($firstCharge)->subDay()->toDateString(), 'first_charge_on' => $firstCharge,
            'payment_gateway' => 'simulated', 'payment_mode' => 'simulated', 'payment_method_ref' => 'pm_sim_1', 'payment_method_label' => 'Test card ending 4242',
            'terms_version' => '2026-12-10'] + $now);
        return [$shop, $owner];
    }

    private function fakeCharger(array $results): void
    {
        $t = $this;
        RaTrialBilling::$chargerFactory = fn () => new class($t, $results) implements \App\Services\Trial\PlanChargeGateway {
            public function __construct(private $t, private array $results) {}
            public function charge(object $plan, int $pence, string $key): array
            {
                $this->t->calls[] = [$plan->ra_shop_id, $pence, $key];
                $r = $this->results[min(count($this->t->calls), count($this->results)) - 1];
                return ['status' => $r, 'ref' => 'pi_'.count($this->t->calls), 'error' => $r === 'succeeded' ? null : 'Card declined.'];
            }
        };
    }

    private function plan(): object { return DB::table('ra_shop_plans')->where('ra_shop_id', $this->shop)->first(); }

    public function test_switched_off_by_default_and_never_charges(): void
    {
        config(['ra_trial.billing_enabled' => false]);
        $this->fakeCharger(['succeeded']);
        $this->artisan('ra:trial-billing')->expectsOutputToContain('switched off')->assertExitCode(0);
        $this->assertSame([], $this->calls);
        $this->assertSame(0, DB::table('ra_shop_plan_charges')->count());
    }

    public function test_charges_once_when_the_free_month_ends_then_monthly_from_the_first_date(): void
    {
        $this->fakeCharger(['succeeded']);
        Carbon::setTestNow(Carbon::parse('2027-01-09 23:00', 'Europe/London'));
        $this->artisan('ra:trial-billing')->assertExitCode(0);
        $this->assertSame([], $this->calls, 'not before the first charge date');

        Carbon::setTestNow(Carbon::parse('2027-01-10 10:17', 'Europe/London'));
        $this->artisan('ra:trial-billing')->assertExitCode(0);
        $this->artisan('ra:trial-billing')->assertExitCode(0); // a repeated run the same day
        app(RaTrialBilling::class)->chargePlan($this->shop);     // and a direct call
        $this->assertCount(1, $this->calls);
        $this->assertSame([$this->shop, 2000, 'ra-plan-'.$this->shop.'-20270110-a1'], $this->calls[0]);
        $p = $this->plan();
        $this->assertSame(['active', '2027-02-10'], [$p->status, $p->next_charge_on]);
        $c = DB::table('ra_shop_plan_charges')->sole();
        $this->assertSame(['succeeded', 'pi_1', 1], [$c->status, $c->provider_ref, (int) $c->attempts]);
        $this->assertNotNull($c->paid_at);

        Carbon::setTestNow(Carbon::parse('2027-02-10 10:17', 'Europe/London'));
        $this->artisan('ra:trial-billing');
        $this->assertCount(2, $this->calls);
        $this->assertSame('2027-03-10', $this->plan()->next_charge_on);
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'plan.charge_succeeded')->count());
    }

    public function test_month_end_dates_do_not_drift(): void
    {
        [$shop] = $this->shopWithPlan('Month End Phones', '2027-01-31');
        DB::table('ra_shop_plans')->where('ra_shop_id', $this->shop)->delete();
        $this->fakeCharger(['succeeded']);
        $dates = [];
        foreach (['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'] as $day) {
            Carbon::setTestNow(Carbon::parse($day.' 10:17', 'Europe/London'));
            app(RaTrialBilling::class)->run();
            $dates[] = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->value('next_charge_on');
        }
        $this->assertSame(['2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'], $dates);
        $this->assertCount(4, $this->calls);
    }

    public function test_failed_payment_is_retried_then_marked_unpaid_without_locking_the_shop(): void
    {
        $this->fakeCharger(['failed', 'requires_action', 'failed']);
        app(RaTrialBilling::class)->run();
        $c = DB::table('ra_shop_plan_charges')->sole();
        $this->assertSame(['failed', '2027-01-13', 'past_due', '2027-01-10'], [$c->status, $c->next_retry_on, $this->plan()->status, $this->plan()->past_due_since]);

        Carbon::setTestNow(Carbon::parse('2027-01-12 10:17', 'Europe/London'));
        app(RaTrialBilling::class)->run();
        $this->assertCount(1, $this->calls, 'waits for the retry date');

        Carbon::setTestNow(Carbon::parse('2027-01-13 10:17', 'Europe/London'));
        app(RaTrialBilling::class)->run();
        $this->assertSame('ra-plan-'.$this->shop.'-20270110-a2', $this->calls[1][2], 'a new attempt uses a new key');
        $this->assertSame(['requires_action', '2027-01-17'], [DB::table('ra_shop_plan_charges')->value('status'), DB::table('ra_shop_plan_charges')->value('next_retry_on')]);

        Carbon::setTestNow(Carbon::parse('2027-01-17 10:17', 'Europe/London'));
        app(RaTrialBilling::class)->run();
        $this->assertSame('unpaid', $this->plan()->status);
        $this->assertNull(DB::table('ra_shop_plan_charges')->value('next_retry_on'));
        Carbon::setTestNow(Carbon::parse('2027-02-20 10:17', 'Europe/London'));
        app(RaTrialBilling::class)->run();
        $this->assertCount(3, $this->calls, 'an unpaid plan is not charged again automatically');
        $this->assertSame('approved', DB::table('ra_shops')->where('id', $this->shop)->value('status'), 'the shop is not suspended');
        $this->actingAs($this->owner)->get('/pos/settings/plan')->assertOk()->assertSee('Your last payment didn’t go through.')->assertSee('We have stopped trying.');
    }

    public function test_a_crash_mid_payment_is_retried_with_the_same_key(): void
    {
        DB::table('ra_shop_plan_charges')->insert(['ra_shop_id' => $this->shop, 'period_start' => '2027-01-10', 'amount_pence' => 2000, 'mode' => 'simulated',
            'status' => 'processing', 'attempts' => 1, 'processing_at' => now()->subMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
        $this->fakeCharger(['succeeded']);
        app(RaTrialBilling::class)->run();
        $this->assertSame([], $this->calls, 'a payment still being processed is left alone');
        Carbon::setTestNow(now()->addHours(2));
        app(RaTrialBilling::class)->run();
        $this->assertSame('ra-plan-'.$this->shop.'-20270110-a1', $this->calls[0][2]);
        $this->assertSame('succeeded', DB::table('ra_shop_plan_charges')->value('status'));
    }

    public function test_owner_can_cancel_and_is_never_charged_others_cannot(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-02 12:00', 'Europe/London'));
        $this->fakeCharger(['succeeded']);
        $manager = User::query()->forceCreate(['name' => 'M', 'email' => 'm@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($manager)->get('/pos/settings/plan')->assertForbidden();
        $this->actingAs($manager)->post('/pos/settings/plan/cancel', ['confirm' => '1'])->assertForbidden();
        [, $rival] = $this->shopWithPlan('Rival Phones', '2027-01-20');
        $this->actingAs($rival)->post('/pos/settings/plan/cancel', ['confirm' => '1'])->assertRedirect();
        $this->assertNull($this->plan()->cancelled_at, 'another shop’s owner only cancels their own plan');
        $noPlan = User::query()->forceCreate(['name' => 'N', 'email' => 'n@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active',
            'ra_shop_id' => DB::table('ra_shops')->insertGetId(['name' => 'Invited Shop', 'slug' => 'invited', 'contact_email' => 'i@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()])]);
        $this->actingAs($noPlan)->get('/pos/settings/plan')->assertNotFound();

        $page = $this->actingAs($this->owner)->get('/pos/settings/plan')->assertOk();
        $page->assertSee('Free month')->assertSee('£20.00 on 10 January 2027')->assertSee('Test card ending 4242')->assertSee('Cancel before 10 January 2027');
        $this->actingAs($this->owner)->get('/pos')->assertSee('Plan and billing');
        $this->actingAs($this->owner)->post('/pos/settings/plan/cancel', [])->assertSessionHasErrors('confirm');
        $this->actingAs($this->owner)->post('/pos/settings/plan/cancel', ['confirm' => '1'])->assertRedirect('/pos/settings/plan');
        $this->assertSame('cancelled', $this->plan()->status);
        Carbon::setTestNow(Carbon::parse('2027-01-10 10:17', 'Europe/London'));
        $this->artisan('ra:trial-billing');
        $this->assertSame([], $this->calls);
        $this->actingAs($this->owner)->get('/pos/settings/plan')->assertSee('No further payments will be taken')->assertDontSee('Cancel plan');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'plan.cancelled')->where('actor_id', $this->owner->id)->count());
    }

    private function stripeKeys(string $mode): void
    {
        DB::table('ra_platform_stripe_settings')->insert(['mode' => $mode, 'secret_key_encrypted' => Crypt::encryptString('sk_'.$mode.'_'.str_repeat('q', 20)),
            'charging_enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fakeStripe(string $status = 'succeeded'): void
    {
        $t = $this;
        RaPlatformStore::$stripeFactory = fn () => new class($t, $status) {
            public $paymentIntents; public $checkout;
            public function __construct($t, $status)
            {
                $this->paymentIntents = new class($t, $status) {
                    public function __construct(private $t, private $status) {}
                    public function create(array $p, array $o = []) { $this->t->calls[] = [$p, $o]; return (object) ['id' => 'pi_test_1', 'status' => $this->status]; }
                };
                $this->checkout = (object) ['sessions' => new class($t) {
                    public function __construct(private $t) {}
                    public function create(array $p, array $o = []) { $this->t->calls[] = ['checkout', $p]; return (object) ['id' => 'cs_test_card1', 'url' => 'https://checkout.stripe.test/card1']; }
                    public function retrieve(string $id, array $p = []) {
                        return (object) ['id' => $id, 'status' => 'complete', 'customer' => 'cus_test_1', 'metadata' => (object) ['ra_shop_plan' => (string) $this->t->calls[0][1]['metadata']['ra_shop_plan']],
                            'setup_intent' => (object) ['status' => 'succeeded', 'payment_method' => (object) ['id' => 'pm_test_new', 'card' => (object) ['brand' => 'mastercard', 'last4' => '4444']]]];
                    }
                }];
            }
        };
    }

    public function test_stripe_charge_is_off_session_with_the_saved_card_and_an_idempotency_key(): void
    {
        DB::table('ra_shop_plans')->where('ra_shop_id', $this->shop)->update(['payment_gateway' => 'stripe_test', 'payment_mode' => 'test',
            'payment_customer_ref' => 'cus_test_1', 'payment_method_ref' => 'pm_test_1']);
        $this->stripeKeys('test');
        $this->fakeStripe();
        app(RaTrialBilling::class)->run();
        [$p, $o] = $this->calls[0];
        $this->assertSame([2000, 'gbp', 'cus_test_1', 'pm_test_1', true, true], [$p['amount'], $p['currency'], $p['customer'], $p['payment_method'], $p['off_session'], $p['confirm']]);
        $this->assertSame(['idempotency_key' => 'ra-plan-'.$this->shop.'-20270110-a1'], $o);
        $this->assertSame('succeeded', DB::table('ra_shop_plan_charges')->value('status'));
    }

    public function test_a_test_plan_never_reaches_live_stripe(): void
    {
        DB::table('ra_shop_plans')->where('ra_shop_id', $this->shop)->update(['payment_gateway' => 'stripe_test', 'payment_mode' => 'test',
            'payment_customer_ref' => 'cus_test_1', 'payment_method_ref' => 'pm_test_1']);
        $this->stripeKeys('live');
        config(['ra_trial.live_payments' => true]);
        RaPlatformStore::$stripeFactory = fn () => throw new \RuntimeException('Stripe must not be called');
        app(RaTrialBilling::class)->run();
        $c = DB::table('ra_shop_plan_charges')->sole();
        $this->assertSame('failed', $c->status);
        $this->assertStringContainsString('not set up in test mode', $c->last_error);
    }

    public function test_live_keys_are_used_only_when_live_payments_are_switched_on(): void
    {
        $this->stripeKeys('live');
        RaPlatformStore::$stripeFactory = fn () => throw new \RuntimeException('Stripe must not be called');
        $this->assertSame('simulated', app(RaTrialSignup::class)->gateway()->name());
        config(['ra_trial.live_payments' => true]);
        $this->assertSame('stripe_live', app(RaTrialSignup::class)->gateway()->name());
        $this->assertSame('live', RaTrialSignup::modeOf('stripe_live'));
    }

    public function test_owner_updates_the_card_after_a_failed_payment_and_it_is_retried_at_once(): void
    {
        DB::table('ra_shop_plans')->where('ra_shop_id', $this->shop)->update(['payment_gateway' => 'stripe_test', 'payment_mode' => 'test',
            'payment_customer_ref' => 'cus_test_1', 'payment_method_ref' => 'pm_test_old', 'payment_method_label' => 'Visa ending 0002']);
        $this->fakeCharger(['failed', 'succeeded']);
        app(RaTrialBilling::class)->run();
        $this->assertSame('past_due', $this->plan()->status);

        $this->stripeKeys('test');
        $this->fakeStripe();
        $this->calls = [];
        $this->actingAs($this->owner)->post('/pos/settings/plan/card')->assertRedirect('https://checkout.stripe.test/card1');
        $this->assertSame(['setup', 'cus_test_1', (string) $this->shop], [$this->calls[0][1]['mode'], $this->calls[0][1]['customer'], $this->calls[0][1]['metadata']['ra_shop_plan']]);
        $this->actingAs($this->owner)->get('/pos/settings/plan/card/done?ref=cs_test_forged')->assertRedirect('/pos/settings/plan');
        $this->assertSame('pm_test_old', $this->plan()->payment_method_ref, 'a session that is not this plan’s is ignored');
        $this->actingAs($this->owner)->get('/pos/settings/plan/card/done?ref=cs_test_card1')->assertRedirect('/pos/settings/plan');
        $p = $this->plan();
        $this->assertSame(['pm_test_new', 'Mastercard ending 4444', 'active', '2027-02-10'], [$p->payment_method_ref, $p->payment_method_label, $p->status, $p->next_charge_on]);
        $this->assertSame('succeeded', DB::table('ra_shop_plan_charges')->value('status'));
    }

    public function test_dry_run_lists_due_plans_without_charging_and_refuses_real_runs_in_the_future(): void
    {
        $this->fakeCharger(['succeeded']);
        $this->artisan('ra:trial-billing', ['--dry-run' => true])->expectsOutputToContain('1 plan(s) due')->assertExitCode(0);
        $this->artisan('ra:trial-billing', ['--date' => '2027-03-01'])->assertExitCode(1);
        $this->assertSame([], $this->calls);
    }
}
