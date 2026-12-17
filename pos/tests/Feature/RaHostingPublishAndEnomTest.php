<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Domains\RaEnom;
use App\Services\Hosting\RaHostingDriver;
use App\Services\Hosting\RaNetProbe;
use App\Services\Hosting\WhmHostingDriver;
use App\Support\RaFrontendSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeCpanel;
use Tests\Support\FakeNetProbe;
use Tests\TestCase;

/** "Go live to main domain", eNom (off, then test mode) and the WHM connection's reading of WHM answers. All synthetic. */
class RaHostingPublishAndEnomTest extends TestCase
{
    use RefreshDatabase;

    private FakeCpanel $cp;
    private FakeNetProbe $net;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00', 'Europe/London'));
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array', 'ra_trial.gateway' => 'auto',
            'ra_trial.schedule' => 'monthly_v1', 'ra_hosting_setup.enabled' => true, 'ra_hosting_setup.own_domains' => ['platform.example.test']]);
        RaFrontendSites::forgetInstalled();
        $this->cp = new FakeCpanel();
        $this->cp->account('shopone', 'owner@example.test', ['shop-one.example' => 'main']);
        $this->cp->files['/home/shopone/public_html']['.htaccess'] = 'old rules';
        $this->net = new FakeNetProbe();
        $this->app->instance(RaHostingDriver::class, $this->cp);
        $this->app->instance(RaNetProbe::class, $this->net);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

    // ---------- Go live to main domain ----------

    public function test_going_live_is_off_by_default_and_owner_only(): void
    {
        $this->signUp(['domain' => 'shop-one.example']);
        $this->get('/pos/website/main-domain')->assertOk()->assertSee('testweb.shop-one.example')->assertDontSee('Go live to main domain');
        $this->post('/pos/website/main-domain', ['confirm' => '1'])->assertNotFound();
        $this->assertSame(0, DB::table('ra_hosting_publishes')->count());
        $this->actingAs($this->superAdmin())->get('/pos/website/main-domain')->assertForbidden();
    }

    public function test_going_live_backs_up_publishes_and_leaves_mail_alone(): void
    {
        config(['ra_hosting_setup.publish_enabled' => true]);
        $this->signUp(['domain' => 'shop-one.example']);
        $this->get('/pos/website/main-domain')->assertOk()->assertSee('Go live to main domain');
        $this->post('/pos/website/main-domain', [])->assertSessionHasErrors('confirm');
        $this->post('/pos/website/main-domain', ['confirm' => '1'])->assertRedirect();
        $p = DB::table('ra_hosting_publishes')->sole();
        $this->assertSame('published', $p->status);
        $this->assertSame('<h1>shop-one.example original</h1>', $this->cp->files['/home/shopone/'.$p->backup_path.'/public_html']['index.html']);
        $this->assertArrayHasKey('ra-config.php', $this->cp->files['/home/shopone/public_html']);
        $this->assertSame('active', DB::table(RaFrontendSites::TABLE)->where('host', 'shop-one.example')->value('status'));
        $this->post('/pos/website/main-domain', ['confirm' => '1'])->assertStatus(409);
    }

    public function test_a_failed_check_after_going_live_puts_the_old_site_back(): void
    {
        config(['ra_hosting_setup.publish_enabled' => true]);
        $this->signUp(['domain' => 'shop-one.example']);
        $this->net->https['https://shop-one.example/'] = ['ok' => true, 'status' => 500, 'error' => null, 'body' => 'error'];
        $this->post('/pos/website/main-domain', ['confirm' => '1'])->assertRedirect();
        $p = DB::table('ra_hosting_publishes')->sole();
        $this->assertSame('rolled_back', $p->status);
        $main = $this->cp->files['/home/shopone/public_html'];
        $this->assertSame('<h1>shop-one.example original</h1>', $main['index.html']);
        $this->assertSame('old rules', $main['.htaccess']);
        $this->assertArrayNotHasKey('ra-config.php', $main);
        $this->assertSame('disabled', DB::table(RaFrontendSites::TABLE)->where('host', 'shop-one.example')->value('status'));
    }

    // ---------- eNom ----------

    public function test_enom_off_offers_no_purchase_and_sends_nothing(): void
    {
        Http::fake();
        $this->get('/start-trial')->assertOk()->assertDontSee('I want a new domain');
        $this->post('/start-trial', ['shop_name' => 'New Domain Shop', 'slug' => 'new-domain-shop', 'business_mode' => 'retail', 'owner_name' => 'Sam Sample',
            'email' => 'new@example.test', 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password', 'terms' => '1',
            'domain' => 'brand-new.example', 'domain_choice' => 'new'])->assertSessionHasErrors('domain');
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/enom')->assertOk()->assertSee('switched off on the server');
        $this->actingAs($admin)->post('/admin/enom', ['environment' => 'test', 'reseller_uid' => 'synthetic-uid', 'api_token' => 'synthetic-token'])->assertRedirect();
        $this->actingAs($admin)->post('/admin/enom/verify')->assertStatus(409);
        $this->assertFalse(RaEnom::signupOpen());
        Http::assertNothingSent();
        $row = DB::table('ra_enom_settings')->sole();
        $this->assertNotSame('synthetic-token', $row->api_token_encrypted);
        $this->assertSame('synthetic-token', Crypt::decryptString($row->api_token_encrypted));
        $this->actingAs($admin)->get('/admin/enom')->assertDontSee('synthetic-token');
    }

    public function test_enom_test_mode_registers_without_charge_and_live_needs_separate_authorisation(): void
    {
        config(['ra_enom.enabled' => true]);
        Http::fake(function ($request) {
            $cmd = $request->data()['command'] ?? '';
            $this->assertStringStartsWith('https://resellertest.enom.com/', $request->url());
            return Http::response($cmd === 'Purchase' ? '<interface-response><ErrCount>0</ErrCount><OrderID>T-1</OrderID></interface-response>'
                : '<interface-response><ErrCount>0</ErrCount><AvailableBalance>0</AvailableBalance></interface-response>');
        });
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/enom', ['environment' => 'test', 'reseller_uid' => 'synthetic-uid', 'api_token' => 'synthetic-token']);
        $this->actingAs($admin)->post('/admin/enom/verify')->assertRedirect();
        $this->assertTrue(RaEnom::signupOpen());
        $this->actingAs($admin)->post('/admin/enom/authorise', ['action' => 'authorise', 'confirm' => '1'])->assertStatus(409);
        $this->post('/logout');

        $this->get('/start-trial')->assertOk()->assertSee('I want a new domain');
        $signup = $this->signUp(['domain' => 'brand-new.example', 'domain_choice' => 'new', 'email' => 'new@example.test', 'slug' => 'new-domain-shop']);
        $this->assertSame('new', $signup->domain_choice);
        $order = DB::table('ra_domain_orders')->sole();
        $this->assertSame(['brand-new.example', 'test', 'test_registered', 'T-1'], [$order->domain, $order->environment, $order->status, $order->provider_ref]);
        $this->assertSame(0, DB::table('ra_hosting_setups')->count(), 'a new domain is not looked up in WHM');
        $this->assertNotNull(DB::table('ra_enom_settings')->value('test_signup_ok_at'));
        $this->assertFalse(RaEnom::realRegistrationsAllowed());

        // Switching to live clears the check and the authorisation; live still needs the server switch and a Super Admin.
        $this->post('/logout');
        $this->actingAs($admin)->post('/admin/enom', ['environment' => 'live', 'reseller_uid' => 'synthetic-uid']);
        $this->assertNull(DB::table('ra_enom_settings')->value('last_verified_at'));
        $this->assertStringContainsString('RA_ENOM_REAL_REGISTRATIONS', (string) RaEnom::authoriseProblem());
    }

    // ---------- WHM connection ----------

    public function test_whm_connection_reads_addon_domains_and_account_details(): void
    {
        config(['ra_hosting_setup.whm' => ['host' => 'whm.example.test', 'port' => 2087, 'user' => 'synthetic', 'token' => 'synthetic-token', 'home_base' => '/home', 'timeout' => 5]]);
        Http::fake([
            'whm.example.test:2087/json-api/get_domain_info*' => Http::response(['metadata' => ['result' => 1], 'data' => ['domains' => [
                ['domain' => 'main-shop.example', 'domain_type' => 'main', 'user' => 'mainshop', 'docroot' => '/home/mainshop/public_html', 'parent_domain' => 'main-shop.example', 'ipv4' => '203.0.113.10'],
                ['domain' => 'addon-shop.example', 'domain_type' => 'addon', 'user' => 'mainshop', 'docroot' => '/home/mainshop/addon-shop.example', 'parent_domain' => 'addon-shop.example.main-shop.example', 'ipv4' => '203.0.113.10'],
                ['domain' => 'pos.addon-shop.example', 'domain_type' => 'sub', 'user' => 'mainshop', 'docroot' => '/home/mainshop/pos.addon-shop.example', 'parent_domain' => 'main-shop.example', 'ipv4' => '203.0.113.10'],
            ]]]),
            'whm.example.test:2087/json-api/accountsummary*' => Http::response(['metadata' => ['result' => 1], 'data' => ['acct' => [['owner' => 'synthetic', 'email' => 'Owner@Example.test', 'suspended' => 0, 'ip' => '203.0.113.10']]]]),
        ]);
        $whm = app(WhmHostingDriver::class);
        $this->assertSame(['main-shop.example', 'addon-shop.example'], $whm->domains());
        $rows = $whm->findDomain('addon-shop.example');
        $this->assertCount(1, $rows);
        $this->assertSame(['mainshop', 'addon', '/home/mainshop/addon-shop.example', 'owner@example.test', false],
            [$rows[0]['user'], $rows[0]['type'], $rows[0]['docroot'], $rows[0]['contact_email'], $rows[0]['suspended']]);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'whm synthetic:synthetic-token'));
    }
}
