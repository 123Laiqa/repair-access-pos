<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Hosting\RaHostingDriver;
use App\Services\Hosting\RaNetProbe;
use App\Services\RaExistingDomainSetup;
use App\Services\RaThemeShop;
use App\Support\RaFrontendSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeCpanel;
use Tests\Support\FakeNetProbe;
use Tests\TestCase;

/**
 * Signup for shops whose domain is already in WHM (17 Dec 2026). Synthetic domains, an in-memory cPanel and fake DNS;
 * no hosting, DNS or domain API is called.
 */
class RaExistingDomainSetupTest extends TestCase
{
    use RefreshDatabase;

    private FakeCpanel $cp;
    private FakeNetProbe $net;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00', 'Europe/London'));
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array', 'ra_trial.gateway' => 'auto',
            'ra_trial.schedule' => 'monthly_v1', 'ra_hosting_setup.enabled' => true, 'ra_hosting_setup.own_domains' => ['platform.example.test'],
            'ra_hosting_setup.own_cpanel_users' => ['resellerown']]);
        RaFrontendSites::forgetInstalled();
        $this->cp = new FakeCpanel();
        // A shop account holding a main domain and an addon domain, like the kwikfixphones account.
        $this->cp->account('shopone', 'owner@example.test', ['shop-one.example' => 'main', 'addon-shop.example' => 'addon']);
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

    private function latest(): object
    {
        return DB::table('ra_hosting_setups')->orderByDesc('id')->first();
    }

    public function test_a_verified_addon_domain_gets_pos_and_testweb_in_its_own_cpanel_and_nothing_else_changes(): void
    {
        $before = $this->cp->files;
        $signup = $this->signUp(['domain' => 'www.Addon-Shop.example']);
        $s = $this->latest();
        $this->assertSame(['done', 'verified', 'contact_email', 'shopone'], [$s->status, $s->verification_status, $s->verification_method, $s->cpanel_user]);
        $this->assertSame(['pos.addon-shop.example', 'testweb.addon-shop.example'], [$s->pos_host, $s->testweb_host]);
        // Each address has its own folder in the account that holds the domain.
        $this->assertSame(['pos.addon-shop.example' => '/home/shopone/pos.addon-shop.example', 'testweb.addon-shop.example' => '/home/shopone/testweb.addon-shop.example'],
            $this->cp->subs['shopone']);
        $this->assertContains('ra-config.php', array_keys($this->cp->files['/home/shopone/pos.addon-shop.example']));
        $this->assertContains('ra-config.php', array_keys($this->cp->files['/home/shopone/testweb.addon-shop.example']));
        // The main site, the addon's own site and the other domain in the account were not touched.
        foreach ($this->cp->writes as $w) {
            $this->assertMatchesRegularExpression('~^/home/shopone/(pos|testweb)\.addon-shop\.example/~', $w);
        }
        $this->assertSame($before['/home/shopone/public_html'], $this->cp->files['/home/shopone/public_html']);
        $this->assertSame($before['/home/shopone/addon-shop.example'], $this->cp->files['/home/shopone/addon-shop.example']);
        // Both addresses are on; the test website is a storefront and only a preview.
        $sites = DB::table(RaFrontendSites::TABLE)->orderBy('id')->get()->keyBy('host');
        $this->assertSame('active', $sites['pos.addon-shop.example']->status);
        $this->assertSame('active', $sites['testweb.addon-shop.example']->status);
        $this->assertTrue((bool) $sites['testweb.addon-shop.example']->storefront_enabled);
        $steps = RaExistingDomainSetup::steps($s);
        foreach (RaExistingDomainSetup::STEPS as $k) $this->assertSame('ok', $steps[$k]['status'] ?? null, $k);
        // Theme Store previews go to the shop's own test website.
        $this->assertSame('testweb.addon-shop.example', RaThemeShop::siteHost((int) $signup->ra_shop_id));
        $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('testweb.addon-shop.example');
    }

    public function test_retrying_resumes_where_it_stopped_and_repeats_nothing(): void
    {
        $this->net->a['testweb.addon-shop.example'] = ['198.51.100.9'];
        $this->signUp(['domain' => 'addon-shop.example']);
        $s = $this->latest();
        $this->assertSame('waiting_for_operator', $s->status);
        $this->assertStringContainsString('does not point at the hosting server', $s->last_message);
        $this->assertSame('disabled', DB::table(RaFrontendSites::TABLE)->where('host', 'pos.addon-shop.example')->value('status'));
        $writes = count($this->cp->writes);

        // HTTPS not ready yet: certificates are requested once, not on every run.
        unset($this->net->a['testweb.addon-shop.example']);
        $this->net->https['https://pos.addon-shop.example/'] = ['ok' => false, 'status' => 0, 'error' => 'certificate', 'body' => ''];
        Artisan::call('ra:hosting-setup');
        Artisan::call('ra:hosting-setup');
        $this->assertSame(1, $this->cp->certRequests);
        $this->assertSame('waiting_for_operator', $this->latest()->status);

        unset($this->net->https['https://pos.addon-shop.example/']);
        Artisan::call('ra:hosting-setup');
        $this->assertSame('done', $this->latest()->status);
        $this->assertSame(['pos.addon-shop.example', 'testweb.addon-shop.example'], $this->cp->added, 'subdomains added once');
        $this->assertSame($writes, count($this->cp->writes), 'identical files are not written again');
        // A finished setup is never run again.
        app(RaExistingDomainSetup::class)->advance((int) $s->id);
        $this->assertSame(['pos.addon-shop.example', 'testweb.addon-shop.example'], $this->cp->added);
    }

    public function test_another_shop_cannot_take_a_domain_or_an_account_already_linked_to_a_shop(): void
    {
        $this->signUp(['domain' => 'addon-shop.example']);
        $this->assertSame('done', $this->latest()->status);
        $this->post('/logout');

        // Same domain, other shop: refused at signup (17 Dec release review), so no second shop and no setup.
        $shops = DB::table('ra_shops')->count();
        $this->post('/start-trial', ['domain' => 'addon-shop.example', 'slug' => 'second-shop', 'email' => 'second@example.test', 'shop_name' => 'Second Shop',
            'business_mode' => 'retail', 'owner_name' => 'Sam Sample', 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
            'terms' => '1'])->assertSessionHasErrors('domain');
        $this->assertSame(1, DB::table('ra_hosting_setups')->count());
        $this->assertSame($shops, DB::table('ra_shops')->count());

        // The other domain in the same cPanel account, other shop: held for review, nothing changed, and approval is refused.
        $this->cp->accounts['shopone']['email'] = 'third@example.test';
        $this->signUp(['domain' => 'shop-one.example', 'slug' => 'third-shop', 'email' => 'third@example.test', 'shop_name' => 'Third Shop']);
        $s = $this->latest();
        $this->assertSame(['needs_review', 'review'], [$s->status, $s->verification_status]);
        $this->assertStringContainsString('already linked to another shop', $s->verification_note);
        $this->assertArrayNotHasKey('pos.shop-one.example', $this->cp->subs['shopone']);
        $this->actingAs($this->superAdmin())->post('/admin/hosting-setup/'.$s->id, ['action' => 'approve'])->assertStatus(409);
        $this->assertSame('review', $this->latest()->verification_status);
    }

    public function test_missing_ambiguous_suspended_parked_and_own_accounts_are_held_for_review_with_no_hosting_change(): void
    {
        $this->cp->account('twouser', 'owner@example.test', ['two-accounts.example' => 'main']);
        $this->cp->account('twouserb', 'owner@example.test', ['two-accounts.example' => 'addon']);
        $this->cp->account('paused', 'owner@example.test', ['paused.example' => 'main'], true);
        $this->cp->account('parkuser', 'owner@example.test', ['park-main.example' => 'main', 'parked-alias.example' => 'parked']);
        $this->cp->account('resellerown', 'owner@example.test', ['our-own.example' => 'main']);
        $cases = ['missing.example' => 'not found', 'two-accounts.example' => 'more than one', 'paused.example' => 'suspended',
            'parked-alias.example' => 'parked domain', 'our-own.example' => 'our own hosting'];
        $i = 0;
        foreach ($cases as $domain => $why) {
            $i++;
            $this->signUp(['domain' => $domain, 'slug' => 'case-shop-'.$i, 'email' => "case$i@example.test", 'shop_name' => "Case $i"]);
            $s = $this->latest();
            $this->assertSame([$domain, 'needs_review'], [$s->domain, $s->status]);
            $this->assertStringContainsString($why, $s->verification_note);
            $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('We are checking that')->assertSee('belongs to your shop');
            $this->post('/logout');
        }
        $this->assertSame([], $this->cp->added);
        $this->assertSame([], $this->cp->writes);
        $this->assertSame(0, DB::table(RaFrontendSites::TABLE)->where('status', 'active')->count());
    }

    public function test_a_dns_record_proves_ownership_when_the_account_email_differs(): void
    {
        $this->cp->accounts['shopone']['email'] = '';
        $this->signUp(['domain' => 'addon-shop.example']);
        $s = $this->latest();
        $this->assertSame('needs_review', $s->status);
        $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('_repair-access.addon-shop.example')->assertSee(RaExistingDomainSetup::txtValue($s));
        $this->net->txt['_repair-access.addon-shop.example'] = ['"ra-verify=wrong"'];
        Artisan::call('ra:hosting-setup');
        $this->assertSame('needs_review', $this->latest()->status);
        $this->net->txt['_repair-access.addon-shop.example'] = ['"'.RaExistingDomainSetup::txtValue($s).'"'];
        Artisan::call('ra:hosting-setup');
        $this->assertSame(['done', 'dns_txt'], [$this->latest()->status, $this->latest()->verification_method]);
    }

    public function test_super_admin_approves_or_rejects_ownership_and_owners_cannot(): void
    {
        $this->cp->accounts['shopone']['email'] = 'someone-else@example.test';
        $this->signUp(['domain' => 'addon-shop.example']);
        $s = $this->latest();
        $owner = User::where('ra_role', 'owner')->sole();
        $this->actingAs($owner)->post('/admin/hosting-setup/'.$s->id, ['action' => 'approve'])->assertForbidden();
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/hosting-setup')->assertOk()->assertSee('Needs ownership decision')->assertSee('Approve ownership');
        $this->actingAs($admin)->post('/admin/hosting-setup/'.$s->id, ['action' => 'done'])->assertStatus(422);
        $this->actingAs($admin)->post('/admin/hosting-setup/'.$s->id, ['action' => 'approve'])->assertRedirect();
        $s = $this->latest();
        $this->assertSame(['done', 'operator', (int) $admin->id], [$s->status, $s->verification_method, (int) $s->verified_by]);
        $this->actingAs($admin)->get('/admin/hosting-setup')->assertOk()->assertSee('Main site and mail unchanged');
    }

    public function test_a_rejected_domain_is_cancelled_without_touching_the_hosting(): void
    {
        $this->cp->accounts['shopone']['email'] = 'someone-else@example.test';
        $this->signUp(['domain' => 'addon-shop.example']);
        $s = $this->latest();
        $this->actingAs($this->superAdmin())->post('/admin/hosting-setup/'.$s->id, ['action' => 'reject'])->assertRedirect();
        $this->assertSame(['cancelled', 'rejected'], [$this->latest()->status, $this->latest()->verification_status]);
        Artisan::call('ra:hosting-setup');
        $this->assertSame([], $this->cp->added);
        $this->assertSame(0, DB::table(RaFrontendSites::TABLE)->where('status', 'active')->count());
    }

    public function test_an_existing_empty_subdomain_is_reused_and_one_with_other_files_is_left_alone(): void
    {
        // Like pos.sptmanchester.co.uk: already there, folder holds only cPanel's placeholders and an empty .htaccess.
        $this->cp->subs['shopone']['pos.addon-shop.example'] = '/home/shopone/pos.addon-shop.example';
        $this->cp->files['/home/shopone/pos.addon-shop.example'] = ['.well-known' => null, 'cgi-bin' => null, '.htaccess' => ''];
        $this->cp->subs['shopone']['testweb.addon-shop.example'] = '/home/shopone/old-test';
        $this->cp->files['/home/shopone/old-test'] = ['index.php' => '<?php echo "someone else";'];
        $this->signUp(['domain' => 'addon-shop.example']);
        $s = $this->latest();
        $this->assertSame('waiting_for_operator', $s->status);
        $steps = RaExistingDomainSetup::steps($s);
        $this->assertSame('ok', $steps['pos_subdomain']['status']);
        $this->assertStringContainsString('empty folder', $steps['pos_subdomain']['message']);
        $this->assertSame('waiting', $steps['testweb_subdomain']['status']);
        $this->assertSame([], $this->cp->writes, 'nothing is written while any address needs a decision');
        $this->assertSame(['index.php' => '<?php echo "someone else";'], $this->cp->files['/home/shopone/old-test']);
    }

    public function test_a_change_to_the_main_site_or_mail_stops_the_setup(): void
    {
        $this->net->https['https://pos.addon-shop.example/login'] = ['ok' => false, 'status' => 0, 'error' => 'later', 'body' => ''];
        $this->signUp(['domain' => 'addon-shop.example']);
        $this->assertSame('waiting_for_operator', $this->latest()->status);
        $this->net->mx['addon-shop.example'] = ['10 other-mail.example'];
        unset($this->net->https['https://pos.addon-shop.example/login']);
        Artisan::call('ra:hosting-setup');
        $s = $this->latest();
        $this->assertSame('failed', $s->status);
        $this->assertStringContainsString('mail records', $s->last_message);
    }

    public function test_the_signup_form_and_super_admin_page_describe_the_new_flow(): void
    {
        $this->get('/start-trial')->assertOk()->assertSee('testweb.yourshop.co.uk')->assertDontSee('domain_choice');
        $this->signUp(['domain' => 'addon-shop.example']);
        $this->actingAs($this->superAdmin())->get('/admin/hosting-setup')->assertOk()
            ->assertSee('testweb.addon-shop.example')->assertSee('cPanel account shopone')->assertDontSee('Mark done');
    }

    public function test_only_root_domains_are_taken_at_signup_never_subdomains(): void
    {
        foreach (['sptmanchester.co.uk', 'shop.com', 'shop.org.uk', 'addon-shop.example'] as $d) $this->assertTrue(\App\Services\RaHostingAutoSetup::isRootDomain($d), $d);
        foreach (['demo.sptmanchester.co.uk', 'pos.shop.com', 'test.5gconnect.co.uk', 'testweb.addon-shop.example', 'co.uk', 'example'] as $d) {
            $this->assertFalse(\App\Services\RaHostingAutoSetup::isRootDomain($d), $d);
        }
        $this->cp->subs['shopone']['demo.addon-shop.example'] = '/home/shopone/demo.addon-shop.example';
        $this->post('/start-trial', ['shop_name' => 'Sub Shop', 'slug' => 'sub-shop', 'business_mode' => 'retail', 'owner_name' => 'Sam Sample',
            'email' => 'sub@example.test', 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password', 'terms' => '1',
            'domain' => 'https://demo.addon-shop.example/'])->assertSessionHasErrors('domain');
        $this->assertSame(0, DB::table('ra_trial_signups')->count());
        // The service refuses a subdomain too, so nothing is ever recorded for one.
        $this->assertNull(app(\App\Services\RaHostingAutoSetup::class)->queue(1, 'demo.addon-shop.example'));
        $this->assertSame(0, DB::table('ra_hosting_setups')->count());
        // Reading the domain list from WHM records root domains only.
        $this->cp->accounts['shopone']['domains']['blog.shop-one.example'] = ['sub', '/home/shopone/blog'];
        app(\App\Services\RaHostingAutoSetup::class)->syncDomains();
        $this->assertSame(['addon-shop.example', 'shop-one.example'], DB::table('ra_reseller_domains')->orderBy('domain')->pluck('domain')->all());
    }

    public function test_a_pilot_list_limits_automatic_setup_to_the_named_domains(): void
    {
        config(['ra_hosting_setup.pilot_domains' => ['addon-shop.example']]);
        $this->cp->account('shoptwo', 'two@example.test', ['other-shop.example' => 'main']);
        $this->signUp(['domain' => 'other-shop.example', 'email' => 'two@example.test', 'slug' => 'other-shop']);
        // Not on the pilot list: no setup, no hosting change, the shop keeps the central POS.
        $this->assertSame(0, DB::table('ra_hosting_setups')->count());
        $this->assertSame([], $this->cp->writes);
        $this->assertSame(1, DB::table('ra_shops')->count());
        $this->signUp(['domain' => 'addon-shop.example', 'slug' => 'pilot-shop']);
        $this->assertSame('done', $this->latest()->status);
    }
}
