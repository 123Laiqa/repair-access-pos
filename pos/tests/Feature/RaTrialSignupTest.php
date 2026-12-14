<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPlatformStore;
use App\Services\RaTrialSignup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Public site and free-trial signup. Synthetic data, simulated card or fake Stripe; nothing is charged. */
class RaTrialSignupTest extends TestCase
{
    use RefreshDatabase;

    public array $stripe = ['sessions' => [], 'complete' => false];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Europe/London'));
        // These tests cover the original monthly schedule (existing plans); RaSubscriptionsTest covers the advance schedule.
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array', 'ra_trial.gateway' => 'auto', 'ra_trial.schedule' => 'monthly_v1']);
    }

    protected function tearDown(): void
    {
        RaPlatformStore::$stripeFactory = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function details(array $over = []): array
    {
        return $over + ['shop_name' => 'Synthetic Phone Fix', 'slug' => 'synthetic-phone-fix', 'business_mode' => 'retail',
            'owner_name' => 'Sam Sample', 'email' => 'owner@example.test', 'phone' => '07000 000000',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password', 'terms' => '1'];
    }

    /** Runs steps 1-2 and returns [publicId, verifyUrl]. */
    private function signUpAndVerify(array $over = []): array
    {
        $this->post('/start-trial', $this->details($over))->assertRedirect(route('ra.trial.sent'));
        $page = $this->get(route('ra.trial.sent'))->assertOk()->assertSee('Check your email');
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $page->getContent(), $m);
        $this->assertNotEmpty($m, 'test link shown on the test site');
        $signup = DB::table('ra_trial_signups')->where('email', strtolower($this->details($over)['email']))->first();
        $this->get('/start-trial/verify/'.$m[1])->assertRedirect(route('ra.trial.payment', ['signup' => $signup->public_id]));
        return [$signup->public_id, '/start-trial/verify/'.$m[1]];
    }

    private function simulatedCard(string $id): string
    {
        $go = $this->post(route('ra.trial.payment.start', ['signup' => $id]), ['charge_terms' => '1']);
        $go->assertRedirect();
        $this->assertStringContainsString('/test-card?ref=sim_', $go->headers->get('Location'));
        return DB::table('ra_trial_signups')->where('public_id', $id)->value('payment_ref');
    }

    public function test_everything_is_off_by_default(): void
    {
        config(['ra_trial.enabled' => false]);
        $this->get('/')->assertRedirect(route('ra.login'));
        foreach (['/start-trial', '/pricing', '/features', '/demo'] as $url) $this->get($url)->assertNotFound();
        $this->post('/start-trial', $this->details())->assertNotFound();
        $this->assertSame(0, DB::table('ra_trial_signups')->count());
    }

    public function test_public_pages_show_the_plan_and_exact_first_charge_date(): void
    {
        $this->get('/')->assertOk()->assertSee('Start your free month')->assertSee('£20 a month');
        $this->get('/pricing')->assertOk()->assertSee('10 January 2027')->assertSee('£850');
        $this->get('/features')->assertOk()->assertSee('Repairs');
        $this->get('/demo')->assertOk()->assertSee('Sample data')->assertDontSee('<form', false);
    }

    public function test_full_journey_creates_exactly_one_shop_and_signs_the_owner_into_pos(): void
    {
        [$id] = $this->signUpAndVerify();
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertOk()
            ->assertSee('£20 on Sunday 10 January 2027')->assertSee('Today until Saturday 9 January 2027');
        $this->post(route('ra.trial.payment.start', ['signup' => $id]), [])->assertSessionHasErrors('charge_terms');
        $ref = $this->simulatedCard($id);
        $this->get(route('ra.trial.simulated', ['signup' => $id, 'ref' => $ref]))->assertOk()->assertSee('4242');
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4000 0000 0000 0002', 'expiry' => '12/30', 'cvc' => '123'])
            ->assertSessionHasErrors('card');
        $this->assertSame(0, DB::table('ra_shops')->count());
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242 4242 4242 4242', 'expiry' => '12/30', 'cvc' => '123'])
            ->assertRedirect(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]));
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]))->assertRedirect(route('ra.trial.welcome'));

        $shop = DB::table('ra_shops')->sole();
        $this->assertSame(['Synthetic Phone Fix', 'synthetic-phone-fix', 'approved', 'retail'], [$shop->name, $shop->slug, $shop->status, $shop->business_mode]);
        $owner = User::sole();
        $this->assertSame(['owner', (int) $shop->id, 'active'], [$owner->ra_role, (int) $owner->ra_shop_id, $owner->ra_status]);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('a-long-test-password', $owner->password));
        $this->assertAuthenticatedAs($owner);
        $branch = DB::table('ra_branches')->sole();
        $this->assertSame([(int) $shop->id, 'Main branch'], [(int) $branch->ra_shop_id, $branch->name]);
        $plan = DB::table('ra_shop_plans')->sole();
        $this->assertSame(['trialing', 2000, '2027-01-09', '2027-01-10', 'simulated', 'Test card ending 4242'],
            [$plan->status, (int) $plan->monthly_pence, $plan->trial_ends_on, $plan->first_charge_on, $plan->payment_mode, $plan->payment_method_label]);
        $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('Synthetic Phone Fix')->assertSee('Open my POS');
        if ($owner->mfaRequired()) $this->get(route('ra.trial.welcome'))->assertSee('two-step sign-in');
        $this->assertNotNull(DB::table('ra_trial_signups')->value('welcome_sent_at'));
        // Owner lands in POS on the platform address (after the usual two-step setup).
        $this->withSession(['ra_mfa_passed' => $owner->id])->get('/')->assertRedirect(route('ra.pos'));
        $this->withSession(['ra_mfa_passed' => $owner->id])->get('/pos')->assertOk();
        // The same owner can sign in again later with the chosen password.
        $this->post('/logout');
        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'a-long-test-password'])->assertRedirect(route('ra.home'));
    }

    public function test_repeated_returns_and_events_never_create_a_second_shop_or_welcome(): void
    {
        [$id] = $this->signUpAndVerify();
        $ref = $this->simulatedCard($id);
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242424242424242', 'expiry' => '12/30', 'cvc' => '123']);
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242424242424242', 'expiry' => '12/30', 'cvc' => '123']);
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]))->assertRedirect(route('ra.trial.welcome'));
        $sent = DB::table('ra_trial_signups')->value('welcome_sent_at');
        Carbon::setTestNow(now()->addMinutes(5));
        $svc = app(RaTrialSignup::class);
        $svc->confirmAndProvision($id, $ref);
        $svc->provision((int) DB::table('ra_trial_signups')->value('id'));
        $this->assertSame([1, 1, 1, 1], [DB::table('ra_shops')->count(), User::count(), DB::table('ra_branches')->count(), DB::table('ra_shop_plans')->count()]);
        $this->assertSame($sent, DB::table('ra_trial_signups')->value('welcome_sent_at'));
        $this->assertSame(1, DB::table('ra_trial_events')->where('type', 'payment_method_saved')->count());
    }

    public function test_an_interrupted_signup_resumes_from_the_email_link_in_a_new_browser(): void
    {
        $this->post('/start-trial', $this->details())->assertRedirect();
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $this->get(route('ra.trial.sent'))->getContent(), $m);
        $id = DB::table('ra_trial_signups')->value('public_id');
        $this->flushSession(); // browser closed
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertNotFound();
        $this->get('/start-trial/verify/'.$m[1])->assertRedirect(route('ra.trial.payment', ['signup' => $id]));
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertOk();
        // Interrupted again after starting the card step: the link still brings the owner back to the same step.
        $ref = $this->simulatedCard($id);
        $this->flushSession();
        $this->get('/start-trial/verify/'.$m[1])->assertRedirect(route('ra.trial.payment', ['signup' => $id]));
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242424242424242', 'expiry' => '12/30', 'cvc' => '1']);
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]))->assertRedirect(route('ra.trial.welcome'));
        $this->assertSame(1, DB::table('ra_shops')->count());
        // After the shop exists the old link only points to sign-in.
        $this->post('/logout');
        $this->get('/start-trial/verify/'.$m[1])->assertRedirect(route('ra.trial.form'));
    }

    public function test_starting_again_with_the_same_email_reuses_the_signup_and_replaces_the_link(): void
    {
        $this->post('/start-trial', $this->details());
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $this->get(route('ra.trial.sent'))->getContent(), $old);
        $this->post('/start-trial', $this->details(['shop_name' => 'Synthetic Phone Fix Ltd']));
        $this->assertSame(1, DB::table('ra_trial_signups')->count());
        $this->assertSame('Synthetic Phone Fix Ltd', DB::table('ra_trial_signups')->value('shop_name'));
        $this->get('/start-trial/verify/'.$old[1])->assertRedirect(route('ra.trial.form'));
    }

    public function test_expired_link_is_refused(): void
    {
        $this->post('/start-trial', $this->details());
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $this->get(route('ra.trial.sent'))->getContent(), $m);
        Carbon::setTestNow(now()->addHours(49));
        $this->get('/start-trial/verify/'.$m[1])->assertRedirect(route('ra.trial.form'));
        $this->assertSame('pending_verification', DB::table('ra_trial_signups')->value('status'));
    }

    public function test_invalid_or_taken_short_names_are_refused(): void
    {
        DB::table('ra_shops')->insert(['name' => 'Existing', 'slug' => 'existing-shop', 'contact_email' => 'x@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['ab', 'admin', 'bad--name', '-start', 'end-', 'Has Space', 'emoji-☺', str_repeat('a', 41), 'existing-shop', '../etc'] as $bad) {
            $this->post('/start-trial', $this->details(['slug' => $bad]))->assertSessionHasErrors('slug');
            $this->getJson('/start-trial/check-address?slug='.urlencode($bad))->assertOk()->assertJson(['ok' => false]);
        }
        $this->getJson('/start-trial/check-address?slug=Fresh-Name')->assertJson(['ok' => true, 'slug' => 'fresh-name']);
        $this->assertSame(0, DB::table('ra_trial_signups')->count());
    }

    public function test_existing_account_email_and_missing_terms_are_refused(): void
    {
        User::query()->forceCreate(['name' => 'X', 'email' => 'owner@example.test', 'password' => bcrypt('x-synthetic-1234'), 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->post('/start-trial', $this->details(['email' => 'OWNER@example.test']))->assertSessionHasErrors('email');
        $this->post('/start-trial', $this->details(['email' => 'new@example.test', 'terms' => null]))->assertSessionHasErrors('terms');
        $this->assertSame(0, DB::table('ra_trial_signups')->count());
    }

    public function test_a_signup_is_private_to_its_browser_and_the_new_shop_is_isolated(): void
    {
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other Shop', 'slug' => 'other-shop', 'contact_email' => 'o@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $otherBranch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $other, 'name' => 'Other branch', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_customers')->insert(['ra_shop_id' => $other, 'name' => 'Other Customer', 'created_at' => now(), 'updated_at' => now()]);

        [$id] = $this->signUpAndVerify();
        $ref = $this->simulatedCard($id);
        // A different browser cannot see or drive this signup.
        $this->flushSession();
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertNotFound();
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242424242424242', 'expiry' => '12/30', 'cvc' => '1'])->assertNotFound();
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]))->assertNotFound();
        $this->assertSame(1, DB::table('ra_shops')->count());

        [$id2] = $this->signUpAndVerify(['email' => 'owner@example.test']);
        $this->assertSame($id, $id2);
        $ref = $this->simulatedCard($id);
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242424242424242', 'expiry' => '12/30', 'cvc' => '1']);
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]));
        $owner = User::where('email', 'owner@example.test')->sole();
        $this->assertNotSame($other, (int) $owner->ra_shop_id);
        $s = ['ra_mfa_passed' => $owner->id];
        $this->withSession($s)->get('/pos/customers')->assertOk()->assertDontSee('Other Customer');
        $this->withSession($s)->get('/pos/branches')->assertOk()->assertDontSee('Other branch');
        $this->withSession($s)->patch('/pos/branches/'.$otherBranch, ['name' => 'Taken'])->assertNotFound();
        $this->assertSame('Other branch', DB::table('ra_branches')->where('id', $otherBranch)->value('name'));
    }

    public function test_marketing_site_never_replaces_a_signed_in_users_home_or_a_shop_storefront(): void
    {
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'S', 'slug' => 's-shop', 'contact_email' => 's@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $u = User::query()->forceCreate(['name' => 'C', 'email' => 'c@example.test', 'password' => bcrypt('x-synthetic-1234'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->actingAs($u)->get('/')->assertRedirect(route('ra.pos'));
        $this->actingAs($u)->get('/start-trial')->assertRedirect(route('ra.home'));
    }

    public function test_stripe_test_mode_saves_a_card_and_repeated_webhooks_give_one_shop(): void
    {
        DB::table('ra_platform_stripe_settings')->insert(['mode' => 'test', 'secret_key_encrypted' => Crypt::encryptString('sk_test_'.str_repeat('q', 20)),
            'webhook_secret_encrypted' => Crypt::encryptString('whsec_'.str_repeat('w', 20)), 'charging_enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $t = $this;
        RaPlatformStore::$stripeFactory = fn () => new class($t) {
            public $customers; public $checkout;
            public function __construct($t)
            {
                $this->customers = new class { public function create(array $p, array $o = []) { return (object) ['id' => 'cus_test_1']; } };
                $this->checkout = (object) ['sessions' => new class($t) {
                    public function __construct(private $t) {}
                    public function create(array $p, array $o = []) { $this->t->stripe['sessions'][] = $p; return (object) ['id' => 'cs_test_setup1', 'url' => 'https://checkout.stripe.test/setup1']; }
                    public function retrieve(string $id, array $p = []) {
                        $done = $this->t->stripe['complete'];
                        return (object) ['id' => $id, 'status' => $done ? 'complete' : 'open', 'metadata' => (object) ['ra_trial_signup' => $this->t->stripe['sessions'][0]['metadata']['ra_trial_signup']],
                            'setup_intent' => (object) ['status' => $done ? 'succeeded' : 'requires_payment_method', 'payment_method' => (object) ['id' => 'pm_test_1', 'card' => (object) ['brand' => 'visa', 'last4' => '4242']]]];
                    }
                }];
            }
        };
        [$id] = $this->signUpAndVerify();
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertSee('Stripe is in test mode');
        $this->post(route('ra.trial.payment.start', ['signup' => $id]), ['charge_terms' => '1'])->assertRedirect('https://checkout.stripe.test/setup1');
        $p = $this->stripe['sessions'][0];
        $this->assertSame(['setup', 'gbp', $id], [$p['mode'], $p['currency'], $p['metadata']['ra_trial_signup']]);
        $this->assertArrayNotHasKey('line_items', $p);
        // Not finished at Stripe yet: no shop.
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => 'cs_test_setup1']))->assertRedirect(route('ra.trial.payment', ['signup' => $id]));
        $this->assertSame(0, DB::table('ra_shops')->count());
        // Finished: the webhook arrives twice and the browser returns too.
        $this->stripe['complete'] = true;
        $event = ['id' => 'cs_test_setup1', 'mode' => 'setup', 'metadata' => ['ra_trial_signup' => $id]];
        app(RaPlatformStore::class)->handle('checkout.session.completed', $event);
        app(RaPlatformStore::class)->handle('checkout.session.completed', $event);
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => 'cs_test_setup1']))->assertRedirect(route('ra.trial.welcome'));
        $this->assertSame(1, DB::table('ra_shops')->count());
        $plan = DB::table('ra_shop_plans')->sole();
        $this->assertSame(['test', 'pm_test_1', 'Visa ending 4242'], [$plan->payment_mode, $plan->payment_method_ref, $plan->payment_method_label]);
        // A forged session id for another signup is ignored.
        $this->assertNull(app(RaTrialSignup::class)->confirmAndProvision('00000000-0000-0000-0000-000000000000', 'cs_test_setup1'));
    }

    public function test_live_stripe_keys_are_never_used_for_trials(): void
    {
        DB::table('ra_platform_stripe_settings')->insert(['mode' => 'live', 'secret_key_encrypted' => Crypt::encryptString('sk_live_'.str_repeat('q', 20)),
            'charging_enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        RaPlatformStore::$stripeFactory = fn () => throw new \RuntimeException('Stripe must not be called');
        $this->assertSame('simulated', app(RaTrialSignup::class)->gateway()->name());
        config(['ra_trial.gateway' => 'stripe_test']);
        [$id] = $this->signUpAndVerify();
        $this->post(route('ra.trial.payment.start', ['signup' => $id]), ['charge_terms' => '1'])->assertSessionHasErrors('payment');
        $this->assertSame(0, DB::table('ra_shops')->count());
    }
}
