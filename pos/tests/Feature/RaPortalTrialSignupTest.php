<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Portal split (RA_PORTAL_SEPARATION) with the free-trial signup on the staff address (RA_TRIAL_ON_STAFF_HOST).
 * The static sales site sends "Start free trial" to https://<staff host>/start-trial. Synthetic data, simulated card.
 */
class RaPortalTrialSignupTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF = 'https://staff.example.test';
    private const OPERATOR = 'https://operator.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Europe/London'));
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array',
            'ra_trial.gateway' => 'auto', 'ra_trial.schedule' => 'monthly_v1',
            'ra_portals.enabled' => true, 'ra_portals.staff_host' => 'staff.example.test',
            'ra_portals.operator_host' => 'operator.example.test', 'ra_portals.service_hosts' => ['origin.example.test'],
            'ra_portals.trial_on_staff_host' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function details(): array
    {
        return ['shop_name' => 'Synthetic Phone Fix', 'slug' => 'synthetic-phone-fix', 'business_mode' => 'retail',
            'owner_name' => 'Sam Sample', 'email' => 'owner@example.test', 'phone' => '07000 000000',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password', 'terms' => '1'];
    }

    private function on(string $host, string $route, array $params = []): string
    {
        return $host.route($route, $params, false);
    }

    public function test_signup_runs_end_to_end_on_the_staff_address_and_the_owner_lands_in_pos(): void
    {
        $this->get(self::STAFF.'/start-trial')->assertOk()->assertSee('Start');
        $this->post(self::STAFF.'/start-trial', $this->details())->assertRedirect($this->on(self::STAFF, 'ra.trial.sent'));
        $page = $this->get($this->on(self::STAFF, 'ra.trial.sent'))->assertOk()->assertSee('Check your email');
        // The emailed link points at the address the person signed up on.
        $this->assertStringContainsString('https://staff.example.test/start-trial/verify/', $page->getContent());
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $page->getContent(), $m);
        $id = DB::table('ra_trial_signups')->value('public_id');
        $this->get(self::STAFF.'/start-trial/verify/'.$m[1])->assertRedirect($this->on(self::STAFF, 'ra.trial.payment', ['signup' => $id]));

        $go = $this->post($this->on(self::STAFF, 'ra.trial.payment.start', ['signup' => $id]), ['charge_terms' => '1']);
        $this->assertStringStartsWith('https://staff.example.test/start-trial/', $go->headers->get('Location'));
        $ref = DB::table('ra_trial_signups')->where('public_id', $id)->value('payment_ref');
        $this->post($this->on(self::STAFF, 'ra.trial.simulated.submit', ['signup' => $id]),
            ['ref' => $ref, 'card' => '4242 4242 4242 4242', 'expiry' => '12/30', 'cvc' => '123'])->assertRedirect();
        $this->get($this->on(self::STAFF, 'ra.trial.return', ['signup' => $id, 'ref' => $ref]))
            ->assertRedirect($this->on(self::STAFF, 'ra.trial.welcome'));

        $owner = User::sole();
        $this->assertAuthenticatedAs($owner);
        $this->assertSame(1, DB::table('ra_shops')->count());
        $this->get(self::STAFF.'/welcome')->assertOk()->assertSee('Synthetic Phone Fix');
        $this->withSession(['ra_mfa_passed' => $owner->id])->get(self::STAFF.'/pos')->assertOk();
    }

    public function test_only_the_signup_paths_open_and_only_on_the_staff_address(): void
    {
        // The marketing pages stay with the static sales site.
        foreach (['/pricing', '/features', '/demo'] as $path) $this->get(self::STAFF.$path)->assertNotFound();
        $this->get(self::STAFF.'/')->assertRedirect();
        $this->get(self::STAFF.'/')->assertDontSee('Start your free month');
        foreach ([self::OPERATOR, 'https://unknown.example.test', 'https://origin.example.test'] as $host) {
            $this->get($host.'/start-trial')->assertNotFound();
            $this->post($host.'/start-trial', $this->details())->assertNotFound();
        }
        $this->assertSame(0, DB::table('ra_trial_signups')->count());
    }

    public function test_switch_off_keeps_signup_closed_on_the_staff_address(): void
    {
        config(['ra_portals.trial_on_staff_host' => false]);
        $this->get(self::STAFF.'/start-trial')->assertNotFound();
        $this->post(self::STAFF.'/start-trial', $this->details())->assertNotFound();

        config(['ra_portals.trial_on_staff_host' => true, 'ra_trial.enabled' => false]);
        $this->get(self::STAFF.'/start-trial')->assertNotFound();
        $this->assertSame(0, DB::table('ra_trial_signups')->count());
    }

    public function test_the_switch_does_nothing_while_the_portal_split_is_off(): void
    {
        config(['ra_portals.enabled' => false]);
        // Unchanged single-address behaviour: the signup works on the platform address as before.
        $this->get('/start-trial')->assertOk();
        $this->get('/pricing')->assertOk();
    }

    public function test_trial_page_links_features_pricing_and_demo_to_the_sales_site_when_split(): void
    {
        $page = $this->get(self::STAFF.'/start-trial')->assertOk()->getContent();
        $this->assertStringContainsString('href="'.self::STAFF.'/features"', $page, 'no sales site set: the app page as before');

        config(['ra_portals.sales_site_url' => 'https://sales.example.test/']);
        $page = $this->get(self::STAFF.'/start-trial')->assertOk()->getContent();
        foreach (['features', 'pricing', 'demo'] as $p) {
            $this->assertStringContainsString('href="https://sales.example.test/'.$p.'.html"', $page);
            $this->assertStringNotContainsString('href="'.self::STAFF.'/'.$p.'"', $page);
        }
        $this->assertStringContainsString('class="brand" href="https://sales.example.test/"', $page);
        $this->get(self::STAFF.'/features')->assertNotFound();

        config(['ra_portals.sales_site_url' => 'javascript:alert(1)']);
        $this->assertStringNotContainsString('javascript:', $this->get(self::STAFF.'/start-trial')->getContent());

        config(['ra_portals.enabled' => false, 'ra_portals.sales_site_url' => 'https://sales.example.test']);
        $this->assertStringNotContainsString('sales.example.test', $this->get('/start-trial')->assertOk()->getContent(), 'split off: unchanged');
    }
}
