<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPlatformStore;
use App\Services\RaSubscriptions;
use App\Services\RaTrialBilling;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Brief 14 Dec (03:39): 30 free days, £20 on day 8 in advance for days 31–60, refunds, renewals, retries, notice.
 * Synthetic shops; a fake gateway counts every charge and refund. Nothing real is charged, refunded or emailed.
 */
class RaSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner;
    public array $charges = []; public array $refunds = []; public array $results = ['succeeded'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:00', 'Europe/London'));   // day 1
        config(['ra_trial.billing_enabled' => true, 'ra_trial.mailer' => 'array']);
        [$this->shop, $this->owner] = $this->shopWithPlan('Sample Advance Shop');
        $t = $this;
        RaSubscriptions::$gatewayFactory = fn () => new class($t) implements \App\Services\Trial\PlanChargeGateway, \App\Services\Trial\PlanRefundGateway {
            public function __construct(private $t) {}
            public function charge(object $plan, int $pence, string $key): array
            {
                $this->t->charges[] = [$pence, $key];
                $r = $this->t->results[min(count($this->t->charges), count($this->t->results)) - 1];
                return ['status' => $r, 'ref' => 'pi_'.$key, 'error' => $r === 'succeeded' ? null : 'Card declined.'];
            }
            public function refund(object $plan, string $ref, int $pence, string $key): array
            {
                $this->t->refunds[] = [$ref, $pence, $key];
                return ['status' => 'succeeded', 'ref' => 're_'.count($this->t->refunds), 'error' => null];
            }
        };
    }

    protected function tearDown(): void
    {
        RaSubscriptions::$gatewayFactory = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function shopWithPlan(string $name): array
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner'.$shop.'@example.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        DB::table('ra_shop_plans')->insert(RaSubscriptions::planColumns(CarbonImmutable::now('Europe/London')) + ['ra_shop_id' => $shop, 'plan' => 'pos_monthly',
            'status' => 'trialing', 'monthly_pence' => 2000, 'payment_gateway' => 'simulated', 'payment_mode' => 'simulated', 'payment_method_ref' => 'pm_sim_1',
            'payment_method_label' => 'Test card ending 4242', 'terms_version' => '2026-12-14'] + $now);
        return [$shop, $owner];
    }

    private function day(int $n): CarbonImmutable
    {
        $d = CarbonImmutable::parse('2027-01-01', 'Europe/London')->addDays($n - 1);
        Carbon::setTestNow($d->setTime(9, 0));
        return $d;
    }

    private function runDay(int $n): array { return app(RaSubscriptions::class)->run($this->day($n)); }
    private function plan(): object { return DB::table('ra_shop_plans')->where('ra_shop_id', $this->shop)->first(); }

    public function test_dates_shown_before_signup(): void
    {
        $d = RaSubscriptions::dates(CarbonImmutable::parse('2027-01-01'));
        $this->assertSame(['2027-01-07', '2027-01-08', '2027-01-30', '2027-01-31', '2027-03-01'],
            [$d['no_charge_until']->toDateString(), $d['first_collect']->toDateString(), $d['trial_end']->toDateString(), $d['first_period_start']->toDateString(), $d['first_period_end']->toDateString()]);
        config(['ra_trial.enabled' => true]);
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:00', 'Europe/London'));
        $this->get('/pricing')->assertOk()->assertSee('cancel by <b>7 January 2027</b> and pay nothing', false)
            ->assertSee('collected on <b>8 January 2027</b> in advance for 31 January 2027 to 1 March 2027', false);
        $this->get('/start-trial')->assertOk()->assertSee('Free until 30 January 2027')->assertSee("30 days' notice", false);
    }

    public function test_cancelling_in_the_first_seven_days_charges_nothing(): void
    {
        $this->assertSame([], $this->runDay(7), 'nothing is due before day 8');
        $this->actingAs($this->owner)->get('/pos/subscriptions')->assertOk()->assertSee('Nothing will be charged')->assertSee('£20.00 on 8 January 2027, for 31 January 2027 to 1 March 2027');
        $this->actingAs($this->owner)->post('/pos/subscriptions/core/cancel', ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->runDay(8));
        $this->assertSame([], $this->runDay(21));
        $this->assertSame([], $this->charges);
        $this->assertSame('2027-01-30', $this->plan()->access_until, 'access to day 30');
    }

    public function test_day_eight_collects_once_for_days_31_to_60_and_renewals_are_ten_days_early(): void
    {
        $this->runDay(8);
        $this->runDay(8);   // a repeated run in the same day
        $this->assertCount(1, $this->charges);
        $c = DB::table('ra_shop_plan_charges')->sole();
        $this->assertSame(['2027-01-31', '2027-03-01', '2027-01-08', 2000, 'succeeded'], [$c->period_start, $c->period_end, $c->collect_on, (int) $c->amount_pence, $c->status]);
        $this->assertSame('2027-03-02', $this->plan()->next_period_start);
        $this->assertSame([], $this->runDay(20), 'the next period (from day 61) is not due until 10 days before');
        $this->runDay(51);   // 2 March minus 10 days = 20 February = day 51
        $this->assertCount(2, $this->charges);
        $this->assertSame('2027-03-02', DB::table('ra_shop_plan_charges')->orderByDesc('id')->value('period_start'));
        Mail::assertSentCount(0);   // raw mail is counted below via the array mailer
    }

    public function test_cancelling_within_thirty_days_refunds_once_and_keeps_access_to_day_30(): void
    {
        $this->runDay(8);
        $this->day(15);
        $this->actingAs($this->owner)->get('/pos/subscriptions')->assertSee('Your £20.00 advance payment will be refunded.');
        $this->actingAs($this->owner)->post('/pos/subscriptions/core/cancel', ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/pos/subscriptions/core/cancel', ['confirm' => '1'])->assertSessionHasErrors('plan');
        app(RaSubscriptions::class)->refund((int) DB::table('ra_shop_plan_charges')->value('id'));   // a repeated refund call
        $this->assertCount(1, $this->refunds, 'refunded once');
        $c = DB::table('ra_shop_plan_charges')->sole();
        $this->assertSame(['succeeded', 2000], [$c->refund_status, (int) $c->refund_pence]);
        $this->assertSame(['cancelled', '2027-01-30'], [$this->plan()->status, $this->plan()->access_until]);
        $this->assertSame([], $this->runDay(51), 'no renewal after cancelling');
        $this->assertCount(1, $this->charges);
    }

    public function test_failed_collection_is_retried_every_five_days_while_due_with_no_invented_limit(): void
    {
        $this->results = ['failed', 'failed', 'failed', 'succeeded'];
        $this->runDay(8);
        $c = DB::table('ra_shop_plan_charges')->sole();
        $this->assertSame(['failed', '2027-01-13'], [$c->status, $c->next_retry_on]);
        $this->assertSame('past_due', $this->plan()->status);
        $this->assertSame([], $this->runDay(12), 'not before the retry date');
        $this->runDay(13); $this->runDay(18);
        $this->assertSame('failed', DB::table('ra_shop_plan_charges')->value('status'), 'still retrying, not locked or given up');
        $this->runDay(23);
        $this->assertSame('succeeded', DB::table('ra_shop_plan_charges')->value('status'));
        $this->assertSame('active', $this->plan()->status);
        $this->assertSame(['ra-sub-'.$this->shop.'-20270131-a1', 'ra-sub-'.$this->shop.'-20270131-a2', 'ra-sub-'.$this->shop.'-20270131-a3', 'ra-sub-'.$this->shop.'-20270131-a4'],
            array_column($this->charges, 1), 'one fixed key per attempt');
        $this->assertCount(4, DB::table('ra_audit_logs')->where('ra_shop_id', $this->shop)->whereIn('action', ['subscription.collected', 'subscription.collection_failed'])->get());
    }

    public function test_bank_callbacks_and_cancellation_cannot_double_charge_or_double_refund(): void
    {
        $this->results = ['requires_action'];
        $this->runDay(8);
        $ref = DB::table('ra_shop_plan_charges')->value('provider_ref');
        // The bank confirms; the confirmation arrives twice.
        $store = app(RaPlatformStore::class);
        foreach ([1, 2] as $_) $store->handle('payment_intent.succeeded', ['id' => $ref, 'metadata' => ['ra_plan_charge' => 'x']]);
        $this->assertSame('succeeded', DB::table('ra_shop_plan_charges')->value('status'));
        $this->assertSame('2027-03-02', $this->plan()->next_period_start, 'advanced once');
        $this->assertCount(1, $this->charges);

        // A second shop: owner cancels while the bank has not confirmed yet; the late confirmation is refunded once.
        $this->day(1);
        [$this->shop, $this->owner] = $this->shopWithPlan('Sample Late Bank Shop');
        $this->charges = []; $this->results = ['requires_action'];
        $this->runDay(8);
        $ref = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $this->shop)->value('provider_ref');
        $this->day(10);
        $this->actingAs($this->owner)->post('/pos/subscriptions/core/cancel', ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('abandoned', DB::table('ra_shop_plan_charges')->where('ra_shop_id', $this->shop)->value('status'));
        foreach ([1, 2, 3] as $_) $store->handle('payment_intent.succeeded', ['id' => $ref, 'metadata' => ['ra_plan_charge' => 'x']]);
        $this->assertCount(1, $this->refunds, 'the late payment is refunded exactly once');
        $this->assertSame('cancelled', $this->plan()->status);
        $this->assertSame([], array_values(array_filter($this->runDay(51), fn ($r) => $r['shop'] === $this->shop)), 'the cancelled shop is never collected again');
    }

    public function test_after_the_trial_cancellation_needs_thirty_days_notice(): void
    {
        $this->runDay(8);
        $this->day(40);   // 9 February
        $this->actingAs($this->owner)->get('/pos/subscriptions')->assertSee("30 days' notice applies: your service ends on 10 March 2027.")
            ->assertSee('A service period that starts before then is still collected.');
        $this->actingAs($this->owner)->post('/pos/subscriptions/core/cancel', ['confirm' => '1'])->assertSessionHasNoErrors();
        $p = $this->plan();
        $this->assertSame(['2027-03-11', '2027-03-10'], [$p->cancel_effective_on, $p->access_until]);
        $this->assertNull($p->cancelled_at, 'still active during notice');
        $this->runDay(51);   // the period from 2 March starts before the end of notice: collected (part-period amounts are an open decision)
        $this->assertCount(2, $this->charges);
        $this->assertSame([], $this->runDay(81), 'nothing after the notice ends');
    }

    public function test_plan_change_takes_effect_from_the_next_period(): void
    {
        config(['ra_trial.core_plans' => ['pos_monthly' => ['name' => 'Repair Access POS', 'monthly_pence' => 2000], 'pos_plus' => ['name' => 'POS Plus (sample)', 'monthly_pence' => 3000]]]);
        $this->runDay(8);
        $this->day(20);
        $this->actingAs($this->owner)->get('/pos/subscriptions')->assertSee('POS Plus (sample), £30.00 per 30 days (upgrade)');
        $this->actingAs($this->owner)->post('/pos/subscriptions/core/change', ['plan' => 'nope'])->assertSessionHasErrors('plan');
        $this->actingAs($this->owner)->post('/pos/subscriptions/core/change', ['plan' => 'pos_plus'])->assertSessionHas('message', 'Plan change saved. It starts on 2 March 2027.');
        $this->runDay(51);
        $this->assertSame([2000, 3000], array_column($this->charges, 0));
        $this->assertSame(['pos_plus', 3000], [$this->plan()->plan, (int) $this->plan()->monthly_pence]);
    }

    public function test_add_ons_cancel_with_notice_and_only_the_owner_manages(): void
    {
        $product = DB::table('ra_platform_products')->where('code', 'retail_website')->value('id');
        $sub = DB::table('ra_platform_subscriptions')->insertGetId(['ra_shop_id' => $this->shop, 'ra_platform_product_id' => $product, 'status' => 'active',
            'setup_fee_pence' => 0, 'annual_fee_pence' => 12000, 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $manager = User::query()->forceCreate(['name' => 'M', 'email' => 'm@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($manager)->get('/pos/subscriptions')->assertForbidden();
        [$other, $otherOwner] = $this->shopWithPlan('Sample Other Shop');
        $this->actingAs($otherOwner)->post('/pos/subscriptions/addons/'.$sub.'/cancel', ['confirm' => '1'])->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/subscriptions')->assertOk()->assertSee('Retail website')->assertSee('£120.00 a year');
        $this->actingAs($this->owner)->post('/pos/subscriptions/addons/'.$sub.'/cancel', ['confirm' => '1'])->assertSessionHasNoErrors();
        $row = DB::table('ra_platform_subscriptions')->find($sub);
        $this->assertSame(['active', '2027-01-31'], [$row->status, $row->cancel_effective_on], 'still available during notice; nothing sent to the provider');
    }

    public function test_results_are_emailed_to_the_shop_admin_once(): void
    {
        $manager = new \Illuminate\Mail\MailManager(app());   // a real manager with the array transport keeps raw messages
        config(['mail.mailers.array' => ['transport' => 'array']]);
        Mail::swap($manager);
        $this->results = ['failed', 'succeeded'];
        $this->runDay(8); $this->runDay(8); $this->runDay(13); $this->runDay(13);
        $sent = $manager->mailer('array')->getSymfonyTransport()->messages();
        $subjects = collect($sent)->map(fn ($m) => $m->getOriginalMessage()->getSubject())->all();
        $this->assertSame(['Repair Access: Payment not collected', 'Repair Access: Payment received'], $subjects);
        $this->assertSame('owner'.$this->shop.'@example.test', $sent[0]->getOriginalMessage()->getTo()[0]->getAddress());
    }

    public function test_existing_monthly_plans_are_not_touched(): void
    {
        DB::table('ra_shop_plans')->where('ra_shop_id', $this->shop)->update(['schedule' => 'monthly_v1']);
        $this->assertSame([], $this->runDay(8));
        $this->assertSame([], $this->charges);
    }
}
