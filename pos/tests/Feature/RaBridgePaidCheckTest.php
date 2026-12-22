<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Stripe website checkout follow-up: bridged shop sites forward shop-paid.php. Fake WHM only; no real server. */
class RaBridgePaidCheckTest extends TestCase
{
    use RefreshDatabase;

    public array $files = [];
    public array $writes = [];

    private const RULE = 'RewriteRule ^(shop-catalogue\.php|shop-postcode\.php|shop-request\.php|retail-account\.js|storefront/account(/.*)?)$ ra-bridge.php [L]';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_hosting_setup.whm' => ['host' => 'whm.example.test', 'port' => 2087, 'user' => 'resell', 'token' => 'synthetic-token', 'home_base' => '/home', 'timeout' => 5]]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample', 'slug' => 'sample-bridge', 'contact_email' => 's@example.test', 'status' => 'approved'] + $now);
        foreach (['bracket-shop.test', 'old-shop.test', 'done-shop.test', 'testweb.phonelabsburnley.co.uk'] as $h) {
            DB::table('ra_frontend_sites')->insert(['host' => $h, 'slug' => str_replace('.', '-', $h), 'ra_shop_id' => $shop, 'secret' => Crypt::encryptString('x'),
                'status' => 'active', 'storefront_enabled' => true] + $now);
        }
        $this->files = ['oldshop' => ['.htaccess' => "RewriteEngine On\n".self::RULE."\n"],
            'bracketshop' => ['.htaccess' => "RewriteRule ^(shop-catalogue[.]php|shop-request[.]php|retail-account[.]js)$ ra-bridge.php [L]\n"],
            'doneshop' => ['.htaccess' => "RewriteEngine On\n".str_replace('shop-request\.php|', 'shop-request\.php|shop-paid\.php|', self::RULE)."\n"]];
        Http::fake(function (Request $r) {
            $u = $r->url();
            if (str_contains($u, 'get_domain_info')) return Http::response(['metadata' => ['result' => 1], 'data' => ['domains' => [
                ['domain' => 'old-shop.test', 'user' => 'oldshop', 'domain_type' => 'main', 'docroot' => '/home/oldshop/public_html'],
                ['domain' => 'bracket-shop.test', 'user' => 'bracketshop', 'domain_type' => 'main', 'docroot' => '/home/bracketshop/public_html'],
                ['domain' => 'done-shop.test', 'user' => 'doneshop', 'domain_type' => 'main', 'docroot' => '/home/doneshop/public_html'],
                ['domain' => 'testweb.phonelabsburnley.co.uk', 'user' => 'phonelabs', 'domain_type' => 'sub', 'docroot' => '/home/phonelabs/testweb']]]]);
            if (str_contains($u, 'accountsummary')) return Http::response(['metadata' => ['result' => 1], 'data' => ['acct' => [['owner' => 'resell', 'suspended' => 0]]]]);
            $d = $r->data();
            $user = $d['cpanel_jsonapi_user'] ?? '';
            if (($d['cpanel_jsonapi_func'] ?? '') === 'get_file_content') {
                $c = $this->files[$user][$d['file']] ?? null;
                return $c === null ? Http::response(['result' => ['status' => 0, 'errors' => ['File does not exist']]]) : Http::response(['result' => ['status' => 1, 'data' => ['content' => $c]]]);
            }
            if (($d['cpanel_jsonapi_func'] ?? '') === 'save_file_content') {
                $this->writes[] = $user.'/'.$d['file'];
                $this->files[$user][$d['file']] = $d['content'];
                return Http::response(['result' => ['status' => 1, 'data' => null]]);
            }
            return Http::response([], 500);
        });
    }

    public function test_check_reports_without_writing_and_apply_only_touches_named_hosts_and_undo_restores(): void
    {
        $this->artisan('ra:bridge-paid')
            ->expectsOutputToContain('last seen never): MISSING shop-paid.php')
            ->expectsOutputToContain('already forwards shop-paid.php')->expectsOutputToContain('skipped (never touched)')
            ->assertSuccessful();
        $this->assertSame([], $this->writes);

        $this->artisan('ra:bridge-paid', ['--apply' => true])->expectsOutputToContain('need --hosts')->assertFailed();
        $this->assertSame([], $this->writes);

        $this->artisan('ra:bridge-paid', ['--apply' => true, '--hosts' => 'old-shop.test,testweb.phonelabsburnley.co.uk'])
            ->expectsOutputToContain('added shop-paid.php')->assertSuccessful();
        $this->assertSame(['oldshop/.htaccess.before-shop-paid', 'oldshop/.htaccess'], $this->writes);
        $this->assertStringContainsString('shop-postcode\.php|shop-paid\.php|shop-request\.php|retail-account', $this->files['oldshop']['.htaccess']);
        $this->assertStringStartsWith("RewriteEngine On\n", $this->files['oldshop']['.htaccess']);

        $this->artisan('ra:bridge-paid', ['--apply' => true, '--hosts' => 'bracket-shop.test'])->expectsOutputToContain('added shop-paid.php')->assertSuccessful();
        $this->assertStringContainsString('shop-catalogue[.]php|shop-paid[.]php|shop-request[.]php|retail', $this->files['bracketshop']['.htaccess']);

        $this->artisan('ra:bridge-paid', ['--undo' => true, '--hosts' => 'old-shop.test'])->expectsOutputToContain('put back')->assertSuccessful();
        $this->assertSame("RewriteEngine On\n".self::RULE."\n", $this->files['oldshop']['.htaccess']);
    }
}
