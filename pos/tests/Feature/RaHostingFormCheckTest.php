<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Owner, 21 Dec call: read-only lookup of where a website's forms send email. Fake WHM only; no real server. */
class RaHostingFormCheckTest extends TestCase
{
    public array $writes = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_hosting_setup.whm' => ['host' => 'whm.example.test', 'port' => 2087, 'user' => 'resell',
            'token' => 'synthetic-token', 'home_base' => '/home', 'timeout' => 5]]);
        Http::fake(function (Request $r) {
            $u = $r->url();
            if (str_contains($u, 'get_domain_info')) return Http::response(['metadata' => ['result' => 1], 'data' => ['domains' => [
                ['domain' => 'sample-shop.test', 'user' => 'samples', 'domain_type' => 'main', 'docroot' => '/home/samples/public_html']]]]);
            if (str_contains($u, 'accountsummary')) return Http::response(['metadata' => ['result' => 1], 'data' => ['acct' => [['owner' => 'resell', 'suspended' => 0, 'email' => 'owner@sample-shop.test']]]]);
            if (str_ends_with(parse_url($u, PHP_URL_PATH), '/cpanel')) {
                $d = $r->data();
                $fn = $d['cpanel_jsonapi_func'];
                if (!in_array($fn, ['list_files', 'get_file_content', 'list_forwarders', 'list_default_address'], true)) $this->writes[] = $fn;
                if ($fn === 'list_files') return Http::response(['result' => ['status' => 1, 'data' => str_ends_with($d['dir'], 'public_html')
                    ? [['file' => 'index.html'], ['file' => 'contact.php'], ['file' => 'config.php'], ['file' => 'logo.png']] : []]]);
                if ($fn === 'get_file_content') {
                    $this->assertNotSame('config.php', $d['file'], 'settings files must never be read');
                    return Http::response(['result' => ['status' => 1, 'data' => ['content' => $d['file'] === 'contact.php'
                        ? '<?php $to = "enquiries@sample-shop.test"; mail($to, "Form", $body);' : '<form action="contact.php" method="post"></form>']]]);
                }
                if ($fn === 'list_forwarders') return Http::response(['result' => ['status' => 1, 'data' => [['dest' => 'enquiries@sample-shop.test', 'forward' => 'owner@sample-mail.test']]]]);
                if ($fn === 'list_default_address') return Http::response(['result' => ['status' => 1, 'data' => [['domain' => 'sample-shop.test', 'defaultaddress' => ':fail: No such person at this address']]]]);
            }
            return Http::response([], 500);
        });
    }

    public function test_it_names_the_account_the_form_recipient_and_forwarders_and_changes_nothing(): void
    {
        $this->artisan('ra:hosting-form-check', ['domain' => 'sample-shop.test'])
            ->expectsOutputToContain('cPanel account=samples')
            ->expectsOutputToContain('file contact.php: sends mail; addresses enquiries@sample-shop.test')
            ->expectsOutputToContain('file index.html: has a form; form posts to contact.php')
            ->expectsOutputToContain('forwarder: enquiries@sample-shop.test -> owner@sample-mail.test')
            ->expectsOutputToContain('Nothing was changed.')
            ->assertSuccessful();
        $this->assertSame([], $this->writes);
    }

    public function test_an_unknown_domain_or_bad_input_checks_nothing_more(): void
    {
        $this->artisan('ra:hosting-form-check', ['domain' => 'not-ours.test'])->expectsOutputToContain('not on any cPanel account')->assertSuccessful();
        $this->artisan('ra:hosting-form-check', ['domain' => 'bad domain; rm'])->expectsOutputToContain('FAIL: not a domain name')->assertFailed();
    }
}
