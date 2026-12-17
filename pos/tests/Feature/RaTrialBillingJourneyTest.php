<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPlatformStore;
use App\Services\RaSubscriptions;
use App\Services\RaTrialBilling;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Public signup to trial billing, end to end (Dot's note 17 Dec 2026, terms approved by Abbas):
 * 30 days free; cancel in the first 7 days and pay nothing; £20 collected on day 8 in advance for days 31–60,
 * refunded if cancelled before the paid period; then £20 per 30 days, 10 days ahead, 30 days' notice.
 *
 * Synthetic shops only. Stripe is a fake TEST-mode client and the webhook is signed with a made-up test secret:
 * nothing real is charged, refunded or emailed.
 */
class RaTrialBillingJourneyTest extends TestCase
{
    use RefreshDatabase;

    private const WHSEC = 'whsec_journeytestjourneytest';
    public array $stripe = ['intents' => [], 'refunds' => [], 'script' => [], 'sessions' => []];
    private \Illuminate\Mail\MailManager $mail;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:00', 'Europe/London'));   // day 1
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array', 'ra_trial.gateway' => 'auto',
            'ra_trial.schedule' => 'advance_v2', 'ra_trial.billing_enabled' => true, 'mail.mailers.array' => ['transport' => 'array']]);
        $this->mail = new \Illuminate\Mail\MailManager(app());   // keeps raw messages so each email can be counted
        Mail::swap($this->mail);
    }

    protected function tearDown(): void
    {
        RaPlatformStore::$stripeFactory = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- helpers -------------------------------------------------------------------------------------------------

    private function day(int $n): CarbonImmutable
    {
        $d = CarbonImmutable::parse('2027-01-01', 'Europe/London')->addDays($n - 1);
        Carbon::setTestNow($d->setTime(9, 0));
        return $d;
    }

    private function details(string $email, string $slug): array
    {
        return ['shop_name' => 'Synthetic '.$slug, 'slug' => $slug, 'business_mode' => 'retail', 'owner_name' => 'Sam Sample', 'email' => $email,
            'phone' => '07000 000000', 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password', 'terms' => '1'];
    }

    /** The public journey: form, email link, payment step (terms shown and accepted), test card, shop, signed in. */
    private function signUp(string $email, string $slug): object
    {
        $this->get('/start-trial')->assertOk()->assertSee('Cancel by 7 January 2027 and pay nothing')
            ->assertSee('on 8 January 2027 we collect £20 in advance for 31 January 2027 to 1 March 2027', false);
        $this->post('/start-trial', $this->details($email, $slug))->assertRedirect(route('ra.trial.sent'));
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $this->get(route('ra.trial.sent'))->getContent(), $m);
        $this->assertNotEmpty($m, 'email confirmation link (shown on the test site in place of a real inbox)');
        $id = DB::table('ra_trial_signups')->where('email', $email)->value('public_id');
        $this->get('/start-trial/verify/'.$m[1])->assertRedirect(route('ra.trial.payment', ['signup' => $id]));

        $page = $this->get(route('ra.trial.payment', ['signup' => $id]))->assertOk()
            ->assertSee('Until Thursday 7 January 2027: nothing is charged')
            ->assertSee('£20 on Friday 8 January 2027, in advance for 31 January 2027 to 1 March 2027. Refunded if you cancel by 30 January 2027.')
            ->assertSee('name="terms_start" value="2027-01-01"', false);
        $expected = RaSubscriptions::termsText(RaSubscriptions::dates(CarbonImmutable::parse('2027-01-01', 'Europe/London')), 2000);
        $page->assertSee($expected);
        $go = $this->post(route('ra.trial.payment.start', ['signup' => $id]), ['charge_terms' => '1', 'terms_start' => '2027-01-01']);
        $location = (string) $go->headers->get('Location');
        if (str_contains($location, '/test-card')) {
            $ref = DB::table('ra_trial_signups')->where('public_id', $id)->value('payment_ref');
            $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242 4242 4242 4242', 'expiry' => '12/30', 'cvc' => '123']);
            $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]))->assertRedirect(route('ra.trial.welcome'));
        } else {
            $this->assertSame('https://checkout.stripe.test/setup', $location);
            $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => 'cs_test_'.$id]))->assertRedirect(route('ra.trial.welcome'));
        }
        $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('Synthetic '.$slug);
        $signup = DB::table('ra_trial_signups')->where('public_id', $id)->first();
        $this->assertSame($expected, RaSubscriptions::accepted($signup)['text'], 'the words the owner ticked are stored');
        $this->post('/logout');
        // The owner can sign in with the chosen password.
        $this->post('/login', ['email' => $email, 'password' => 'a-long-test-password'])->assertRedirect(route('ra.home'));
        $this->post('/logout');
        return DB::table('ra_shop_plans')->where('ra_shop_id', $signup->ra_shop_id)->first();
    }

    private function plan(int $shop): object { return DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first(); }

    private function runDay(int $n): array { return app(RaSubscriptions::class)->run($this->day($n)); }

    private function owner(int $shop): User { return User::where('ra_shop_id', $shop)->where('ra_role', 'owner')->sole(); }

    private function subjects(string $to): array
    {
        return collect($this->mail->mailer('array')->getSymfonyTransport()->messages())
            ->filter(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress() === $to)
            ->map(fn ($m) => $m->getOriginalMessage()->getSubject())->values()->all();
    }

    /** Platform Stripe in TEST mode, as Super Admin saves it, with a fake client that never reaches Stripe. */
    private function stripeTestMode(): void
    {
        DB::table('ra_platform_stripe_settings')->insert(['mode' => 'test', 'secret_key_encrypted' => Crypt::encryptString('sk_test_'.str_repeat('j', 24)),
            'webhook_secret_encrypted' => Crypt::encryptString(self::WHSEC), 'charging_enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $t = $this;
        RaPlatformStore::$stripeFactory = fn () => new class($t) {
            public $customers; public $checkout; public $paymentIntents; public $refunds;
            public function __construct($t)
            {
                $this->customers = new class { public function create(array $p, array $o = []) { return (object) ['id' => 'cus_test_'.$p['metadata']['ra_trial_signup']]; } };
                $this->checkout = (object) ['sessions' => new class($t) {
                    public function __construct(private $t) {}
                    public function create(array $p, array $o = []) {
                        $this->t->stripe['sessions'][] = $p;
                        return (object) ['id' => 'cs_test_'.$p['metadata']['ra_trial_signup'], 'url' => 'https://checkout.stripe.test/setup'];
                    }
                    public function retrieve(string $id, array $p = []) {
                        return (object) ['id' => $id, 'status' => 'complete', 'customer' => 'cus_test_x',
                            'metadata' => (object) ['ra_trial_signup' => substr($id, strlen('cs_test_'))],
                            'setup_intent' => (object) ['status' => 'succeeded', 'payment_method' => (object) ['id' => 'pm_test_visa', 'card' => (object) ['brand' => 'visa', 'last4' => '4242']]]];
                    }
                }];
                $this->paymentIntents = new class($t) {
                    public function __construct(private $t) {}
                    public function create(array $p, array $o = []) {
                        $this->t->stripe['intents'][] = [$p['amount'], $o['idempotency_key'], $p['customer'], $p['payment_method']];
                        $n = count($this->t->stripe['intents']);
                        if (array_shift($this->t->stripe['script']) === 'decline') {
                            throw \Stripe\Exception\CardException::factory('Your card was declined.', 402, null,
                                ['error' => ['code' => 'card_declined', 'payment_intent' => ['id' => 'pi_test_'.$n, 'object' => 'payment_intent']]], null, 'card_declined', 'generic_decline');
                        }
                        return (object) ['id' => 'pi_test_'.$n, 'status' => 'succeeded'];
                    }
                };
                $this->refunds = new class($t) {
                    public function __construct(private $t) {}
                    public function create(array $p, array $o = []) {
                        $this->t->stripe['refunds'][] = [$p['payment_intent'], $p['amount'], $o['idempotency_key']];
                        return (object) ['id' => 're_test_'.count($this->t->stripe['refunds']), 'status' => 'succeeded'];
                    }
                };
            }
        };
    }

    /** A real signed webhook delivery to the platform Stripe endpoint. */
    private function webhook(string $type, string $intent): void
    {
        $body = json_encode(['id' => 'evt_'.md5($type.$intent), 'object' => 'event', 'type' => $type,
            'data' => ['object' => ['id' => $intent, 'object' => 'payment_intent', 'metadata' => ['ra_plan_charge' => 'ra-sub-x']]]]);
        $ts = time();
        $sig = 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, self::WHSEC);
        $this->call('POST', '/payments/platform/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body)
            ->assertOk();
    }

    // ---- tests ---------------------------------------------------------------------------------------------------

    public function test_stripe_test_mode_journey_failed_payment_retry_duplicate_webhooks_and_refund(): void
    {
        $this->stripeTestMode();
        $plan = $this->signUp('journey@example.test', 'journey-shop');
        $shop = (int) $plan->ra_shop_id;
        $this->assertSame(['advance_v2', 'test', 'pm_test_visa', 'trialing', '2027-01-01', '2027-01-30', '2027-01-08', '2027-01-31'],
            [$plan->schedule, $plan->payment_mode, $plan->payment_method_ref, $plan->status, $plan->started_on, $plan->trial_ends_on, $plan->first_charge_on, $plan->next_period_start]);
        $this->assertSame(['setup', 'gbp'], [$this->stripe['sessions'][0]['mode'], $this->stripe['sessions'][0]['currency']], 'signup only saves the card');
        $this->assertSame([], $this->stripe['intents'], 'nothing is charged at signup');

        // Days 1–7: nothing is collected.
        $this->assertSame([], $this->runDay(7));
        // Day 8: the card is declined. The plan is past due and a retry is set five days later.
        $this->stripe['script'] = ['decline'];
        $r = $this->runDay(8);
        $this->assertSame('failed', $r[0]['status']);
        $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->sole();
        $this->assertSame([2000, '2027-01-31', '2027-03-01', 'failed', 'pi_test_1', '2027-01-13'], [(int) $c->amount_pence, $c->period_start, $c->period_end, $c->status, $c->provider_ref, $c->next_retry_on]);
        $this->assertSame('past_due', $this->plan($shop)->status);
        // Stripe also reports the failure by webhook, twice. Nothing changes and no second email goes out.
        $this->day(9);
        $this->webhook('payment_intent.payment_failed', 'pi_test_1');
        $this->webhook('payment_intent.payment_failed', 'pi_test_1');
        $this->assertSame('2027-01-13', DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->value('next_retry_on'), 'retry date unchanged');
        $this->assertSame(['Repair Access: Payment not collected'], array_values(array_filter($this->subjects('journey@example.test'), fn ($s) => str_contains($s, 'Payment'))));
        $this->assertSame([], $this->runDay(12), 'no retry before the retry date');
        // Day 13: the retry succeeds, once.
        $r = $this->runDay(13);
        $this->assertSame('succeeded', $r[0]['status']);
        $this->assertCount(2, $this->stripe['intents']);
        $this->assertSame('ra-sub-'.$shop.'-20270131-a2', $this->stripe['intents'][1][1], 'fixed idempotency key per attempt');
        $this->webhook('payment_intent.succeeded', 'pi_test_2');
        $this->webhook('payment_intent.succeeded', 'pi_test_2');
        $p = $this->plan($shop);
        $this->assertSame(['active', '2027-03-02'], [$p->status, $p->next_period_start], 'advanced once');
        $this->assertSame([], $this->runDay(14), 'nothing more until the next period');
        $this->assertSame(['Repair Access: Payment not collected', 'Repair Access: Payment received'],
            array_values(array_filter($this->subjects('journey@example.test'), fn ($s) => str_contains($s, 'Payment'))));

        // Day 20 (before the paid period starts): the owner sees the outcome, confirms, and the £20 is refunded once.
        $this->day(20);
        $owner = $this->owner($shop);
        $this->actingAs($owner)->withSession(['ra_mfa_passed' => $owner->id])->get('/pos/subscriptions')->assertOk()
            ->assertSee('Your £20.00 advance payment will be refunded.')->assertSee('Terms you accepted');
        $this->actingAs($owner)->withSession(['ra_mfa_passed' => $owner->id])->post('/pos/subscriptions/core/cancel', ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->withSession(['ra_mfa_passed' => $owner->id])->post('/pos/subscriptions/core/cancel', ['confirm' => '1']);
        $this->assertSame([['pi_test_2', 2000, 'ra-refund-'.DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->value('id')]], $this->stripe['refunds']);
        $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->sole();
        $this->assertSame(['succeeded', 2000], [$c->refund_status, (int) $c->refund_pence]);
        $p = $this->plan($shop);
        $this->assertSame(['cancelled', '2027-01-30'], [$p->status, $p->access_until], 'access lasts to the end of the trial');
        // A late duplicate success webhook after the refund changes nothing.
        $this->webhook('payment_intent.succeeded', 'pi_test_2');
        $this->assertCount(1, $this->stripe['refunds']);
        foreach ([31, 51, 61] as $d) $this->assertSame([], $this->runDay($d), 'a cancelled plan is never collected again');
        $this->assertCount(2, $this->stripe['intents']);
    }

    public function test_cancelling_in_the_first_seven_days_charges_nothing(): void
    {
        $this->stripeTestMode();
        $plan = $this->signUp('early@example.test', 'early-shop');
        $this->day(7);
        $owner = $this->owner((int) $plan->ra_shop_id);
        $this->actingAs($owner)->withSession(['ra_mfa_passed' => $owner->id])->get('/pos/subscriptions')->assertSee('Nothing will be charged.');
        $this->actingAs($owner)->withSession(['ra_mfa_passed' => $owner->id])->post('/pos/subscriptions/core/cancel', ['confirm' => '1'])->assertSessionHasNoErrors();
        foreach ([8, 13, 30, 31] as $d) $this->assertSame([], $this->runDay($d));
        $this->assertSame([[], []], [$this->stripe['intents'], $this->stripe['refunds']]);
        $this->assertSame(0, DB::table('ra_shop_plan_charges')->count());
    }

    public function test_simulated_payments_run_the_whole_schedule_without_stripe(): void
    {
        $plan = $this->signUp('sim@example.test', 'sim-shop');   // no Stripe keys: the built-in test card
        $shop = (int) $plan->ra_shop_id;
        $this->assertSame(['simulated', 'Test card ending 4242'], [$plan->payment_mode, $plan->payment_method_label]);
        $this->assertSame('succeeded', $this->runDay(8)[0]['status']);
        $this->assertSame('succeeded', $this->runDay(51)[0]['status'], 'renewal 10 days before 2 March');
        $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->orderBy('period_start')->get();
        $this->assertSame([['2027-01-31', '2027-01-08'], ['2027-03-02', '2027-02-20']], $c->map(fn ($r) => [$r->period_start, $r->collect_on])->all());
        $this->assertStringStartsWith('sim_pi_', $c[0]->provider_ref);
        // After the trial, cancelling needs 30 days' notice.
        $this->day(52);
        $o = RaSubscriptions::cancelOutcome($this->plan($shop));
        $this->assertSame(['notice', '2027-03-22'], [$o['kind'], $o['access_until']->toDateString()]);
    }

    public function test_accepted_dates_and_numbers_never_change_silently(): void
    {
        $plan = $this->signUp('fixed@example.test', 'fixed-shop');
        $shop = (int) $plan->ra_shop_id;
        $snap = RaSubscriptions::accepted($plan);
        $this->assertSame(['2026-12-14', 'advance_v2', 2000, 'GBP'], [$snap['version'], $snap['schedule_name'], $snap['amount_pence'], $snap['currency']]);
        $this->assertSame(['trial_days' => 30, 'no_charge_days' => 7, 'period_days' => 30, 'renewal_lead_days' => 10, 'retry_every_days' => 5, 'notice_days' => 30], $snap['schedule']);
        $this->assertSame('2026-12-14', DB::table('ra_trial_signups')->where('email', 'fixed@example.test')->value('terms_version'));

        // Someone later changes the configured schedule and price. This shop keeps what it accepted.
        config(['ra_trial.trial_days' => 14, 'ra_trial.no_charge_days' => 3, 'ra_trial.period_days' => 28, 'ra_trial.renewal_lead_days' => 3,
            'ra_trial.notice_days' => 60, 'ra_trial.monthly_pence' => 2500]);
        $this->assertSame([], $this->runDay(4));
        $this->assertSame([], $this->runDay(7));
        $this->assertSame('succeeded', $this->runDay(8)[0]['status']);
        $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->sole();
        $this->assertSame(['2027-01-31', '2027-03-01', 2000], [$c->period_start, $c->period_end, (int) $c->amount_pence]);
        $this->assertSame('2027-03-02', $this->plan($shop)->next_period_start);
        $this->assertSame([], $this->runDay(51 - 1), 'renewal still 10 days ahead, not 3');
        $this->assertSame('succeeded', $this->runDay(51)[0]['status']);
        $this->day(60);
        $this->assertSame('2027-03-30', RaSubscriptions::cancelOutcome($this->plan($shop))['access_until']->toDateString(), '30 days notice, as accepted');
    }

    public function test_dates_that_moved_on_overnight_are_shown_again_before_acceptance(): void
    {
        $this->post('/start-trial', $this->details('late@example.test', 'late-shop'));
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $this->get(route('ra.trial.sent'))->getContent(), $m);
        $id = DB::table('ra_trial_signups')->where('email', 'late@example.test')->value('public_id');
        $this->get('/start-trial/verify/'.$m[1]);
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertSee('name="terms_start" value="2027-01-01"', false);
        Carbon::setTestNow(Carbon::parse('2027-01-02 00:05', 'Europe/London'));   // the page was left open past midnight
        $this->post(route('ra.trial.payment.start', ['signup' => $id]), ['charge_terms' => '1', 'terms_start' => '2027-01-01'])
            ->assertSessionHasErrors('charge_terms');
        $s = DB::table('ra_trial_signups')->where('public_id', $id)->first();
        $this->assertNull($s->accepted_terms);
        $this->assertNull($s->payment_ref);
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertSee('£20 on Saturday 9 January 2027');
    }

    public function test_the_webhook_refuses_unsigned_or_wrongly_signed_events(): void
    {
        $this->stripeTestMode();
        $body = json_encode(['id' => 'evt_x', 'object' => 'event', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_x', 'metadata' => ['ra_plan_charge' => 'x']]]]);
        $this->call('POST', '/payments/platform/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);
        $ts = time();
        $this->call('POST', '/payments/platform/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, 'whsec_wrong'),
            'CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);
    }

    public function test_billing_switch_off_collects_nothing_and_live_keys_are_refused(): void
    {
        $this->stripeTestMode();
        $plan = $this->signUp('off@example.test', 'off-shop');
        config(['ra_trial.billing_enabled' => false]);
        $this->day(8);
        $this->artisan('ra:trial-billing')->expectsOutput('Trial billing is switched off. Nothing charged.')->assertExitCode(0);
        $this->assertSame([], $this->stripe['intents']);
        // Live keys in the platform settings are never used while live payments are off.
        DB::table('ra_platform_stripe_settings')->update(['mode' => 'live', 'secret_key_encrypted' => Crypt::encryptString('sk_live_'.str_repeat('z', 24))]);
        $this->assertNull(\App\Services\Trial\StripeTrialGateway::mode(app(\App\Services\RaPlatformBilling::class)));
        config(['ra_trial.billing_enabled' => true]);
        $r = $this->runDay(8);
        $this->assertSame('failed', $r[0]['status'], 'a test plan never reaches live Stripe');
        $this->assertSame([], $this->stripe['intents']);
    }
}
