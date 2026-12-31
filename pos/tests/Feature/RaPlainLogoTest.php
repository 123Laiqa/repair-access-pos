<?php

namespace Tests\Feature;

use App\Support\{RaFrontendSites, StorefrontTenant};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Storage};
use Tests\TestCase;

// A shop's own logo on a test website with the standard design (owner, 31 Dec 2026). Synthetic shops only.
final class RaPlainLogoTest extends TestCase
{
    use RefreshDatabase;

    private const MARK = 'id="ra-plain-logo"', FILE = '190/logo-abcdefgh12345678.png';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Mail::fake();
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach ([[190, 290], [191, 291]] as [$shop, $branch]) {
            DB::table('ra_shops')->insert(['id' => $shop, 'name' => 'Fixture '.$shop, 'slug' => 'fixture-'.$shop, 'contact_email' => 's'.$shop.'@example.test', 'status' => 'approved'] + $now);
            DB::table('ra_branches')->insert(['id' => $branch, 'ra_shop_id' => $shop, 'name' => 'Main '.$shop, 'is_active' => true] + $now);
            DB::table('ra_shops')->where('id', $shop)->update(['main_branch_id' => $branch]);
        }
        DB::table('ra_branches')->insert(['id' => 292, 'ra_shop_id' => 190, 'name' => 'Second', 'is_active' => true] + $now);
        foreach (['testweb.sample-shop.example' => [190, 290], 'sample-shop.example' => [190, 290], 'testweb.second.example' => [190, 292], 'testweb.other-shop.example' => [191, 291]] as $host => [$shop, $branch]) {
            DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => str_replace('.', '-', $host), 'ra_shop_id' => $shop, 'default_branch_id' => $branch, 'secret' => Crypt::encryptString('synthetic-social'),
                'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false] + $now);
        }
        RaFrontendSites::forgetInstalled();
        Storage::fake('local'); Storage::disk('local')->put('website-media/'.self::FILE, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        DB::table('ra_shops')->where('id', 190)->update(['logo_path' => self::FILE]);
        config(['ra_plain_logo.shops' => '190']);
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function visit(string $host): string
    {
        StorefrontTenant::reset(); $this->flushHeaders(); $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, 'GET', '/', '203.0.113.9'), 'synthetic-social');
        return (string) $this->withHeaders(['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'])->get('https://pos-origin.phonelabsburnley.co.uk/')->assertOk()->getContent();
    }

    public function test_only_the_named_shops_test_website_shows_its_logo(): void
    {
        $page = $this->visit('testweb.sample-shop.example');
        $this->assertStringContainsString(self::MARK, $page); $this->assertStringContainsString('url("/website-media/'.self::FILE.'")', $page);
        $this->assertStringContainsString('class="logo" href="#/" aria-label="', $page, 'the name stays for screen readers');
        $this->assertStringNotContainsString(self::MARK, $this->visit('sample-shop.example'), 'never on the main website');
        DB::table('ra_shops')->where('id', 191)->update(['logo_path' => '191/logo-abcdefgh12345678.png']);
        $this->assertStringNotContainsString(self::MARK, $this->visit('testweb.other-shop.example'));
    }

    public function test_nothing_changes_when_off_or_when_the_picture_is_missing_or_belongs_to_another_shop(): void
    {
        config(['ra_plain_logo.shops' => '0']); $this->assertStringNotContainsString(self::MARK, $this->visit('testweb.sample-shop.example'));
        config(['ra_plain_logo.shops' => 'all']);
        foreach ([null, '191/logo-abcdefgh12345678.png', '190/logo-zzzzzzzz12345678.png', '190/logo-x");}.png'] as $path) {
            DB::table('ra_shops')->where('id', 190)->update(['logo_path' => $path]);
            $this->assertStringNotContainsString(self::MARK, $this->visit('testweb.sample-shop.example'));
        }
    }
}
