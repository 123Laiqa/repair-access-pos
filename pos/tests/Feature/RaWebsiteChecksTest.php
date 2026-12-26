<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\{RaPlatformAccounts, RaWebsiteChecks as Checks};
use Illuminate\Support\Facades\{DB, Http};

/** Google's speed check, and telling Bing and others about changed pages. */
class RaWebsiteChecksTest extends RaSeoWebsiteTest
{
    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->u = User::forceCreate(['name' => 'Sample', 'email' => 'o@example.test', 'password' => bcrypt('x'), 'ra_shop_id' => $this->shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
        config(['ra_website_checks.shops' => (string) $this->shop, 'ra_platform_accounts.enabled' => true]);
    }

    private function google(int $score): array
    {
        return ['lighthouseResult' => ['categories' => ['performance' => ['score' => $score / 100]], 'audits' => ['largest-contentful-paint' => ['score' => 0.2, 'numericValue' => 4321],
            'image-delivery-insight' => ['score' => 0, 'title' => 'x', 'metricSavings' => ['LCP' => 900]], 'unused-javascript' => ['score' => 0.5, 'details' => ['overallSavingsMs' => 1200]], 'made-up' => ['score' => 0, 'title' => 'Jargon'], 'font-display' => ['score' => 1]]]];
    }

    public function test_off_by_default_and_only_for_the_named_shop(): void
    {
        $this->assertSame('0', (string) (require base_path('config/ra_website_checks.php'))['shops']);
        config(['ra_website_checks.shops' => (string) $this->other]);
        $this->actingAs($this->u)->get('/pos/seo/speed')->assertNotFound(); $this->post('/pos/seo/speed')->assertNotFound();
        $this->get('/pos/seo')->assertOk()->assertDontSee('Website speed'); $this->assertSame(0, Checks::tell()); $this->assertSame(0, Checks::measure());
    }

    public function test_a_speed_check_runs_in_the_background_and_shows_plain_words(): void
    {
        $this->actingAs($this->u)->get('/pos/seo/speed')->assertOk()->assertSee('not open yet');
        RaPlatformAccounts::save('pagespeed', ['api_key' => 'sample-key'], (int) $this->u->id);
        $this->post('/pos/seo/speed')->assertRedirect(); $this->post('/pos/seo/speed'); $this->assertDatabaseCount('ra_website_speed', 1); // a second press waits for the first
        Http::fake(['www.googleapis.com/*' => Http::sequence()->push($this->google(41))->push($this->google(93))]);
        $this->assertSame(1, Checks::measure());
        Http::assertSent(fn ($r) => $r->hasHeader('X-goog-api-key', 'sample-key') && !str_contains($r->url(), 'sample-key') && str_contains(urldecode($r->url()), 'https://'.self::HOST.'/'));
        $this->get('/pos/seo/speed')->assertSeeInOrder(['On a phone', 'Slow', '41 out of 100', 'On a computer', 'Fast', '93 out of 100', '4.3 seconds', 'The page loads program code', 'Make your pictures smaller'])->assertDontSee('Jargon');
    }

    public function test_a_failed_check_says_why_and_keeps_the_last_result(): void
    {
        RaPlatformAccounts::save('pagespeed', ['api_key' => 'sample-key'], (int) $this->u->id);
        foreach ([[429, 'used up for today'], [400, 'could not open your website'], [500, 'did not answer']] as $i => [$code, $say]) {
            Http::swap(new \Illuminate\Http\Client\Factory); Http::fake(['*' => Http::response([], $code)]);
            $this->actingAs($this->u)->post('/pos/seo/speed'); Checks::measure(); $this->get('/pos/seo/speed')->assertSee($say);
        }
        config(['ra_website_checks.day_most' => 3]); $this->post('/pos/seo/speed')->assertSessionHasErrors('speed');
    }

    public function test_only_changed_pages_of_the_real_website_are_told(): void
    {
        $this->enable(); $this->actingAs($this->u)->post('/pos/seo/speed/news', ['on' => 1])->assertRedirect();
        $key = DB::table('ra_website_news')->value('site_key'); $sent = [];
        Http::fake(function ($r) use (&$sent) { $sent[] = $r->data(); return Http::response('', count($sent) === 1 ? 202 : 200); });
        $first = Checks::tell(); $this->assertGreaterThan(2, $first);
        $this->assertSame([self::HOST, $key, 'https://'.self::HOST."/$key.txt"], [$sent[0]['host'], $sent[0]['key'], $sent[0]['keyLocation']]);
        $this->assertContains('https://'.self::HOST.'/repairs/apple/iphone-15', $sent[0]['urlList']); $this->assertStringNotContainsString('hidden', strtolower(json_encode($sent))); $this->assertStringNotContainsString('private-case', json_encode($sent));
        $this->assertSame(0, Checks::tell()); $this->assertCount(1, $sent); // nothing changed, nothing sent
        DB::table('ra_products')->where('id', $this->product)->update(['price_pence' => 1700]);
        fwrite(STDERR, json_encode(DB::table('ra_website_news')->first())); $this->assertSame(1, Checks::tell()); $this->assertStringContainsString('/shop/clear-case', $sent[1]['urlList'][0]);
        DB::table('ra_products')->where('id', $this->product)->update(['publish_website' => false]);
        $this->assertSame(1, Checks::tell()); $this->assertSame(0, Checks::tell()); // a page that has gone is told once
        $this->signedGet("/$key.txt")->assertOk()->assertSeeText($key); $this->signedGet('/'.str_repeat('a', 32).'.txt')->assertNotFound();
        $this->flushHeaders(); $this->app->forgetScopedInstances(); $this->actingAs($this->u)->post('http://localhost/pos/seo/speed/news', ['on' => 0])->assertRedirect(); DB::table('ra_products')->where('id', $this->product)->update(['publish_website' => true]); $this->assertSame(0, Checks::tell());
    }

    public function test_a_test_website_is_never_told_and_a_refusal_is_tried_again(): void
    {
        $this->enable(); Checks::setNews($this->shop, true);
        DB::table('ra_frontend_sites')->update(['host' => 'testweb.seoshop.example']); $this->assertSame(0, Checks::tell()); // no request was made
        $this->actingAs($this->u)->get('/pos/seo/speed')->assertSee('A test website is never sent');
        DB::table('ra_frontend_sites')->update(['host' => self::HOST]);
        Http::fake(['*' => Http::sequence()->push('', 403)->push('', 200)]);
        $this->assertSame(0, Checks::tell()); $this->get('/pos/seo/speed')->assertSee('could not read the key'); $this->assertGreaterThan(0, Checks::tell());
    }
}
