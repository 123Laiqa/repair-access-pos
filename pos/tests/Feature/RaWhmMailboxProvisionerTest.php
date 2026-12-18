<?php

namespace Tests\Feature;

use App\Services\BusinessEmail\MailboxProvisioner;
use App\Services\BusinessEmail\ProvisioningException;
use App\Services\BusinessEmail\WhmMailboxProvisioner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Owner, 18 Dec 2026: shops create business email addresses on their own hosting. Fake WHM only; no real server. */
class RaWhmMailboxProvisionerTest extends TestCase
{
    private array $pops = [];
    private array $added = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_hosting_setup.driver' => 'whm', 'ra_hosting_setup.whm' => ['host' => 'whm.example.test', 'port' => 2087, 'user' => 'resell',
            'token' => 'synthetic-token', 'home_base' => '/home', 'timeout' => 5], 'ra_business_email.provision_mail_host' => null]);
        Http::fake(function (Request $r) {
            $u = $r->url();
            if (str_contains($u, 'get_domain_info')) return Http::response(['metadata' => ['result' => 1], 'data' => ['domains' => [
                ['domain' => 'sample-phones.test', 'user' => 'samplep', 'domain_type' => 'main'],
                ['domain' => 'other-reseller.test', 'user' => 'stranger', 'domain_type' => 'main']]]]);
            if (str_contains($u, 'accountsummary')) {
                $user = $r->data()['user'] ?? '';
                parse_str((string) parse_url($u, PHP_URL_QUERY), $q);
                $user = $q['user'] ?? $user;
                return Http::response(['metadata' => ['result' => 1], 'data' => ['acct' => [['owner' => $user === 'stranger' ? 'someone' : 'resell', 'suspended' => 0]]]]);
            }
            if (str_ends_with(parse_url($u, PHP_URL_PATH), '/cpanel')) {
                $d = $r->data();
                if ($d['cpanel_jsonapi_func'] === 'list_pops') return Http::response(['result' => ['status' => 1, 'data' => array_map(fn ($e) => ['email' => $e], $this->pops)]]);
                if ($d['cpanel_jsonapi_func'] === 'add_pop') {
                    $this->added[] = [$d['cpanel_jsonapi_user'], $d['email'].'@'.$d['domain'], (int) $d['quota']];
                    $this->pops[] = $d['email'].'@'.$d['domain'];
                    return Http::response(['result' => ['status' => 1, 'data' => null]]);
                }
            }
            return Http::response([], 500);
        });
    }

    public function test_the_whm_provisioner_is_used_only_with_the_whm_driver(): void
    {
        $this->assertInstanceOf(WhmMailboxProvisioner::class, app(MailboxProvisioner::class));
        $this->assertTrue(app(MailboxProvisioner::class)->configured());
        config(['ra_hosting_setup.whm.token' => '']);
        $this->assertFalse(app(WhmMailboxProvisioner::class)->configured());
    }

    public function test_creates_a_new_mailbox_in_the_account_that_hosts_the_domain_with_a_strong_password(): void
    {
        $out = app(WhmMailboxProvisioner::class)->create(1, 'pos@sample-phones.test', 2048);
        $this->assertSame([['samplep', 'pos@sample-phones.test', 2048]], $this->added);
        $this->assertSame(['mail.sample-phones.test', 993, 'ssl', 465], [$out['imap_host'], $out['imap_port'], $out['imap_encryption'], $out['smtp_port']]);
        $this->assertSame(20, strlen($out['password']));
        $this->assertMatchesRegularExpression('/[A-Z]/', $out['password']);
        $this->assertMatchesRegularExpression('/[0-9]/', $out['password']);
    }

    public function test_an_existing_address_is_reported_not_recreated_and_other_resellers_domains_are_refused(): void
    {
        $this->pops = ['pos@sample-phones.test'];
        try { app(WhmMailboxProvisioner::class)->create(1, 'pos@sample-phones.test', 2048); $this->fail('existing'); }
        catch (ProvisioningException $e) { $this->assertStringContainsString('already exists', $e->getMessage()); }
        try { app(WhmMailboxProvisioner::class)->create(1, 'pos@other-reseller.test', 2048); $this->fail('stranger'); }
        catch (ProvisioningException $e) { $this->assertStringContainsString('not set up on Repair Access hosting', $e->getMessage()); }
        $this->assertSame([], $this->added);
        Http::assertNotSent(fn (Request $r) => in_array($r->data()['cpanel_jsonapi_func'] ?? '', ['delete_pop', 'passwd_pop', 'edit_pop_quota'], true));
    }
}
