<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Marketing\{AnthropicBannerProvider, FakeDesignProvider, FakeSocialPublisher, GoogleAdsApiClient, MetaPublisher, SvgSanitizer};
use App\Services\RaMarketing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Http, Storage};
use Tests\TestCase;

class RaMarketingTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private User $owner;
    private User $manager;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/London'));
        Storage::fake('local');
        FakeSocialPublisher::$published = [];
        FakeSocialPublisher::$fail = null;
        FakeDesignProvider::$fail = false;
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Promo Phones', 'slug' => 'promo-phones', 'contact_email' => 'p@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market Street', 'city' => 'Bolton', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'owner@promo.test', $this->shop);
        $this->manager = $mk('manager', 'manager@promo.test', $this->shop);
        $this->admin = $mk('super_admin', 'admin@ra.test', null);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->manager->id] + $now);
    }

    private function on(): void
    {
        config(['ra_marketing.enabled' => true, 'ra_marketing.google_ads.enabled' => true, 'ra_marketing.social.enabled' => true, 'ra_marketing.design.enabled' => true]);
    }

    private function connect(User $u, string $platform): void
    {
        $go = $this->actingAs($u)->get("/pos/marketing/connect/$platform")->assertRedirect();
        $this->get($go->headers->get('Location'))->assertRedirect(route('ra.marketing'));
    }

    private function product(string $key = 'banner-square', int $cost = 4, int $price = 10, string $kind = 'banner'): void
    {
        $this->actingAs($this->admin)->post('/admin/marketing/products', ['key' => $key, 'name' => 'Square banner', 'kind' => $kind, 'provider' => 'fake',
            'size' => '1080x1080', 'cost' => $cost, 'price' => $price, 'active' => 1])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function topUp(int $pounds): void
    {
        $this->actingAs($this->admin)->post('/admin/marketing/credits', ['shop_id' => $this->shop, 'amount' => $pounds, 'note' => 'Invoice 7'])->assertRedirect();
    }

    public function test_everything_is_off_by_default(): void
    {
        $this->assertFalse(RaMarketing::enabled());
        $this->actingAs($this->owner)->get('/pos/marketing')->assertForbidden();
        $this->get('/pos/marketing/connect/google_ads')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/marketing')->assertForbidden();
        $this->artisan('ra:marketing-run --ads')->expectsOutputToContain('switched off')->assertSuccessful();
        $this->assertSame(0, DB::table('ra_marketing_connections')->count());
    }

    public function test_owner_connects_google_ads_and_sees_daily_figures(): void
    {
        $this->on();
        $this->actingAs($this->manager)->get('/pos/marketing/connect/google_ads')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()->assertSee('Connect Google Ads')->assertSee("These aren't your results", false);
        $this->connect($this->owner, 'google_ads');
        $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()->assertDontSee("These aren't your results", false);
        $c = DB::table('ra_marketing_connections')->where('platform', 'google_ads')->first();
        $this->assertSame(['active', 'fake', '1234567890'], [$c->status, $c->provider, $c->account_id]);
        $this->assertNotSame('fake-access', $c->token_encrypted, 'token is stored encrypted');
        $this->assertSame(30, DB::table('ra_google_ads_daily')->where('ra_shop_id', $this->shop)->count());
        $s = RaMarketing::adsSummary($this->shop, 7);
        $this->assertSame(7, $s['rows']->count());
        $this->assertSame((int) $s['rows']->sum('clicks'), $s['totals']['clicks']);
        $this->actingAs($this->manager)->get('/pos/marketing')->assertOk()->assertSee('Test Ads account')->assertSee('Cost per enquiry')->assertDontSee('Disconnect');
        $this->actingAs($this->owner)->post('/pos/marketing/disconnect/google_ads')->assertRedirect();
        $this->assertNull(DB::table('ra_marketing_connections')->value('token_encrypted'));
    }

    public function test_oauth_callback_refuses_a_forged_state(): void
    {
        $this->on();
        $this->actingAs($this->owner)->get('/pos/marketing/connect/google_ads');
        $this->get('/pos/marketing/oauth/google_ads/callback?code=x&state=forged')->assertRedirect(route('ra.marketing'))->assertSessionHasErrors('connect');
        $this->assertSame(0, DB::table('ra_marketing_connections')->count());
    }

    public function test_google_ads_api_client_reads_search_stream_with_developer_token(): void
    {
        Http::fake(['googleads.googleapis.com/*' => Http::response([['results' => [
            ['segments' => ['date' => '2026-12-14'], 'metrics' => ['impressions' => '1200', 'clicks' => '48', 'costMicros' => '23450000', 'conversions' => 3.0], 'customer' => ['currencyCode' => 'GBP']],
        ]]])]);
        $client = new GoogleAdsApiClient(['developer_token' => 'dev-token', 'client_id' => 'cid', 'client_secret' => 'sec', 'login_customer_id' => '111-222-3333', 'api_version' => 'v21']);
        $conn = (object) ['id' => 1, 'account_id' => '1234567890', 'token_encrypted' => Crypt::encryptString('acc'), 'token_expires_at' => now()->addHour(), 'refresh_encrypted' => null];
        $rows = $client->daily($conn, '2026-12-08', '2026-12-14');
        $this->assertSame([['day' => '2026-12-14', 'impressions' => 1200, 'clicks' => 48, 'cost_micros' => 23450000, 'conversions' => 3.0, 'currency' => 'GBP']], $rows);
        Http::assertSent(fn ($r) => $r->hasHeader('developer-token', 'dev-token') && $r->hasHeader('login-customer-id', '1112223333')
            && str_contains($r->url(), '/v21/customers/1234567890/googleAds:searchStream') && str_contains($r['query'], "BETWEEN '2026-12-08' AND '2026-12-14'"));
    }

    public function test_super_admin_sets_prices_with_margin_and_cannot_sell_below_cost(): void
    {
        $this->on();
        $this->actingAs($this->admin)->post('/admin/marketing/products', ['key' => 'banner-square', 'name' => 'Square', 'kind' => 'banner', 'provider' => 'openai',
            'size' => '1080x1080', 'cost' => 5, 'price' => 3, 'active' => 1])->assertSessionHasErrors('price');
        $this->actingAs($this->admin)->post('/admin/marketing/products', ['key' => 'promo-video', 'name' => 'Video', 'kind' => 'video', 'provider' => 'openai',
            'size' => '1080x1920', 'cost' => 1, 'price' => 3, 'active' => 1])->assertSessionHasErrors('provider');
        $this->product();
        $this->actingAs($this->admin)->get('/admin/marketing')->assertOk()->assertSee('£6.00 (60%)', false);
        $this->actingAs($this->owner)->get('/admin/marketing')->assertForbidden();
    }

    public function test_design_is_paid_from_balance_made_and_refunded_on_failure(): void
    {
        $this->on();
        $this->product();
        $this->actingAs($this->manager)->post('/pos/marketing/designs', ['details_ok' => 1, 'product' => 'banner-square', 'prompt' => 'Christmas screen offer'])->assertStatus(409);
        $this->topUp(25);
        $this->actingAs($this->manager)->post('/pos/marketing/designs', ['details_ok' => 1, 'product' => 'banner-square', 'prompt' => 'Christmas screen offer', 'headline' => '10% off screens'])->assertRedirect();
        $this->assertSame(1500, RaMarketing::balance($this->shop));
        $this->artisan('ra:marketing-run')->assertSuccessful();
        $job = DB::table('ra_design_jobs')->first();
        $this->assertSame('done', $job->status);
        Storage::disk('local')->assertExists($job->result_path);
        $this->get("/pos/marketing/designs/{$job->id}/file")->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertSee('10% off screens', false);

        FakeDesignProvider::$fail = true;
        $this->post('/pos/marketing/designs', ['details_ok' => 1, 'product' => 'banner-square', 'prompt' => 'New year offer'])->assertRedirect();
        $this->assertSame(500, RaMarketing::balance($this->shop));
        RaMarketing::runDesigns();
        $this->assertSame('failed', DB::table('ra_design_jobs')->orderByDesc('id')->value('status'));
        $this->assertSame(1500, RaMarketing::balance($this->shop));
        $this->assertSame(1, DB::table('ra_marketing_wallet')->where('reason', 'refund')->count());
        RaMarketing::runDesigns();
        $this->assertSame(1, DB::table('ra_marketing_wallet')->where('reason', 'refund')->count(), 'refunds only once');
    }

    public function test_other_shops_cannot_see_designs_or_decide_posts(): void
    {
        $this->on();
        $this->product('banner-free', 0, 0);
        $this->actingAs($this->owner)->post('/pos/marketing/designs', ['details_ok' => 1, 'product' => 'banner-free', 'prompt' => 'Free banner test']);
        RaMarketing::runDesigns();
        $job = DB::table('ra_design_jobs')->first();
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Rival', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $rival = User::query()->forceCreate(['name' => 'Rival', 'email' => 'r@rival.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($rival)->get("/pos/marketing/designs/{$job->id}/file")->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/marketing/posts', ['caption' => 'Visit us', 'targets' => ['gbp'], 'branch_id' => $this->branch])->assertRedirect();
        $post = DB::table('ra_social_posts')->value('id');
        $this->actingAs($rival)->post("/pos/marketing/posts/$post/decide", ['decision' => 'approve'])->assertStatus(409);
        $this->assertSame('pending', DB::table('ra_social_posts')->value('status'));
    }

    public function test_manager_post_waits_for_owner_then_publishes_to_each_channel(): void
    {
        $this->on();
        $this->product('banner-free', 0, 0);
        $this->connect($this->owner, 'facebook');
        $this->assertSame(['facebook', 'instagram'], DB::table('ra_marketing_connections')->orderBy('platform')->pluck('platform')->all());
        $this->actingAs($this->manager)->post('/pos/marketing/designs', ['details_ok' => 1, 'product' => 'banner-free', 'prompt' => 'Free battery check']);
        RaMarketing::runDesigns();
        $design = DB::table('ra_design_jobs')->value('id');

        $this->actingAs($this->manager)->post('/pos/marketing/posts', ['caption' => 'Free battery checks this week', 'targets' => ['tiktok']])->assertSessionHasErrors('targets');
        $this->post('/pos/marketing/posts', ['caption' => 'Free battery checks this week', 'targets' => ['instagram']])->assertSessionHasErrors('design_id');
        $this->post('/pos/marketing/posts', ['caption' => 'Free battery checks this week', 'targets' => ['facebook', 'instagram', 'gbp'], 'design_id' => $design, 'branch_id' => $this->branch])
            ->assertSessionHas('message', 'Post sent to the shop owner for approval.');
        $post = DB::table('ra_social_posts')->value('id');
        $this->artisan('ra:marketing-run')->assertSuccessful();
        $this->assertSame([], FakeSocialPublisher::$published, 'nothing posts before approval');
        $this->post("/pos/marketing/posts/$post/decide", ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($this->owner)->post("/pos/marketing/posts/$post/decide", ['decision' => 'approve'])->assertRedirect();
        $this->artisan('ra:marketing-run')->assertSuccessful();
        $this->assertSame(['facebook', 'instagram'], array_column(FakeSocialPublisher::$published, 'platform'));
        $media = FakeSocialPublisher::$published[0]['mediaUrl'];
        $this->assertStringContainsString('/pos/c/marketing/media/'.$design, $media);
        $this->assertSame('done', DB::table('ra_social_posts')->value('status'));
        $gbp = DB::table('ra_gbp_posts')->first();
        $this->assertSame(['approved', 'queued', 'Free battery checks this week', $this->branch], [$gbp->status, $gbp->google_state, $gbp->body, (int) $gbp->ra_branch_id]);

        auth()->logout();
        $this->get(parse_url($media, PHP_URL_PATH).'?'.parse_url($media, PHP_URL_QUERY))->assertOk();
        $this->get('/pos/c/marketing/media/'.$design)->assertForbidden();
        $this->artisan('ra:marketing-run')->assertSuccessful();
        $this->assertCount(2, FakeSocialPublisher::$published, 'never posts twice');
    }

    public function test_one_failed_channel_marks_the_post_partly_posted(): void
    {
        $this->on();
        $this->connect($this->owner, 'facebook');
        FakeSocialPublisher::$fail = 'facebook';
        $this->actingAs($this->owner)->post('/pos/marketing/posts', ['caption' => 'Open late Friday', 'targets' => ['facebook', 'gbp'], 'branch_id' => $this->branch]);
        $post = DB::table('ra_social_posts')->value('id');
        $this->post("/pos/marketing/posts/$post/decide", ['decision' => 'approve']);
        RaMarketing::publishDue();
        $this->assertSame('partly', DB::table('ra_social_posts')->value('status'));
        $this->assertSame('Simulated facebook failure', DB::table('ra_social_post_targets')->where('platform', 'facebook')->value('error'));
    }

    public function test_scheduled_post_waits_for_its_time(): void
    {
        $this->on();
        $this->connect($this->owner, 'facebook');
        $this->actingAs($this->owner)->post('/pos/marketing/posts', ['caption' => 'Boxing Day hours', 'targets' => ['facebook'], 'publish_after' => '2026-12-20 09:00'])->assertRedirect();
        $this->post('/pos/marketing/posts/'.DB::table('ra_social_posts')->value('id').'/decide', ['decision' => 'approve']);
        RaMarketing::publishDue();
        $this->assertSame([], FakeSocialPublisher::$published);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:01:00', 'Europe/London'));
        RaMarketing::publishDue();
        $this->assertCount(1, FakeSocialPublisher::$published);
    }

    public function test_meta_publisher_posts_instagram_in_two_steps(): void
    {
        Http::fake(['graph.facebook.com/v21.0/17841400000000000/media' => Http::response(['id' => 'container-1']),
            'graph.facebook.com/v21.0/17841400000000000/media_publish' => Http::response(['id' => 'ig-post-9'])]);
        $pub = new MetaPublisher(['meta_graph_version' => 'v21.0', 'meta_app_id' => 'a', 'meta_app_secret' => 'b']);
        $conn = (object) ['account_id' => '17841400000000000', 'token_encrypted' => Crypt::encryptString('page-token')];
        $r = $pub->publish('instagram', $conn, 'Hello', 'https://staging.example.test/pos/c/marketing/media/1?signature=x', 'image');
        $this->assertSame(['ok' => true, 'id' => 'ig-post-9', 'error' => null], $r);
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/media') && $req['image_url'] === 'https://staging.example.test/pos/c/marketing/media/1?signature=x');
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/media_publish') && $req['creation_id'] === 'container-1');
    }

    public function test_claude_banners_are_cleaned_before_storing(): void
    {
        $dirty = 'Here: <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" onload="alert(1)"><script>alert(2)</script>'
            .'<a href="https://evil.test"><rect width="10" height="10"/></a><image href="https://evil.test/x.png"/><text fill="url(https://evil.test)">Hi</text></svg> done';
        $clean = SvgSanitizer::clean($dirty);
        foreach (['onload', '<script', 'evil.test', '<image', '<a '] as $bad) $this->assertStringNotContainsString($bad, $clean);
        $this->assertStringContainsString('<text', $clean);
        Http::fake(['api.anthropic.com/*' => Http::response(['id' => 'msg_1', 'content' => [['type' => 'text', 'text' => $dirty]]])]);
        $r = (new AnthropicBannerProvider(['anthropic_key' => 'k', 'anthropic_model' => 'claude-sonnet-5-5']))
            ->start((object) ['id' => 1, 'size' => '1080x1080', 'headline' => 'Hi', 'prompt' => 'Test']);
        $this->assertSame('done', $r['status']);
        $this->assertStringNotContainsString('script', $r['bytes']);
        Http::assertSent(fn ($req) => $req->hasHeader('x-api-key', 'k') && $req['model'] === 'claude-sonnet-5-5');
    }

    public function test_nav_link_shows_only_when_switched_on(): void
    {
        $this->actingAs($this->owner)->get('/pos/sales')->assertDontSee('Marketing Studio');
        $this->on();
        $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()->assertSee('Marketing Studio')->assertSee('Connect Google Ads');
    }

    public function test_design_asks_to_confirm_shop_details_and_consent_for_outside_services(): void
    {
        $this->on();
        $this->product();
        $this->actingAs($this->admin)->post('/admin/marketing/products', ['key' => 'banner-openai', 'name' => 'Photo banner', 'kind' => 'banner', 'provider' => 'openai',
            'size' => '1080x1080', 'cost' => 4, 'price' => 10, 'active' => 1])->assertRedirect();
        $this->topUp(50);
        $this->actingAs($this->manager)->get('/pos/marketing/designs')->assertOk()->assertSee('Your public shop details')->assertSee('OpenAI images');
        $this->actingAs($this->manager)->post('/pos/marketing/designs', ['product' => 'banner-square', 'prompt' => 'Spring offer'])->assertSessionHasErrors('details_ok');
        $this->actingAs($this->manager)->post('/pos/marketing/designs', ['details_ok' => 1, 'product' => 'banner-openai', 'prompt' => 'Spring offer'])->assertSessionHasErrors('plugin_consent');
        $this->assertSame(0, DB::table('ra_design_jobs')->count());
        $this->actingAs($this->manager)->post('/pos/marketing/designs', ['details_ok' => 1, 'plugin_consent' => 1, 'product' => 'banner-openai', 'prompt' => 'Spring offer'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_design_jobs')->count());
    }

    public function test_sample_social_posts_show_until_a_page_is_connected(): void
    {
        $this->on();
        $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()
            ->assertSee('What your social posts could look like')->assertSee('Google Business Profile')->assertSee('Nothing here is posted');
        $this->connect($this->owner, 'facebook');
        $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()->assertDontSee('What your social posts could look like');
    }

    public function test_business_listings_are_off_until_switched_on_and_only_the_owner_saves(): void
    {
        $this->on();
        $this->actingAs($this->owner)->get('/pos/marketing/listings')->assertNotFound();
        config(['ra_marketing.listings.enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/marketing/listings')->assertOk()
            ->assertSee('people in Bolton look for')->assertSee('Apple Business Connect')->assertSee('Bing Places')
            ->assertSee('Trustpilot')->assertSee('ThreeBestRated')->assertSee('directory for Bolton');
        $this->actingAs($this->owner)->post('/pos/marketing/listings', ['directory' => 'bing', 'status' => 'live', 'listing_url' => 'https://www.bing.com/maps?q=promo'])
            ->assertRedirect(route('ra.marketing.listings'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ra_business_listings', ['ra_shop_id' => $this->shop, 'directory' => 'bing', 'status' => 'live']);
        $this->actingAs($this->owner)->post('/pos/marketing/listings', ['directory' => 'bing', 'status' => 'live', 'listing_url' => 'javascript:alert(1)'])->assertSessionHasErrors('listing_url');
        $this->actingAs($this->owner)->post('/pos/marketing/listings', ['directory' => 'myspace', 'status' => 'live'])->assertSessionHasErrors('directory');
        $this->actingAs($this->manager)->get('/pos/marketing/listings')->assertOk()->assertSee('Live')->assertDontSee('Save</button>', false);
        $this->actingAs($this->manager)->post('/pos/marketing/listings', ['directory' => 'yell', 'status' => 'live'])->assertForbidden();
    }

    public function test_business_listings_use_your_area_when_no_town_is_set(): void
    {
        $this->on();
        config(['ra_marketing.listings.enabled' => true]);
        DB::table('ra_branches')->where('id', $this->branch)->update(['city' => null]);
        $this->actingAs($this->owner)->get('/pos/marketing/listings')->assertOk()->assertSee('people in your area look for');
    }

    public function test_control_my_budget_saves_the_daily_amount_and_zero_stops_ads(): void
    {
        $this->on();
        $page = $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()->assertSee('Control my budget')
            ->assertSee('Enter the daily budget you want to spend on Google. Setting the budget to zero stops all your ads.');
        $this->assertStringContainsString('name="daily_budget"', $page->getContent());
        $this->actingAs($this->manager)->get('/pos/marketing')->assertOk()->assertDontSee('Control my budget');
        $this->actingAs($this->manager)->post('/pos/marketing/ads/budget', ['daily_budget' => '10'])->assertForbidden();

        $this->actingAs($this->owner)->from('/pos/marketing')->post('/pos/marketing/ads/budget', ['daily_budget' => '-1'])->assertSessionHasErrors('daily_budget');
        $this->actingAs($this->owner)->from('/pos/marketing')->post('/pos/marketing/ads/budget', ['daily_budget' => 'ten'])->assertSessionHasErrors('daily_budget');
        $this->actingAs($this->owner)->post('/pos/marketing/ads/budget', ['daily_budget' => '12.50'])->assertRedirect('/pos/marketing')->assertSessionHas('message', 'Daily budget saved: £12.50 a day.');
        $this->assertSame(1250, (int) DB::table('ra_marketing_ad_budgets')->where('ra_shop_id', $this->shop)->value('daily_pence'));
        $this->actingAs($this->owner)->post('/pos/marketing/ads/budget', ['daily_budget' => '0'])->assertSessionHas('message', fn ($m) => str_contains($m, 'stopped'));
        $this->assertSame(1, DB::table('ra_marketing_ad_budgets')->count());
        $this->assertSame(0, (int) DB::table('ra_marketing_ad_budgets')->value('daily_pence'));
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'marketing.ads_budget_set')->count());
        $this->actingAs($this->owner)->get('/pos/marketing')->assertSee('(ads stopped)');

        config(['ra_marketing.google_ads.enabled' => false]);
        $this->actingAs($this->owner)->post('/pos/marketing/ads/budget', ['daily_budget' => '5'])->assertNotFound();
    }
}
