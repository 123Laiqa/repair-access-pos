<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Hosting\RaHostingDriver;
use App\Services\RaHostingAutoSetup;
use App\Support\RaFrontendSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Signup auto-setup: synthetic domains, a fake hosting driver; no hosting, DNS or domain API is called. */
class RaHostingAutoSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Europe/London'));
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array', 'ra_trial.gateway' => 'auto',
            'ra_trial.schedule' => 'monthly_v1', 'ra_hosting_setup.enabled' => true, 'ra_hosting_setup.own_domains' => ['platform.example.test']]);
        RaFrontendSites::forgetInstalled();
        DB::table('ra_reseller_domains')->insert(['domain' => 'synthetic-shop.example', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fake(bool $done = true, ?array $domains = null): object
    {
        $fake = new class($done, $domains) implements RaHostingDriver {
            public array $calls = [];
            public function __construct(public bool $done, public ?array $list) {}
            public function name(): string { return 'fake'; }
            public function domains(): ?array { return $this->list; }
            public function setUpPos(object $setup, object $site): array
            {
                $this->calls[] = [$setup->pos_host, $site->host, $site->status];
                return ['done' => $this->done, 'message' => $this->done ? 'Created' : 'Waiting'];
            }
        };
        $this->app->instance(RaHostingDriver::class, $fake);
        return $fake;
    }

    private function signUp(array $over = []): object
    {
        $d = $over + ['shop_name' => 'Synthetic Shop', 'slug' => 'synthetic-shop', 'business_mode' => 'retail', 'owner_name' => 'Sam Sample',
            'email' => 'owner@example.test', 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password', 'terms' => '1'];
        $this->post('/start-trial', $d)->assertRedirect();
        $page = $this->get(route('ra.trial.sent'))->getContent();
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $page, $m);
        $id = DB::table('ra_trial_signups')->where('email', $d['email'])->value('public_id');
        $this->get('/start-trial/verify/'.$m[1]);
        $this->post(route('ra.trial.payment.start', ['signup' => $id]), ['charge_terms' => '1']);
        $ref = DB::table('ra_trial_signups')->where('public_id', $id)->value('payment_ref');
        $this->post(route('ra.trial.simulated.submit', ['signup' => $id]), ['ref' => $ref, 'card' => '4242 4242 4242 4242', 'expiry' => '12/30', 'cvc' => '123']);
        $this->get(route('ra.trial.return', ['signup' => $id, 'ref' => $ref]))->assertRedirect(route('ra.trial.welcome'));
        return DB::table('ra_trial_signups')->where('public_id', $id)->first();
    }

    private function superAdmin(): User
    {
        return User::create(['name' => 'Synthetic Admin', 'email' => 'admin@example.test', 'password' => 'a-long-test-password',
            'ra_role' => 'super_admin', 'ra_status' => 'active', 'ra_shop_id' => null]);
    }

    public function test_a_recognised_domain_queues_the_pos_and_the_driver_switches_it_on(): void
    {
        $fake = $this->fake(true);
        $signup = $this->signUp(['domain' => 'https://www.Synthetic-Shop.example/']);
        $this->assertSame('synthetic-shop.example', $signup->domain);
        $setup = DB::table('ra_hosting_setups')->sole();
        $this->assertSame(['pos.synthetic-shop.example', 'done', (int) $signup->ra_shop_id], [$setup->pos_host, $setup->status, (int) $setup->ra_shop_id]);
        // The driver saw the address while it was still switched off.
        $this->assertSame([['pos.synthetic-shop.example', 'pos.synthetic-shop.example', 'disabled']], $fake->calls);
        $site = DB::table(RaFrontendSites::TABLE)->sole();
        $this->assertSame(['active', (int) $signup->ra_shop_id], [$site->status, (int) $site->ra_shop_id]);
        $this->assertSame((int) DB::table('ra_branches')->where('ra_shop_id', $signup->ra_shop_id)->value('id'), (int) $site->default_branch_id);
        $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('Your POS is also ready at');
        // Retrying provisioning or the return page never makes a second setup.
        app(\App\Services\RaTrialSignup::class)->provision((int) $signup->id);
        $this->assertSame(1, DB::table('ra_hosting_setups')->count());
    }

    public function test_manual_driver_leaves_the_address_off_until_an_operator_marks_it_done(): void
    {
        $signup = $this->signUp(['domain' => 'synthetic-shop.example']);
        $setup = DB::table('ra_hosting_setups')->sole();
        $this->assertSame(['waiting_for_operator', 'manual'], [$setup->status, $setup->driver]);
        $this->assertSame('disabled', DB::table(RaFrontendSites::TABLE)->value('status'));
        $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('We are setting up your POS at');

        $owner = User::where('ra_role', 'owner')->sole();
        $this->actingAs($owner)->get('/admin/hosting-setup')->assertForbidden();
        $this->actingAs($owner)->post('/admin/hosting-setup/'.$setup->id, ['action' => 'done'])->assertForbidden();

        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/hosting-setup')->assertOk()->assertSee('pos.synthetic-shop.example')
            ->assertSee('Download the install package')->assertSee('Waiting for hosting steps');
        $this->actingAs($admin)->post('/admin/hosting-setup/'.$setup->id, ['action' => 'done'])->assertRedirect();
        $this->assertSame('done', DB::table('ra_hosting_setups')->value('status'));
        $this->assertSame('active', DB::table(RaFrontendSites::TABLE)->value('status'));
        $this->actingAs($admin)->post('/admin/hosting-setup/'.$setup->id, ['action' => 'cancel'])->assertStatus(409);
        $this->assertSame((int) $signup->ra_shop_id, (int) DB::table(RaFrontendSites::TABLE)->value('ra_shop_id'));
    }

    public function test_unknown_own_or_taken_domains_get_no_setup_and_the_signup_still_works(): void
    {
        $this->fake(true);
        $this->signUp(['domain' => 'not-ours.example']);
        $this->assertSame(0, DB::table('ra_hosting_setups')->count());
        $this->assertSame(1, DB::table('ra_shops')->count());
        $this->post('/logout');

        DB::table('ra_reseller_domains')->insert(['domain' => 'platform.example.test', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('That domain belongs to our own hosting.', RaHostingAutoSetup::problem('platform.example.test', 1));

        // Another shop already holds pos.synthetic-shop.example.
        $other = DB::table('ra_shops')->value('id');
        DB::table(RaFrontendSites::TABLE)->insert(['host' => 'pos.synthetic-shop.example', 'slug' => 'pos-synthetic-shop-example', 'ra_shop_id' => $other,
            'secret' => 'x', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        // 17 Dec release review: a domain another shop already uses is refused at signup, so no second shop is created.
        $shops = DB::table('ra_shops')->count();
        $this->post('/start-trial', ['domain' => 'synthetic-shop.example', 'email' => 'second@example.test', 'slug' => 'second-shop', 'shop_name' => 'Second Shop',
            'business_mode' => 'retail', 'owner_name' => 'Sam Sample', 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
            'terms' => '1'])->assertSessionHasErrors('domain');
        $this->assertSame(0, DB::table('ra_hosting_setups')->count());
        $this->assertSame($shops, DB::table('ra_shops')->count());
    }

    public function test_off_by_default_nothing_is_recorded_and_the_field_is_hidden(): void
    {
        config(['ra_hosting_setup.enabled' => false]);
        $fake = $this->fake(true);
        $this->get('/start-trial')->assertOk()->assertDontSee('id="domain-field"', false);
        $this->signUp(['domain' => 'synthetic-shop.example']);
        $this->assertSame(0, DB::table('ra_hosting_setups')->count());
        $this->assertSame([], $fake->calls);
        $this->artisan('ra:hosting-setup')->expectsOutput('Signup auto-setup is off.')->assertSuccessful();
        config(['ra_hosting_setup.enabled' => true]);
        $this->post('/logout');
        $this->get('/start-trial')->assertOk()->assertSee('id="domain-field"', false);
    }

    public function test_driver_failure_is_recorded_and_never_breaks_the_signup(): void
    {
        $this->app->instance(RaHostingDriver::class, new class implements RaHostingDriver {
            public function name(): string { return 'fake'; }
            public function domains(): ?array { return null; }
            public function setUpPos(object $setup, object $site): array { throw new \RuntimeException('Synthetic hosting error'); }
        });
        $this->signUp(['domain' => 'synthetic-shop.example']);
        $setup = DB::table('ra_hosting_setups')->sole();
        $this->assertSame('failed', $setup->status);
        $this->assertStringContainsString('Synthetic hosting error', $setup->last_message);
        $this->assertSame('disabled', DB::table(RaFrontendSites::TABLE)->value('status'));
        $this->assertSame('provisioned', DB::table('ra_trial_signups')->value('status'));
    }

    public function test_domain_list_sync_and_operator_list(): void
    {
        $this->fake(false, ['Second-Shop.example', 'shop.platform.example.test', 'bad domain']);
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/hosting-setup/sync')->assertRedirect();
        $this->assertEqualsCanonicalizing(['synthetic-shop.example', 'second-shop.example'], DB::table('ra_reseller_domains')->pluck('domain')->all());
        $this->actingAs($admin)->post('/admin/hosting-setup/domains', ['domain' => 'www.Third.example'])->assertRedirect();
        $this->assertTrue(RaHostingAutoSetup::recognised('third.example'));
        $this->actingAs($admin)->post('/admin/hosting-setup/domains', ['domain' => 'platform.example.test'])->assertSessionHasErrors('domain');
        $id = DB::table('ra_reseller_domains')->where('domain', 'third.example')->value('id');
        $this->actingAs($admin)->post('/admin/hosting-setup/domains/'.$id.'/remove')->assertRedirect();
        $this->assertFalse(RaHostingAutoSetup::recognised('third.example'));
    }
}
