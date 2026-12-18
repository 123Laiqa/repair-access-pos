<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\Insights\RaGoogleInsights;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** 18 Dec: Google Analytics + Search Console panel (RA_GOOGLE_INSIGHTS). Google is faked; no real sign-in. */
class RaGoogleInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $manager; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = RaShop::create(['name' => 'GI Shop', 'slug' => 'gi-shop', 'contact_email' => 'gi@example.test', 'status' => 'approved']);
        foreach (['owner', 'manager', 'cashier'] as $role) {
            $this->$role = User::create(['name' => $role, 'email' => $role.'@gi.example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
        }
    }

    public function test_off_by_default(): void
    {
        $this->actingAs($this->owner)->get('/pos/seo/insights')->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/seo/insights/connect')->assertNotFound();
    }

    public function test_ranges_use_uk_dates(): void
    {
        $now = CarbonImmutable::parse('2026-03-29 00:30:00', 'UTC'); // 01:30 in London after the clocks go forward (a Sunday)
        $this->assertSame(['2026-03-29', '2026-03-29'], RaGoogleInsights::range('today', $now));
        $this->assertSame(['2026-03-28', '2026-03-28'], RaGoogleInsights::range('yesterday', $now));
        $this->assertSame(['2026-03-23', '2026-03-29'], RaGoogleInsights::range('week', $now));
        $this->assertSame(['2026-02-01', '2026-02-28'], RaGoogleInsights::range('last_month', $now));
    }

    public function test_sample_mode_connects_and_labels_figures_as_samples(): void
    {
        config(['ra_google_insights.enabled' => true, 'ra_google_insights.provider' => 'fake']);
        Http::fake();
        $this->actingAs($this->manager)->post('/pos/seo/insights/connect')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/seo/insights')->assertOk()->assertSee('Connect Google');
        $this->actingAs($this->owner)->post('/pos/seo/insights/connect')->assertRedirect('/pos/seo/insights');
        $this->actingAs($this->owner)->get('/pos/seo/insights')->assertOk()->assertSee('Sample figures')->assertSee('Choose your website');
        $this->actingAs($this->owner)->post('/pos/seo/insights/choose', ['property' => 'properties/100000001', 'site' => 'sc-domain:example.co.uk'])->assertRedirect();
        $this->actingAs($this->manager)->get('/pos/seo/insights?range=week')->assertOk()->assertSee('210')->assertSee('phone repair near me');
        $this->actingAs($this->manager)->get('/pos/seo/insights?range=last_month&tab=countries')->assertOk()->assertSee('United Kingdom')->assertSee('GBR');
        $this->actingAs($this->cashier)->get('/pos/seo/insights')->assertForbidden();
        // A property not offered by Google is refused.
        $this->actingAs($this->owner)->post('/pos/seo/insights/choose', ['property' => 'properties/999'])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_live_google_flow_reads_reports_with_encrypted_tokens(): void
    {
        config(['ra_google_insights.enabled' => true, 'ra_google_insights.provider' => 'google', 'ra_google_insights.client_id' => 'cid', 'ra_google_insights.client_secret' => 'csecret']);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.secret-access', 'refresh_token' => '1//secret-refresh', 'expires_in' => 3600]),
            'analyticsadmin.googleapis.com/*' => Http::response(['accountSummaries' => [['displayName' => 'My Shop', 'propertySummaries' => [['property' => 'properties/123', 'displayName' => 'Website']]]]]),
            'www.googleapis.com/webmasters/v3/sites' => Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:myshop.example', 'permissionLevel' => 'siteOwner'], ['siteUrl' => 'https://other.example/', 'permissionLevel' => 'siteUnverifiedUser']]]),
            'analyticsdata.googleapis.com/*' => Http::response(['rows' => [['dimensionValues' => [['value' => 'United Kingdom']], 'metricValues' => [['value' => '77'], ['value' => '90'], ['value' => '300']]]],
                'totals' => [['metricValues' => [['value' => '80'], ['value' => '95'], ['value' => '320']]]]]),
            'www.googleapis.com/webmasters/v3/sites/*' => Http::response(['rows' => [['keys' => ['gbr'], 'clicks' => 14, 'impressions' => 500, 'ctr' => 0.028, 'position' => 6.2]]]),
        ]);
        $r = $this->actingAs($this->owner)->post('/pos/seo/insights/connect');
        $location = $r->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertStringContainsString('analytics.readonly', urldecode($location));
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        // A forged state is refused.
        $this->actingAs($this->owner)->get('/pos/seo/insights/callback?state=wrong&code=abc')->assertRedirect('/pos/seo/insights');
        $this->assertSame(0, DB::table('ra_google_insights_connections')->count());
        $this->actingAs($this->owner)->post('/pos/seo/insights/connect');
        $location = $this->actingAs($this->owner)->post('/pos/seo/insights/connect')->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->actingAs($this->owner)->get('/pos/seo/insights/callback?state='.$q['state'].'&code=abc')->assertRedirect('/pos/seo/insights');
        $row = DB::table('ra_google_insights_connections')->first();
        $this->assertSame('google', $row->provider);
        $this->assertStringNotContainsString('secret-access', (string) $row->token_encrypted);
        $this->assertStringNotContainsString('secret-refresh', (string) $row->refresh_encrypted);

        $page = $this->actingAs($this->owner)->get('/pos/seo/insights')->assertOk()->assertSee('My Shop · Website')->assertSee('sc-domain:myshop.example');
        $page->assertDontSee('https://other.example/');
        $this->actingAs($this->owner)->post('/pos/seo/insights/choose', ['property' => 'properties/123', 'site' => 'sc-domain:myshop.example'])->assertRedirect();
        $this->actingAs($this->owner)->get('/pos/seo/insights?range=yesterday')->assertOk()->assertSee('80')->assertSee('320')->assertSee('2.8%')->assertDontSee('Sample figures');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'analyticsdata.googleapis.com/v1beta/properties/123:runReport') && $r->hasHeader('Authorization', 'Bearer ya29.secret-access'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/sites/sc-domain%3Amyshop.example/searchAnalytics/query'));

        $this->actingAs($this->owner)->post('/pos/seo/insights/disconnect')->assertRedirect();
        $this->assertNull(DB::table('ra_google_insights_connections')->value('token_encrypted'));
        $this->actingAs($this->owner)->get('/pos/seo/insights')->assertSee('Connect Google');
    }
}
