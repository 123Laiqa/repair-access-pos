<?php

namespace Tests\Feature;

use App\Services\{RaSocialLinks, RaWebsiteSettings};
use App\Support\{RaFrontendSites, StorefrontTenant};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail};
use Tests\TestCase;

// A shop's own social pages at the foot of its test website (owner, 31 Dec 2026). Synthetic shops only. The page itself: tests/browser/social-links.cjs.
final class RaSocialLinksTest extends TestCase
{
    use RefreshDatabase;

    private const MARK = 'window.RA_SOCIAL=';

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
        $this->link('facebook', 'https://www.facebook.com/sample'); $this->link('twitter', 'https://x.com/sample'); $this->link('instagram', 'https://www.instagram.com/unchecked', null);
        config(['ra_social_links.shops' => 'all']);
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function link(string $channel, string $url, mixed $checked = 'now', bool $visible = true): void
    {
        DB::table('ra_shop_social_links')->insert(['ra_shop_id' => 190, 'channel' => $channel, 'url' => $url, 'visible' => $visible, 'checked_at' => $checked ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function visit(string $host): string
    {
        StorefrontTenant::reset(); $this->flushHeaders(); $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, 'GET', '/', '203.0.113.9'), 'synthetic-social');
        return (string) $this->withHeaders(['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'])->get('https://pos-origin.phonelabsburnley.co.uk/')->assertOk()->getContent();
    }

    public function test_the_shops_test_website_gets_its_confirmed_pages_only(): void
    {
        $page = $this->visit('testweb.sample-shop.example');
        $this->assertStringContainsString(self::MARK, $page);
        $this->assertSame([['Facebook', 'https://www.facebook.com/sample'], ['X', 'https://x.com/sample']], RaSocialLinks::for(190));
        $this->assertStringNotContainsString('unchecked', substr($page, strpos($page, self::MARK), 600));
    }

    public function test_never_a_main_website_another_branchs_site_or_another_shop(): void
    {
        foreach (['sample-shop.example', 'testweb.second.example', 'testweb.other-shop.example'] as $host) $this->assertStringNotContainsString(self::MARK, $this->visit($host), $host);
        config(['ra_social_links.shops' => '0']);
        $this->assertStringNotContainsString(self::MARK, $this->visit('testweb.sample-shop.example'));
    }

    public function test_hidden_links_stay_hidden_and_a_link_cannot_break_out_of_the_page(): void
    {
        DB::table('ra_shop_social_links')->where('channel', 'facebook')->update(['visible' => 0]);
        DB::table('ra_shop_social_links')->where('channel', 'twitter')->update(['url' => 'https://x.com/</script><b>']);
        $page = $this->visit('testweb.sample-shop.example');
        $this->assertStringNotContainsString('x.com/</script><b>', $page);
        $this->assertCount(1, RaSocialLinks::for(190));
    }

    public function test_the_settings_page_takes_youtube_and_pinterest_and_confirms_what_the_shop_saves(): void
    {
        $name = 'Fixture 190'; $social = ['youtube' => ['url' => 'https://www.youtube.com/@sample', 'visible' => 1], 'pinterest' => ['url' => 'https://www.pinterest.com/sample', 'visible' => 1]];
        app(RaWebsiteSettings::class)->saveSite(190, ['name' => $name, 'social' => $social]);
        $this->assertSame(['YouTube', 'Pinterest'], array_column(RaSocialLinks::for(190), 0));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(RaWebsiteSettings::class)->saveSite(190, ['name' => $name, 'social' => ['youtube' => ['url' => 'https://example.test/x']]]);
    }
}
