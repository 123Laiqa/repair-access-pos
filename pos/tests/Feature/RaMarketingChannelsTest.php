<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Marketing\{FakeGoogleAdsClient, GoogleAdsApiClient};
use App\Services\Marketing\Screens\{ChannelData, ChannelPages, Screens};
use App\Services\RaMarketing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Http};
use Tests\TestCase;

/** Every shop, person and figure here is made up. */
class RaMarketingChannelsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'Europe/London'));
        config(['ra_marketing.screens' => 'all', 'ra_marketing.enabled' => true, 'ra_marketing.google_ads.enabled' => true, 'ra_marketing.google_ads.provider' => 'fake', 'ra_marketing.social.enabled' => true]);
        [$this->shop, $this->branch, $this->owner] = $this->shop('one'); Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        FakeGoogleAdsClient::$detail = null; FakeGoogleAdsClient::$calls = [];
        parent::tearDown();
    }

    private function shop(string $k): array
    {
        $n = ['created_at' => now(), 'updated_at' => now()];
        $s = DB::table('ra_shops')->insertGetId(['name' => "Shop $k", 'slug' => "shop-$k", 'contact_email' => "$k@example.test", 'status' => 'approved'] + $n);
        $b = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => 'Main', 'city' => 'Sampleton', 'is_active' => 1] + $n);
        return [$s, $b, $this->user('owner', $s, $b)];
    }

    private function user(string $role, int $s, int $b): User
    {
        $u = User::query()->forceCreate(['name' => $role, 'email' => "$role$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $s, 'ra_branch_id' => $b, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function google(): void
    {
        config(['ra_gbp.api_enabled' => true, 'ra_gbp.client_id' => 'x', 'ra_gbp.client_secret' => 'y']); $n = ['created_at' => now(), 'updated_at' => now()];
        DB::table('ra_gbp_connections')->insert(['ra_shop_id' => $this->shop, 'refresh_token' => Crypt::encryptString('r'), 'access_token' => Crypt::encryptString('a'), 'access_expires_at' => now()->addHour(), 'status' => 'active', 'connected_by' => $this->owner->id] + $n);
        DB::table('ra_gbp_profiles')->updateOrInsert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch], ['google_location' => 'locations/11', 'google_account' => 'accounts/22'] + $n);
    }

    public function test_every_channel_opens_and_says_what_it_does_not_know(): void
    {
        foreach (array_keys(Screens::CHANNELS) as $k) $this->actingAs($this->owner)->get("/pos/marketing/channel/$k")->assertOk()->assertSee(Screens::CHANNELS[$k][0]);
        $this->get('/pos/marketing/channel/google_ads')->assertSee('Not connected')->assertSee('–'); $this->get('/pos/marketing/channel/seo')->assertSee('Not on sale yet'); $this->get('/pos/marketing/channel/made_up')->assertNotFound();
        $manager = $this->user('manager', $this->shop, $this->branch); $this->actingAs($manager)->get('/pos/marketing/channel/google_ads')->assertOk()->assertDontSee('Control my budget');
        $this->actingAs($this->user('cashier', $this->shop, $this->branch))->get('/pos/marketing/channel/google_ads')->assertForbidden();
        config(['ra_marketing.screens' => '0']); $this->actingAs($this->owner)->get('/pos/marketing/channel/google_ads')->assertNotFound();
    }

    public function test_google_ads_shows_towns_hours_and_kinds_and_keeps_calls_for_staff(): void
    {
        DB::table('ra_marketing_connections')->insert(['ra_shop_id' => $this->shop, 'platform' => 'google_ads', 'provider' => 'fake', 'account_id' => '1234567890', 'account_name' => 'T', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        FakeGoogleAdsClient::$calls = [['id' => 'customers/1/callViews/9', 'at' => CarbonImmutable::parse('2026-12-15 11:00:00'), 'seconds' => 65]];
        $this->assertSame([1, 0], RaMarketing::syncAds($this->shop)); RaMarketing::syncAds($this->shop);
        $this->assertSame(1, DB::table('ra_marketing_contacts')->where('ra_shop_id', $this->shop)->where('kind', 'call')->count()); // read twice, kept once
        $this->actingAs($this->owner)->get('/pos/marketing/channel/google_ads')->assertOk()->assertSee('Sampleton')->assertSee('Busiest time: Saturday, 12 PM to 2 PM')->assertSee('1m 05s')->assertSee('Waiting for your staff');
        // Google refused one part: that part is blank, never zero.
        Cache::flush(); FakeGoogleAdsClient::$detail = ['hours' => null, 'devices' => null, 'types' => null, 'towns' => null];
        $d = ChannelPages::build($this->owner, 'google_ads', [$this->branch], '2026-11-17', '2026-12-16'); $this->assertSame('–', collect($d['figs'])->firstWhere(0, 'Calls')[1]); $this->assertCount(2, $d['later']);
        [$s2, $b2, $two] = $this->shop('two'); $this->actingAs($two)->get('/pos/marketing/channel/google_ads')->assertOk()->assertDontSee('1m 05s')->assertDontSee('Busiest time');
    }

    public function test_googles_own_answers_are_read_the_right_way(): void
    {
        $c = (object) ['id' => 1, 'account_id' => '1234567890', 'token_encrypted' => Crypt::encryptString('t'), 'token_expires_at' => now()->addHour(), 'refresh_encrypted' => null];
        Http::fake(function ($r) {
            $q = (string) ($r->data()['query'] ?? ''); $row = fn ($seg, $n) => ['segments' => $seg, 'metrics' => ['clicks' => (string) $n]];
            return match (true) {
                str_contains($q, 'segments.hour') => Http::response([['results' => [$row(['dayOfWeek' => 'MONDAY', 'hour' => 9], 3), $row(['dayOfWeek' => 'MONDAY', 'hour' => 9], 2)]]]),
                str_contains($q, 'segments.device') => Http::response(['error' => ['message' => 'no']], 400),
                str_contains($q, 'click_type') => Http::response([['results' => [$row(['clickType' => 'CALLS'], 4)]]]),
                str_contains($q, 'geo_target_constant') => Http::response([['results' => [['geoTargetConstant' => ['resourceName' => 'geoTargetConstants/5', 'name' => 'Sampleton']]]]]),
                str_contains($q, 'geo_target_city') => Http::response([['results' => [$row(['geoTargetCity' => 'geoTargetConstants/5'], 7), $row([], 1)]]]),
                str_contains($q, 'call_view') => Http::response([['results' => [['callView' => ['resourceName' => 'customers/1/callViews/2', 'startCallDateTime' => '2026-07-01 10:00:00', 'callDurationSeconds' => '90'], 'customer' => ['timeZone' => 'Europe/London']]]]]),
                default => Http::response([], 500),
            };
        });
        $api = new GoogleAdsApiClient(['api_version' => 'v25']);
        $this->assertSame(['hours' => ['MONDAY:9' => 5], 'devices' => null, 'types' => ['CALLS' => 4], 'towns' => ['Sampleton' => 7, 'Other places' => 1]], $api->detail($c, '2026-12-01', '2026-12-16'));
        $call = $api->calls($c, '2026-07-01')[0]; $this->assertSame(['2026-07-01 09:00:00', 90], [$call['at']->toDateTimeString(), $call['seconds']]); // UK summer time saved as UTC
    }

    public function test_google_profile_results_reviews_and_an_answer_only_the_owner_can_post(): void
    {
        $this->google(); $sent = [];
        Http::fake(function ($r) use (&$sent) {
            if ($r->method() === 'PUT') { $sent[] = [$r->url(), $r->data()]; return Http::response(['comment' => 'x']); }
            if (str_contains($r->url(), 'fetchMultiDaily')) return Http::response(['multiDailyMetricTimeSeries' => [['dailyMetricTimeSeries' => [['dailyMetric' => 'BUSINESS_IMPRESSIONS_MOBILE_SEARCH', 'timeSeries' => ['datedValues' => [['date' => ['year' => 2026, 'month' => 12, 'day' => 14], 'value' => '71'], ['date' => ['year' => 2026, 'month' => 12, 'day' => 15]]]]], ['dailyMetric' => 'CALL_CLICKS', 'timeSeries' => ['datedValues' => [['date' => ['year' => 2026, 'month' => 12, 'day' => 14], 'value' => '22']]]]]]]]);
            if (str_contains($r->url(), 'searchkeywords')) return Http::response(['searchKeywordsCounts' => [['searchKeyword' => 'phone repair near me', 'insightsValue' => ['value' => '58']], ['searchKeyword' => 'rare words', 'insightsValue' => ['threshold' => '15']]]]);
            return Http::response(['averageRating' => 4.7, 'totalReviewCount' => 86, 'reviews' => [['reviewId' => 'AbC-12_x', 'reviewer' => ['displayName' => 'Priya Sample'], 'starRating' => 'TWO', 'comment' => 'Waited <b>three</b> days', 'createTime' => '2026-12-14T10:00:00Z'], ['reviewId' => 'Done-0001', 'reviewer' => ['displayName' => 'Mark'], 'starRating' => 'FIVE', 'reviewReply' => ['comment' => 'Thanks']]]]);
        });
        $this->actingAs($this->owner)->get('/pos/marketing/channel/google_profile')->assertOk()->assertSee('phone repair near me')->assertDontSee('rare words')->assertSee('Waited <b>three</b> days')->assertSee('Sorry about that, Priya')->assertDontSee('Mark, 5 stars')->assertSee('4.7');
        $d = ChannelPages::build($this->owner, 'google_profile', [$this->branch], '2026-11-17', '2026-12-16'); $this->assertSame(['71', '22'], [$d['figs'][0][1], $d['figs'][1][1]]);
        $this->assertSame([], $sent); $a = ['branch' => $this->branch, 'review' => 'AbC-12_x', 'text' => 'Sorry, please call us.'];
        $this->actingAs($this->user('manager', $this->shop, $this->branch))->post('/pos/marketing/review-answer', $a)->assertForbidden();
        [, , $two] = $this->shop('two'); $this->actingAs($two)->post('/pos/marketing/review-answer', $a)->assertNotFound(); $this->assertSame([], $sent);
        $this->actingAs($this->owner)->post('/pos/marketing/review-answer', ['review' => 'Not-there-1'] + $a)->assertNotFound();
        $this->post('/pos/marketing/review-answer', $a)->assertRedirect()->assertSessionHas('message', 'Your answer is on Google.');
        $this->assertSame([['https://mybusiness.googleapis.com/v4/accounts/22/locations/11/reviews/AbC-12_x/reply', ['comment' => 'Sorry, please call us.']]], $sent);
    }

    public function test_a_closed_channel_is_blank_and_not_asked_again_at_once(): void
    {
        $this->google(); $n = 0; Http::fake(function () use (&$n) { $n++; return Http::response(['error' => ['message' => 'off']], 403); });
        $this->assertNull(ChannelData::profile($this->shop, [$this->branch], '2026-12-01', '2026-12-16')); ChannelData::profile($this->shop, [$this->branch], '2026-12-01', '2026-12-16'); $this->assertSame(1, $n);
        $this->actingAs($this->owner)->get('/pos/marketing/channel/google_profile')->assertOk()->assertSee('Not here yet');
    }

    public function test_the_shop_keeps_its_own_groups(): void
    {
        $add = fn ($url, $kind = 'group') => $this->post('/pos/marketing/places', ['kind' => $kind, 'name' => 'Sampleton buy and sell', 'url' => $url, 'note' => 'Fridays']);
        $this->actingAs($this->owner); foreach (['https://facebook.com.bad.example/groups/1', 'javascript:alert(1)', 'https://x@facebook.com/groups/1', 'https://facebook.com/', 'https://instagram.com/shop'] as $bad) $add($bad)->assertSessionHasErrors('url');
        $add('facebook.com/groups/123/?ref=share')->assertSessionHasNoErrors(); $add('https://m.facebook.com/groups/123')->assertSessionHasNoErrors(); $add('https://www.instagram.com/cafe', 'follow')->assertSessionHasNoErrors();
        $this->assertSame(['https://www.facebook.com/groups/123', 'https://www.instagram.com/cafe'], DB::table('ra_marketing_places')->orderBy('id')->pluck('url')->all());
        $id = DB::table('ra_marketing_places')->where('kind', 'group')->value('id'); $this->get('/pos/marketing/channel/facebook')->assertOk()->assertSee('Sampleton buy and sell')->assertSee('Copy and open');
        $this->postJson("/pos/marketing/places/$id", ['say' => 'opened'])->assertOk(); $this->assertNotNull(DB::table('ra_marketing_places')->where('id', $id)->value('last_at'));
        [, , $two] = $this->shop('two'); $this->actingAs($two)->post("/pos/marketing/places/$id", ['say' => 'remove'])->assertNotFound();
        $this->actingAs($this->owner)->post("/pos/marketing/places/$id", ['say' => 'remove'])->assertRedirect(); $this->assertFalse(DB::table('ra_marketing_places')->where('id', $id)->exists());
    }
}
