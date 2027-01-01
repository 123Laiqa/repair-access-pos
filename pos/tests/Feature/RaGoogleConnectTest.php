<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaGoogleConnect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Connect with Google (RA_GOOGLE_CONNECT): one return address for every POS address. Google is faked; no real sign-in. */
class RaGoogleConnectTest extends TestCase
{
    use RefreshDatabase;

    private const CENTRAL = 'https://staff.example.test/pos/google-drive/callback';

    private User $owner; private User $manager; private User $cashier; private User $rival;
    private int $shop; private int $other;
    private array $sent = [];
    private array $callResults = [];
    private string $scope = '';
    private array $customers = ['customers/1112223334'];
    private array $sites = ['sc-domain:shop.example.test'];
    private string $managerCid = '1112223334';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['ra_google_connect.enabled' => true, 'ra_google_connect.callback_url' => self::CENTRAL,
            'ra_google_drive.enabled' => true, 'ra_google_drive.client_id' => 'shared-id', 'ra_google_drive.client_secret' => 'shared-secret',
            'ra_google_insights.enabled' => true, 'ra_google_insights.provider' => 'google', 'ra_gbp.api_enabled' => true,
            'ra_marketing.enabled' => true, 'ra_marketing.google_ads.enabled' => true, 'ra_marketing.google_ads.provider' => 'google', 'ra_marketing.google_ads.developer_token' => null]);
        foreach (['shop' => 'one', 'other' => 'two'] as $prop => $slug) {
            $this->$prop = RaShop::forceCreate(['id' => $prop === 'shop' ? 24 : 25, 'name' => 'GC '.$slug, 'slug' => 'gc-'.$slug, 'contact_email' => $slug.'@gc.example.test', 'status' => 'approved'])->id;
        }
        $mk = fn ($role, $shop, $n) => User::create(['name' => $n, 'email' => $n.'@gc.example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        $this->owner = $mk('owner', $this->shop, 'owner'); $this->manager = $mk('manager', $this->shop, 'manager');
        $this->cashier = $mk('cashier', $this->shop, 'cashier'); $this->rival = $mk('owner', $this->other, 'rival');
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            $this->sent[] = $r;
            $u = $r->url();
            return match (true) {
                str_contains($u, 'oauth2.googleapis.com/token') => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600, 'scope' => $this->scope]),
                str_contains($u, 'oauth2.googleapis.com/revoke') => Http::response([]),
                str_contains($u, 'accountSummaries') => Http::response(['accountSummaries' => [['displayName' => 'Shop', 'propertySummaries' => [['property' => 'properties/77', 'displayName' => 'Site']]]]]),
                str_contains($u, 'webmasters/v3/sites') => Http::response(['siteEntry' => array_map(fn ($s) => ['siteUrl' => $s, 'permissionLevel' => 'siteOwner'], $this->sites)]),
                str_contains($u, 'listAccessibleCustomers') => Http::response(['resourceNames' => $this->customers]),
                str_contains($u, 'searchStream') && str_contains((string) $r['query'], 'SELECT customer.id, customer.manager') => Http::response([['results' => [['customer' => ['id' => explode('/', $u)[5], 'manager' => explode('/', $u)[5] === $this->managerCid]]]]]),
                str_contains($u, 'searchStream') && str_contains((string) $r['query'], 'FROM call_view') => Http::response([['results' => $this->callResults]]),
                str_contains($u, 'searchStream') => Http::response([]),
                str_contains($u, '/drive/v3/about') => Http::response(['user' => ['emailAddress' => 'shop@example.test']]),
                str_contains($u, '/drive/v3/files') => Http::response(['id' => 'f1', 'modifiedTime' => 't1']),
                str_contains($u, '/spreadsheets/') => Http::response(['values' => []]),
                default => Http::response([], 500),
            };
        });
    }

    /** Presses Connect and returns the query sent to Google. */
    private function press(string $service, ?User $u = null): array
    {
        $go = $this->actingAs($u ?? $this->owner)->post('/pos/google/connect/'.$service)->assertRedirect();
        $this->assertStringStartsWith('https://accounts.google.com/', $go->headers->get('Location'));
        parse_str(parse_url($go->headers->get('Location'), PHP_URL_QUERY), $q);
        return $q;
    }

    private function finish(string $service, string $scope)
    {
        $this->scope = $scope;
        return $this->actingAs($this->owner)->get('/pos/google/return?'.http_build_query(['code' => 'c', 'state' => $this->press($service)['state']]));
    }

    public function test_everything_is_hidden_while_the_switch_is_off(): void
    {
        config(['ra_google_connect.enabled' => false]);
        $this->get('/pos/google-drive/callback?state=x&code=y')->assertRedirect(route('login'));
        foreach (['/pos/google', '/pos/google/return'] as $p) $this->actingAs($this->owner)->get($p)->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/google/connect/drive')->assertNotFound();
        // The older Drive flow keeps its own return address.
        $go = $this->actingAs($this->owner)->post('/pos/google-drive/connect', ['folder' => 'X']);
        $this->assertStringContainsString(rawurlencode('/pos/google-drive/callback'), $go->headers->get('Location'));
    }

    public function test_every_service_uses_the_one_return_address_the_shared_keys_and_only_its_own_access(): void
    {
        $want = ['drive' => 'https://www.googleapis.com/auth/drive.file', 'insights' => 'https://www.googleapis.com/auth/analytics.readonly https://www.googleapis.com/auth/webmasters.readonly',
            'business' => 'https://www.googleapis.com/auth/business.manage', 'ads' => 'https://www.googleapis.com/auth/adwords'];
        foreach ($want as $service => $scope) {
            $q = $this->press($service);
            $this->assertSame([self::CENTRAL, 'shared-id', $scope], [$q['redirect_uri'], $q['client_id'], $q['scope']], $service);
            $this->assertNotSame('true', $q['include_granted_scopes'] ?? 'false');
        }
    }

    public function test_the_older_connect_buttons_use_the_one_return_address_too(): void
    {
        $this->actingAs($this->owner);
        foreach ([$this->post('/pos/google-drive/connect', ['folder' => 'My folder']), $this->post(route('ra.seo.insights.connect')), $this->get(route('ra.seo.google.connect')),
            $this->get('/pos/marketing/connect/google_ads')] as $res) {
            parse_str(parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
            $this->assertSame(self::CENTRAL, $q['redirect_uri']);
        }
    }

    public function test_the_central_address_passes_the_code_only_to_our_own_pos_addresses(): void
    {
        $state = $this->press('drive')['state'];
        auth()->logout();
        $r = $this->get('/pos/google-drive/callback?'.http_build_query(['state' => $state, 'code' => 'c+/=1', 'scope' => 'x', 'authuser' => '0']));
        $to = $r->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://localhost/pos/google/return?', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertSame(['state' => $state, 'code' => 'c+/=1'], $q);
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $r->headers->get('Referrer-Policy'));

        $mk = fn (array $s) => Crypt::encryptString(json_encode($s + ['p' => 'google-connect', 'n' => 'n', 'h' => 'localhost', 'e' => now()->addMinute()->timestamp]));
        foreach ([$mk(['h' => 'evil.example.test']), $mk(['h' => 'localhost@evil.example.test']), $mk(['e' => now()->subMinute()->timestamp])] as $bad) {
            $this->get('/pos/google-drive/callback?'.http_build_query(['state' => $bad, 'code' => 'c']))->assertStatus(400);
        }
        // Anything we did not make falls to the older Drive flow, which asks a signed-out visitor to sign in and refuses a wrong state.
        foreach (['junk', '', $mk(['p' => 'other'])] as $bad) $this->get('/pos/google-drive/callback?'.http_build_query(['state' => $bad, 'code' => 'c']))->assertRedirect(route('login'));
        $this->get('/pos/google-drive/callback?state[]=a&code=c')->assertRedirect(route('login'));
        $this->actingAs($this->owner)->get('/pos/google-drive/callback?state=junk&code=c')->assertForbidden();
    }

    public function test_registered_shop_addresses_are_allowed_only_while_active(): void
    {
        DB::table('ra_frontend_sites')->insert(['ra_shop_id' => $this->shop, 'host' => 'pos.shop-one.test', 'status' => 'active', 'secret' => 'x', 'created_at' => now(), 'updated_at' => now()]
            + array_fill_keys(array_intersect(['slug', 'name'], \Illuminate\Support\Facades\Schema::getColumnListing('ra_frontend_sites')), 'shop-one'));
        $this->assertTrue(RaGoogleConnect::allowedHost('POS.shop-one.test'));
        $this->assertFalse(RaGoogleConnect::allowedHost('pos.shop-two.test'));
        DB::table('ra_frontend_sites')->update(['status' => 'disabled']);
        $this->assertFalse(RaGoogleConnect::allowedHost('pos.shop-one.test'));
    }

    public function test_with_the_portals_split_the_staff_address_is_the_central_one(): void
    {
        config(['ra_google_connect.callback_url' => '', 'ra_portals.enabled' => true, 'ra_portals.staff_host' => 'staff.example.test', 'ra_portals.operator_host' => 'operator.example.test']);
        $this->assertSame(self::CENTRAL, RaGoogleConnect::callbackUrl());
        $old = Crypt::encryptString(json_encode(['p' => 'google-connect', 'n' => 'n', 'h' => 'staff.example.test', 'e' => 1]));
        $this->get(self::CENTRAL.'?'.http_build_query(['state' => $old, 'code' => 'y']))->assertStatus(400); // reached, and refused as expired
        $this->get('https://operator.example.test/pos/google-drive/callback?state=x')->assertNotFound();
        $this->assertFalse(RaGoogleConnect::allowedHost('operator.example.test'));
    }

    public function test_a_code_brought_by_anyone_else_or_used_twice_is_refused(): void
    {
        $state = $this->press('business')['state'];
        // Another shop's owner, in a different session.
        $this->flushSession();
        $this->actingAs($this->rival)->get('/pos/google/return?'.http_build_query(['code' => 'c', 'state' => $state]))->assertRedirect('/pos/google')->assertSessionHas('google_problem');
        // Same browser, but a different person has signed in since.
        $state = $this->press('business')['state'];
        $this->actingAs($this->rival)->get('/pos/google/return?'.http_build_query(['code' => 'c', 'state' => $state]))->assertSessionHas('google_problem');
        // Wrong state uses up the pending sign-in, so the right one cannot follow.
        $state = $this->press('business')['state'];
        $this->actingAs($this->owner)->get('/pos/google/return?code=c&state=wrong')->assertSessionHas('google_problem');
        $this->actingAs($this->owner)->get('/pos/google/return?'.http_build_query(['code' => 'c', 'state' => $state]))->assertSessionHas('google_problem');
        // Too late.
        $state = $this->press('business')['state'];
        $this->travel(16)->minutes();
        $this->actingAs($this->owner)->get('/pos/google/return?'.http_build_query(['code' => 'c', 'state' => $state]))->assertSessionHas('google_problem');
        $this->assertSame([], $this->sent);
        $this->assertSame(0, DB::table('ra_gbp_connections')->count());
    }

    public function test_only_the_owner_connects_and_managers_can_look(): void
    {
        $this->actingAs($this->manager)->get('/pos/google')->assertOk()->assertSee('Ask the shop owner')->assertDontSee('Connect with Google</button>', false);
        $this->actingAs($this->manager)->post('/pos/google/connect/drive')->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/google/ads-account', ['account' => '1112223334'])->assertForbidden();
        $this->actingAs($this->cashier)->get('/pos/google')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/google')->assertOk()->assertSee('Connect with Google</button>', false);
    }

    public function test_services_that_are_not_ready_offer_no_button(): void
    {
        config(['ra_gbp.api_enabled' => false, 'ra_google_insights.provider' => 'fake', 'ra_marketing.google_ads.enabled' => false]);
        $html = $this->actingAs($this->owner)->get('/pos/google')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'Connect with Google</button>'));
        $this->assertSame(3, substr_count($html, 'data-state="waiting"'));
        foreach (['business', 'insights', 'ads'] as $s) $this->post('/pos/google/connect/'.$s)->assertStatus(409);
        config(['ra_google_drive.client_secret' => '']);
        $this->post('/pos/google/connect/drive')->assertStatus(409);
    }

    public function test_drive_connects_and_shows_for_that_shop_only(): void
    {
        $this->finish('drive', 'https://www.googleapis.com/auth/drive.file')->assertRedirect('/pos/google')->assertSessionHas('status');
        $token = collect($this->sent)->first(fn ($r) => str_contains($r->url(), '/token'));
        $this->assertSame([self::CENTRAL, 'shared-id', 'shared-secret'], [$token['redirect_uri'], $token['client_id'], $token['client_secret']]);
        $this->assertTrue(RaGoogleConnect::status($this->shop)['drive']['connected']);
        $this->assertFalse(RaGoogleConnect::status($this->other)['drive']['connected']);
    }

    public function test_analytics_and_search_console_finish_themselves_when_there_is_one_website(): void
    {
        $scopes = 'https://www.googleapis.com/auth/analytics.readonly https://www.googleapis.com/auth/webmasters.readonly';
        $this->finish('insights', $scopes)->assertRedirect('/pos/google');
        $c = DB::table('ra_google_insights_connections')->where('ra_shop_id', $this->shop)->first();
        $this->assertSame(['properties/77', 'sc-domain:shop.example.test'], [$c->ga_property, $c->sc_site]);
        // Two websites: the owner chooses.
        $this->sites[] = 'https://second.example.test/';
        $this->finish('insights', $scopes)->assertRedirect('/pos/seo/insights');
        $this->assertNull(DB::table('ra_google_insights_connections')->where('ra_shop_id', $this->shop)->value('sc_site'));
    }

    public function test_unticked_boxes_connect_nothing(): void
    {
        $this->finish('insights', 'openid')->assertSessionHas('google_problem');
        $this->finish('business', 'openid')->assertSessionHas('google_problem');
        $this->assertSame(0, DB::table('ra_google_insights_connections')->count() + DB::table('ra_gbp_connections')->count());
        $this->actingAs($this->owner)->get('/pos/google/return?'.http_build_query(['error' => 'cancelled', 'state' => $this->press('drive')['state']]))->assertSessionHas('google_problem');
    }

    public function test_ads_sends_no_retired_developer_token_and_lets_the_owner_pick_a_listed_account(): void
    {
        $this->customers = ['customers/1112223334', 'customers/5556667778'];
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords')->assertRedirect('/pos/google?choose=ads');
        $call = collect($this->sent)->first(fn ($r) => str_contains($r->url(), 'listAccessibleCustomers'));
        $this->assertStringContainsString('/v25/', $call->url());
        $this->assertFalse($call->hasHeader('developer-token'));
        $this->get('/pos/google?choose=ads')->assertOk()->assertSee('Google Ads 555-666-7778');
        $this->post('/pos/google/ads-account', ['account' => '9999999999'])->assertStatus(422);
        $this->post('/pos/google/ads-account', ['account' => '5556667778'])->assertRedirect('/pos/google');
        $this->assertSame('5556667778', DB::table('ra_marketing_connections')->where('ra_shop_id', $this->shop)->value('account_id'));
        $this->actingAs($this->rival)->post('/pos/google/ads-account', ['account' => '5556667778'])->assertStatus(409);
    }

    public function test_disconnecting_one_service_does_not_cut_off_the_others(): void
    {
        $revokes = fn () => collect($this->sent)->filter(fn ($r) => str_contains($r->url(), '/revoke'))->count();
        $this->finish('drive', 'https://www.googleapis.com/auth/drive.file');
        $this->finish('business', 'https://www.googleapis.com/auth/business.manage')->assertRedirect(route('ra.seo.google'));
        $this->post(route('ra.google-drive.disconnect'));
        $this->assertSame(0, $revokes(), 'Google would drop Business Profile as well');
        $this->assertFalse(RaGoogleConnect::status($this->shop)['drive']['connected']);
        $this->post(route('ra.seo.google.disconnect'));
        $this->assertSame(1, $revokes());
    }

    public function test_ads_page_reads_campaigns_and_never_pretends_to_change_a_budget(): void
    {
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords');
        $this->get('/pos/marketing')->assertOk()->assertDontSee('Control my budget')->assertSee('Open Google Ads');
        $this->post('/pos/marketing/ads/budget', ['daily_budget' => '0'])->assertStatus(409);
        $this->assertSame(0, DB::table('ra_marketing_ad_budgets')->count());
        $paths = collect($this->sent)->filter(fn ($r) => str_contains($r->url(), 'googleads.googleapis.com'))->map(fn ($r) => preg_replace('~^.*[:/]~', '', $r->url()))->unique()->values()->all();
        $this->assertSame([], array_diff($paths, ['listAccessibleCustomers', 'searchStream']), 'only reads are sent to Google Ads');
    }

    public function test_campaign_figures_show_and_a_test_only_project_is_explained(): void
    {
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords');
        $c = DB::table('ra_marketing_connections')->first();
        $client = \App\Services\RaMarketing::adsClient();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn ($r) => str_contains($r['query'], 'phone_calls') ? Http::response([['error' => ['message' => 'no such metric']]], 400)
            : Http::response([['results' => [['campaign' => ['id' => '5', 'name' => 'Local', 'status' => 'PAUSED'], 'campaignBudget' => ['amountMicros' => '5000000'], 'metrics' => ['clicks' => '3', 'costMicros' => '1200000']]]]]));
        $this->assertSame([['name' => 'Local', 'status' => 'PAUSED', 'budget_micros' => 5000000, 'clicks' => 3, 'cost_micros' => 1200000, 'calls' => null]], $client->campaigns($c, '2026-12-01', '2026-12-07'));
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response([['error' => ['message' => 'x', 'details' => [['errors' => [['errorCode' => ['authorizationError' => 'CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION']]]]]]]], 403)]);
        \App\Services\RaMarketing::syncAds($this->shop);
        $this->assertStringContainsString('not yet approved', DB::table('ra_marketing_connections')->value('last_error'));
        $this->get('/pos/marketing')->assertOk()->assertSee('not yet approved');
    }

    public function test_the_marketing_section_page_shows_the_channel_buttons(): void
    {
        config(['ra_starter_menus.enabled' => true, 'ra_marketing.channel_cards' => true, 'ra_gbp.api_enabled' => false]);
        $this->actingAs($this->owner);
        $url = route('ra.starter.section', ['section' => 'marketing']);
        $this->get($url)->assertOk()->assertSee('Your channels')->assertSee('Facebook page')->assertSee('Connect (coming soon)')->assertSee('data-channel="google_ads"', false);
        $this->get(route('ra.starter.section', ['section' => 'stock']))->assertOk()->assertDontSee('Your channels');
        $this->actingAs($this->cashier)->get($url)->assertDontSee('Your channels');
    }

    public function test_staged_direct_advertiser_selection_and_optional_review_are_fail_closed(): void
    {
        config(['ra_marketing.google_ads.verified_shop_links' => true, 'ra_marketing.google_ads.verified_shop_links_shops' => '24', 'ra_marketing.google_ads.login_customer_id' => '9990001112']);

        $this->assertTrue(\App\Services\Marketing\AdsShopLink::on(24));
        $this->assertFalse(\App\Services\Marketing\AdsShopLink::on(25));
        $this->customers = ['customers/1112223334', 'customers/5556667778'];
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords')->assertRedirect('/pos/google?choose=ads');
        $this->assertSame(0, DB::table('ra_marketing_connections')->count());
        $this->assertSame(0, DB::table('ra_ads_agency_requests')->count());
        $this->get('/pos/google?choose=ads')->assertOk()->assertSee('request_agency')->assertDontSee('name="request_agency" value="1" checked', false);
        $this->post('/pos/google/ads-account', ['account' => '9999999999'])->assertStatus(422);
        $this->post('/pos/google/ads-account', ['account' => '1112223334'])->assertStatus(422);
        $this->assertSame(0, DB::table('ra_marketing_connections')->count());
        $this->actingAs($this->rival)->post('/pos/google/ads-account', ['account' => '5556667778'])->assertStatus(409);
        $this->actingAs($this->owner)->post('/pos/google/ads-account', ['account' => '5556667778'])->assertRedirect('/pos/google');
        $this->assertDatabaseHas('ra_marketing_connections', ['ra_shop_id' => $this->shop, 'account_id' => '5556667778', 'ads_auth_context' => 'direct']);
        $this->assertSame(0, DB::table('ra_ads_agency_requests')->count());
        $this->post('/pos/google/ads-account', ['account' => '5556667778'])->assertStatus(409);
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords');
        $this->post('/pos/google/ads-account', ['account' => '5556667778', 'request_agency' => '1'])->assertRedirect('/pos/google');
        $this->assertDatabaseHas('ra_ads_agency_requests', ['ra_shop_id' => $this->shop, 'customer_id' => '5556667778', 'status' => 'pending']);
        $this->actingAs($this->manager)->post('/pos/google/ads-agency/withdraw')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/google/ads-agency/withdraw')->assertRedirect('/pos/google');
        $this->assertDatabaseHas('ra_ads_agency_requests', ['ra_shop_id' => $this->shop, 'status' => 'withdrawn']);
        foreach ($this->sent as $call) {
            if (!str_contains($call->url(), 'googleads.googleapis.com')) continue;
            $this->assertFalse($call->hasHeader('login-customer-id'));
            $this->assertMatchesRegularExpression('/(listAccessibleCustomers|searchStream)$/', $call->url());
        }
    }

    public function test_staged_preserves_legacy_context_until_verified_selection(): void
    {
        config(['ra_marketing.google_ads.login_customer_id' => '9990001112']);
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords');
        $old = DB::table('ra_marketing_connections')->first();
        $this->assertNull($old->ads_auth_context);
        $this->assertTrue(collect($this->sent)->contains(fn ($r) => str_contains($r->url(), 'googleads.googleapis.com') && $r->hasHeader('login-customer-id', '9990001112')));
        config(['ra_marketing.google_ads.verified_shop_links' => true, 'ra_marketing.google_ads.verified_shop_links_shops' => 'all']);
        $this->customers = ['customers/5556667778'];
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords');
        $this->assertSame($old->account_id, DB::table('ra_marketing_connections')->first()->account_id);
        $this->assertNull(DB::table('ra_marketing_connections')->first()->ads_auth_context);
        $this->post('/pos/google/ads-account', ['account' => '5556667778', 'request_agency' => '1'])->assertRedirect('/pos/google');
        $this->assertDatabaseHas('ra_marketing_connections', ['account_id' => '5556667778', 'ads_auth_context' => 'direct']);
        $this->post('/pos/marketing/disconnect/google_ads')->assertRedirect();
        $this->assertDatabaseHas('ra_ads_agency_requests', ['status' => 'withdrawn']);
    }

    public function test_approved_call_window_uses_only_verified_shop_metadata_and_never_falls_back_to_samples(): void
    {
        config(['ra_marketing.google_ads.verified_shop_links' => true,
            'ra_marketing.google_ads.verified_shop_links_shops' => 'all', 'ra_marketing.screens' => 'all',
            'ra_marketing.google_ads.call_dashboard' => true, 'ra_marketing.google_ads_sample' => true]);
        $url = '/pos/marketing/google-ads';
        $this->actingAs($this->owner)->get($url)->assertForbidden();
        $cid = '5556667778';
        $this->customers = ['customers/'.$cid];
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords');
        $this->post('/pos/google/ads-account', ['account' => $cid])->assertRedirect('/pos/google');
        $call = ['resourceName'=>"customers/$cid/callViews/one",'startCallDateTime'=>'2026-07-01 10:00:00'];
        $withDuration = $call + ['callDurationSeconds'=>'0'];
        $customer = ['customer'=>['timeZone'=>'Europe/London']];
        $this->callResults = [
            ['callView'=>$call] + $customer,
            ['callView'=>$withDuration],
            ['callView'=>['resourceName'=>'customers/1112223334/callViews/other'] + $withDuration] + $customer,
            ['callView'=>['startCallDateTime'=>'2026-10-25 01:30:00'] + $withDuration] + $customer,
            ['callView'=>['startCallDateTime'=>'2026-03-29 01:30:00'] + $withDuration] + $customer,
            ['callView'=>$withDuration] + $customer,
        ];
        $client = \App\Services\RaMarketing::adsClient();
        $calls = $client->calls(\App\Services\Marketing\AdsShopLink::active($this->shop), '2026-07-01');
        $this->assertCount(1, $calls);
        $this->assertSame(0, $calls[0]['seconds']);
        $this->assertSame('09:00', $calls[0]['at']->format('H:i'));
        $this->get($url)->assertOk()->assertSee('No calls saved')->assertSee('Daily report delayed');
        $end = now('Europe/London')->startOfDay()->toImmutable();
        foreach ([[$this->shop,$cid,1,95], [$this->other,$cid,1,221], [$this->shop,'1112223334',1,242],
                  [$this->shop,$cid,8,263], [$this->shop,$cid,0,284]] as [$shop,$account,$days,$duration]) {
            DB::table('ra_marketing_contacts')->insert(['ra_shop_id'=>$shop,'channel'=>'google_ads','kind'=>'call',
                'external_id'=>"customers/$account/callViews/$duration",'happened_at'=>$end->subDays($days)->utc(),
                'seconds'=>$duration,'who'=>'private-field','created_at'=>now(),'updated_at'=>now()]);
        }
        foreach (range(1, 7) as $day) {
            DB::table('ra_google_ads_daily')->insert(['ra_shop_id'=>$this->shop,'customer_id'=>$cid,
                'day'=>$end->subDays($day)->toDateString(),'cost_micros'=>1000000,'currency'=>'GBP',
                'created_at'=>now(),'updated_at'=>now()]);
        }
        $page = $this->get($url.'?shop='.$this->other.'&cid=1112223334')->assertOk()
            ->assertSee('data-ra-ads-dashboard')->assertSee('Caller report pending')->assertSee('1m 35s')
            ->assertDontSee('private-field')->assertDontSee('Sample data')->assertDontSee('Mark as visited')
            ->assertSee('Daily totals through yesterday')->assertSee('GBP 7.00');
        $this->assertSame(1, substr_count($page->getContent(), 'data-ads-row'));
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->actingAs($this->manager)->get($url)->assertForbidden();
        $this->actingAs($this->rival)->get($url)->assertForbidden();
        $this->actingAs($this->owner);
        DB::table('ra_marketing_connections')->where('ra_shop_id',$this->shop)->update(['ads_auth_context'=>null]);
        $this->get($url)->assertForbidden();
    }

    public function test_staged_report_scope_and_human_review_cannot_cross_tenants_or_branches(): void
    {
        config(['ra_marketing.google_ads.verified_shop_links' => true, 'ra_marketing.google_ads.verified_shop_links_shops' => 'all', 'ra_marketing.screens' => 'all']);
        $this->customers = ['customers/5556667778'];
        $this->finish('ads', 'https://www.googleapis.com/auth/adwords');
        $this->post('/pos/google/ads-account', ['account' => '5556667778', 'request_agency' => '1'])->assertRedirect('/pos/google');
        $req = DB::table('ra_ads_agency_requests')->first();
        $this->actingAs($this->rival)->post('/admin/marketing/ads-agency/'.$req->id.'/review')->assertForbidden();
        $this->actingAs($this->owner)->post('/admin/marketing/ads-agency/'.$req->id.'/review')->assertForbidden();
        $admin = User::create(['name'=>'Reviewer', 'email'=>'reviewer@example.test', 'password'=>'synthetic-password', 'ra_role'=>'super_admin', 'ra_status'=>'active']);
        $this->actingAs($admin)->post('/admin/marketing/ads-agency/'.$req->id.'/review')->assertRedirect();
        $this->assertDatabaseHas('ra_ads_agency_requests', ['id'=>$req->id, 'status'=>'reviewed', 'decided_by'=>$admin->id]);
        $this->post('/admin/marketing/ads-agency/'.$req->id.'/review')->assertStatus(409);
        $day = now('Europe/London')->subDay()->toDateString();
        foreach ([[$this->shop, '5556667778', 11], [$this->shop, '1112223334', 900], [$this->other, '5556667778', 999]] as [$shop, $cid, $clicks]) {
            DB::table('ra_google_ads_daily')->insert(['ra_shop_id'=>$shop, 'customer_id'=>$cid, 'day'=>$day, 'clicks'=>$clicks, 'created_at'=>now(), 'updated_at'=>now()]);
        }
        $this->assertSame(11, \App\Services\Marketing\Screens\Screens::reported($this->shop,'google_ads',$day,$day)['taps']);
        $this->assertSame(11, \App\Services\RaMarketing::adsSummary($this->shop)['totals']['clicks']);
        $this->assertNull(\App\Services\Marketing\Screens\Screens::reported($this->other,'google_ads',$day,$day)['taps']);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id'=>$this->shop,'name'=>'Main','is_active'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $branch2 = DB::table('ra_branches')->insertGetId(['ra_shop_id'=>$this->shop,'name'=>'Other','is_active'=>1,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('ra_branch_user')->insert(['ra_shop_id'=>$this->shop,'ra_branch_id'=>$branch,'user_id'=>$this->manager->id,'created_at'=>now(),'updated_at'=>now()]);
        $this->actingAs($this->manager)->get('/pos/marketing')->assertForbidden();
        $this->get('/pos/marketing/summary')->assertForbidden();
        $this->post('/pos/marketing/ads/sync')->assertForbidden();
        foreach (['5556667778','1112223334'] as $cid) {
            DB::table('ra_marketing_contacts')->insert(['ra_shop_id'=>$this->shop,'channel'=>'google_ads','kind'=>'call','external_id'=>'customers/'.$cid.'/callViews/sample','happened_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        }
        $this->assertSame(0, \App\Services\Marketing\Screens\JobChannels::open($this->shop,[$branch])->count());
        $this->assertSame(1, \App\Services\Marketing\Screens\JobChannels::open($this->shop,[$branch,$branch2])->count());
        $this->assertSame(0, \App\Services\Marketing\Screens\JobChannels::open($this->other,[$branch,$branch2])->count());
        $this->actingAs($this->rival);
        $go=$this->press('ads',$this->rival);
        $this->get('/pos/google/return?'.http_build_query(['code'=>'c','state'=>$go['state']]))->assertRedirect('/pos/google?choose=ads');
        $this->post('/pos/google/ads-account',['account'=>'5556667778'])->assertStatus(409);
        $this->assertDatabaseMissing('ra_marketing_connections',['ra_shop_id'=>$this->other]);
        foreach ($this->sent as $call) if (str_contains($call->url(),'googleads.googleapis.com')) $this->assertMatchesRegularExpression('/(listAccessibleCustomers|searchStream)$/',$call->url());
    }

    public function test_staged_allowlist_keeps_other_existing_links_on_legacy_path(): void
    {
        config(['ra_marketing.google_ads.verified_shop_links'=>true,
            'ra_marketing.google_ads.verified_shop_links_shops'=>(string)$this->other,
            'ra_marketing.google_ads.login_customer_id'=>'9990001112']);
        $this->finish('ads','https://www.googleapis.com/auth/adwords')->assertRedirect('/pos/google');
        $c=DB::table('ra_marketing_connections')->first();
        $this->assertNull($c->ads_auth_context);
        $this->assertTrue(collect($this->sent)->contains(fn ($r)=>str_contains($r->url(),'googleads.googleapis.com') && $r->hasHeader('login-customer-id','9990001112')));
        $this->assertSame(0,DB::table('ra_ads_agency_requests')->count());
    }
}
