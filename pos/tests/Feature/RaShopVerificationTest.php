<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaShopVerification;
use App\Services\RaSubscriptions;
use App\Services\RaTrialSignup;
use App\Services\Verification\SandboxBusinessVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Brief 14 Dec (03:39): verified retail shops are approved automatically; unverified shops and trade applicants wait
 * for Super Admin. Sandbox provider only, synthetic shops; nothing external is called.
 */
class RaShopVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['ra_verification.enabled' => true, 'ra_verification.provider' => 'sandbox']);
    }

    protected function tearDown(): void
    {
        RaShopVerification::$verifierFactory = null;
        RaSubscriptions::$gatewayFactory = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function register(array $over = []): \Illuminate\Testing\TestResponse
    {
        static $n = 0; $n++;
        return $this->post('/register', $over + ['shop_name' => 'Sample Verify Shop '.$n, 'name' => 'Sample Owner', 'email' => 'verify'.$n.'@example.test',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password', 'business_mode' => 'retail']);
    }

    private function lastShop(): object { return DB::table('ra_shops')->orderByDesc('id')->first(); }

    public function test_sandbox_rules(): void
    {
        $v = new SandboxBusinessVerifier();
        $s = fn ($n, $p) => $v->verify(['shop_name' => 'X', 'company_number' => $n, 'postcode' => $p])['status'];
        $this->assertSame(['verified', 'verified', 'failed', 'failed', 'needs_review', 'needs_review', 'needs_review'],
            [$s('12345678', 'BB11 1AA'), $s('SC123456', 'M1 1AE'), $s('00000000', 'BB11 1AA'), $s('99123456', 'BB11 1AA'), $s(null, 'BB11 1AA'), $s('12345678', ''), $s('ABC', 'BB11 1AA')]);
    }

    public function test_verified_retail_shop_is_approved_and_others_stay_pending(): void
    {
        $this->get('/register')->assertOk()->assertSee('id="verify-fields"', false);
        $this->register(['company_number' => '12345678', 'postcode' => 'BB11 1AA'])->assertSessionHas('message', 'Your business details were verified. Your shop is ready: please sign in.');
        $shop = $this->lastShop();
        $this->assertSame('approved', $shop->status);
        $this->assertStringContainsString('business verification passed', $shop->review_note);
        $this->assertSame(1, DB::table('ra_audit_logs')->where('ra_shop_id', $shop->id)->where('action', 'shop.auto_approved')->count());

        $this->register(['company_number' => '00000000', 'postcode' => 'BB11 1AA'])->assertSessionHas('message', 'Application submitted. Our team will review your shop.');
        $this->assertSame(['pending', 'Business verification did not pass. The Repair Access team will review your shop.'], [$this->lastShop()->status, $this->lastShop()->review_note]);
        $this->register();   // no evidence at all
        $this->assertSame('pending', $this->lastShop()->status);
        $this->assertSame('needs_review', RaShopVerification::latest($this->lastShop()->id)->status);
    }

    public function test_trade_applicants_always_wait_for_super_admin(): void
    {
        foreach (['trade', 'both'] as $mode) {
            $this->register(['business_mode' => $mode, 'company_number' => '12345678', 'postcode' => 'BB11 1AA']);
            $shop = $this->lastShop();
            $this->assertSame(['pending', 'Trade applicants are approved by the Repair Access team.'], [$shop->status, $shop->review_note]);
            $this->assertSame(['verified', 'left_pending'], [RaShopVerification::latest($shop->id)->status, RaShopVerification::latest($shop->id)->outcome]);
        }
    }

    public function test_switched_off_keeps_the_old_review_and_no_live_provider_is_used(): void
    {
        config(['ra_verification.enabled' => false]);
        $this->get('/register')->assertOk()->assertDontSee('id="verify-fields"', false);
        $this->register(['company_number' => '12345678', 'postcode' => 'BB11 1AA']);
        $this->assertSame('pending', $this->lastShop()->status);
        $this->assertSame(0, DB::table('ra_shop_verifications')->count());

        // Any provider other than the sandbox counts as unavailable: the shop waits for a person.
        config(['ra_verification.enabled' => true, 'ra_verification.provider' => 'google_places']);
        $this->register(['company_number' => '12345678', 'postcode' => 'BB11 1AA']);
        $v = RaShopVerification::latest($this->lastShop()->id);
        $this->assertSame(['pending', 'needs_review', 'none'], [$this->lastShop()->status, $v->status, $v->provider]);
    }

    public function test_super_admin_sees_checks_and_can_run_again_and_nobody_else_can(): void
    {
        RaShopVerification::$verifierFactory = fn () => new class implements \App\Services\Verification\BusinessVerifier {
            public static int $calls = 0;
            public function name(): string { return 'sandbox'; }
            public function verify(array $input): array { return ++self::$calls === 1 ? ['status' => 'needs_review', 'reference' => null, 'checks' => ['Sample service busy.']]
                : ['status' => 'verified', 'reference' => 'sandbox-1', 'checks' => ['Company register (sample): active company.']]; }
        };
        $this->register(['company_number' => '12345678', 'postcode' => 'BB11 1AA']);
        $shop = $this->lastShop();
        $this->assertSame('pending', $shop->status);
        $owner = User::where('ra_shop_id', $shop->id)->first();
        $this->actingAs($owner)->get('/admin/shop-verifications')->assertForbidden();
        $this->actingAs($owner)->post('/admin/shop-verifications/'.$shop->id.'/recheck')->assertForbidden();
        $admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'sa@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($admin)->get('/admin/shop-verifications')->assertOk()->assertSee('Sample service busy.')->assertSee('Run again');
        $this->actingAs($admin)->post('/admin/shop-verifications/'.$shop->id.'/recheck')->assertSessionHas('message', 'Check run again: verified.');
        $this->assertSame('approved', $this->lastShop()->status);
        // Once approved, another run changes nothing.
        app(RaShopVerification::class)->check($shop->id, '00000000', null, 'recheck', $admin->id);
        $this->assertSame(['approved', 'no_change'], [$this->lastShop()->status, RaShopVerification::latest($shop->id)->outcome]);
    }

    public function test_trial_shop_waits_unverified_and_is_never_charged_until_approved(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:00', 'Europe/London'));
        config(['ra_trial.enabled' => true, 'ra_trial.mailer' => 'array', 'ra_trial.schedule' => 'advance_v2', 'ra_trial.billing_enabled' => true]);
        $charges = new \ArrayObject();
        RaSubscriptions::$gatewayFactory = fn () => new class($charges) implements \App\Services\Trial\PlanChargeGateway, \App\Services\Trial\PlanRefundGateway {
            public function __construct(private \ArrayObject $n) {}
            public function refund(object $plan, string $ref, int $pence, string $key): array { return ['status' => 'failed', 'ref' => null, 'error' => 'not expected']; }
            public function charge(object $plan, int $pence, string $key): array { $this->n->append($key); return ['status' => 'succeeded', 'ref' => 'pi_'.$key, 'error' => null]; }
        };
        $trial = app(RaTrialSignup::class);
        $make = function (string $email, string $slug, ?string $number) use ($trial) {
            $out = $trial->start(['email' => $email, 'owner_name' => 'Sample Owner', 'shop_name' => 'Sample '.$slug, 'business_mode' => 'retail', 'slug' => $slug,
                'password' => 'a-long-test-password', 'company_number' => $number, 'postcode' => 'BB11 1AA']);
            DB::table('ra_trial_signups')->where('id', $out['signup']->id)->update(['status' => 'payment_ready', 'payment_gateway' => 'simulated',
                'payment_method_ref' => 'pm_sim_1', 'payment_method_label' => 'Test card ending 4242']);
            return $trial->provision($out['signup']->id);
        };
        $ok = $make('trial-ok@example.test', 'sample-ok', '12345678');
        $bad = $make('trial-bad@example.test', 'sample-bad', null);
        $this->assertSame('approved', DB::table('ra_shops')->find($ok->ra_shop_id)->status);
        $this->assertSame('pending', DB::table('ra_shops')->find($bad->ra_shop_id)->status);
        $this->assertSame('trial', RaShopVerification::latest($bad->ra_shop_id)->source);

        $run = app(RaSubscriptions::class)->run(CarbonImmutable::parse('2027-01-08', 'Europe/London'));
        $this->assertSame([(int) $ok->ra_shop_id], array_column($run, 'shop'), 'the pending shop is not collected from');
        $this->assertCount(1, $charges);
    }
}
