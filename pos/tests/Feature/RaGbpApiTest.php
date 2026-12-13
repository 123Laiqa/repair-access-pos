<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaGbpApi;
use App\Services\RaGbpSync;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** SEO part B. Google is faked throughout; stray HTTP requests fail the test. */
class RaGbpApiTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $other;
    private int $branch;
    private int $branch2;
    private User $owner;
    private User $manager;
    private User $cashier;
    private User $rival;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Api Phones', 'slug' => 'api-phones', 'contact_email' => 'a@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Rival Phones', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'address' => '1 High Street', 'city' => 'Burnley',
            'postcode' => 'BB11 1AA', 'is_active' => 1] + $now);
        $this->branch2 = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market', 'city' => 'Nelson', 'is_active' => 1] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->other, 'name' => 'Rival', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'owner@api.test', $this->shop);
        $this->manager = $mk('manager', 'manager@api.test', $this->shop);
        $this->cashier = $mk('cashier', 'cashier@api.test', $this->shop);
        $this->rival = $mk('owner', 'owner@rival.test', $this->other);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->manager->id] + $now);
    }

    private function enable(): void
    {
        config(['ra_gbp.api_enabled' => true, 'ra_gbp.client_id' => 'test-client.apps.example', 'ra_gbp.client_secret' => 'test-secret',
            'ra_gbp.redirect_uri' => 'https://pos.example.test/pos/seo/google/oauth/callback']);
    }

    private function connectDirect(int $shop = 0): void
    {
        DB::table('ra_gbp_connections')->insert(['ra_shop_id' => $shop ?: $this->shop, 'refresh_token' => Crypt::encryptString('refresh-1'),
            'access_token' => Crypt::encryptString('access-1'), 'access_expires_at' => now()->addHour(), 'status' => 'active',
            'connected_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function link(int $branch, string $location = 'locations/111'): void
    {
        DB::table('ra_gbp_profiles')->updateOrInsert(['ra_branch_id' => $branch], ['ra_shop_id' => $this->shop, 'google_location' => $location,
            'google_account' => 'accounts/9', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fakeLocations(): void
    {
        Http::fake([
            'mybusinessaccountmanagement.googleapis.com/*' => Http::response(['accounts' => [['name' => 'accounts/9', 'accountName' => 'Api Phones']]]),
            'mybusinessbusinessinformation.googleapis.com/v1/accounts/9/locations*' => Http::response(['locations' => [
                ['name' => 'locations/111', 'title' => 'Api Phones High Street', 'storefrontAddress' => ['addressLines' => ['1 High Street'], 'locality' => 'Burnley', 'postalCode' => 'BB11 1AA']],
                ['name' => 'locations/222', 'title' => 'Api Phones Market'],
                ['name' => '../../evil', 'title' => 'Bad name'],
            ]]),
        ]);
    }

    public function test_switched_off_by_default_and_every_route_is_404(): void
    {
        $this->assertFalse(RaGbpApi::enabled());
        $this->actingAs($this->owner)->get('/pos/seo/google?branch='.$this->branch)->assertOk()->assertSee('copy approved details into your Google profile by hand')
            ->assertDontSee('Connect Google Business Profile');
        $this->get('/pos/seo/google/connect')->assertNotFound();
        $this->get('/pos/seo/google/oauth/callback?code=x&state=y')->assertNotFound();
        $this->post('/pos/seo/google/send', ['branch_id' => $this->branch])->assertNotFound();
        $this->post('/pos/seo/google/link', ['branch_id' => $this->branch, 'location' => 'locations/1'])->assertNotFound();
        $this->post('/pos/seo/google/disconnect')->assertNotFound();
        // Switch on without client credentials still counts as off.
        config(['ra_gbp.api_enabled' => true]);
        $this->assertFalse(RaGbpApi::enabled());
        Http::assertNothingSent();
    }

    public function test_owner_connects_with_state_check_and_tokens_are_encrypted(): void
    {
        $this->enable();
        $r = $this->actingAs($this->owner)->get('/pos/seo/google/connect')->assertRedirect();
        $url = $r->headers->get('Location');
        $this->assertStringStartsWith(RaGbpApi::AUTH_URL.'?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame('https://www.googleapis.com/auth/business.manage', $q['scope']);
        $this->assertSame('https://pos.example.test/pos/seo/google/oauth/callback', $q['redirect_uri']);

        Http::fake([RaGbpApi::TOKEN_URL => Http::response(['access_token' => 'acc-xyz', 'refresh_token' => 'ref-xyz', 'expires_in' => 3599])]);
        // Wrong state: rejected, no token call, and the saved state is used up.
        $this->get('/pos/seo/google/oauth/callback?code=abc&state=wrong')->assertRedirect()->assertSessionHas('message', fn ($m) => str_contains($m, 'did not match'));
        $this->get('/pos/seo/google/oauth/callback?code=abc&state='.$q['state'])->assertSessionHas('message', fn ($m) => str_contains($m, 'did not match'));
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('ra_gbp_connections')->count());

        $r = $this->get('/pos/seo/google/connect');
        parse_str(parse_url($r->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get('/pos/seo/google/oauth/callback?code=abc&state='.$q['state'])->assertSessionHas('message', fn ($m) => str_starts_with($m, 'Connected to Google'));
        Http::assertSent(fn (HttpRequest $req) => $req->url() === RaGbpApi::TOKEN_URL && $req['code'] === 'abc' && $req['grant_type'] === 'authorization_code');
        $c = DB::table('ra_gbp_connections')->where('ra_shop_id', $this->shop)->first();
        $this->assertNotSame('ref-xyz', $c->refresh_token);
        $this->assertSame('ref-xyz', Crypt::decryptString($c->refresh_token));
        $this->assertTrue(RaGbpApi::connected($this->shop));
        $this->get('/pos/seo/google?branch='.$this->branch)->assertSee('Connected to Google.')->assertSee('Link Google location');
    }

    public function test_cancelled_or_expired_sign_in_stores_nothing(): void
    {
        $this->enable();
        Http::fake();
        $r = $this->actingAs($this->owner)->get('/pos/seo/google/connect');
        parse_str(parse_url($r->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get('/pos/seo/google/oauth/callback?error=access_denied&state='.$q['state'])->assertSessionHas('message', 'Google connection cancelled.');
        $r = $this->get('/pos/seo/google/connect');
        parse_str(parse_url($r->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->withSession(['ra_gbp_oauth' => ['state' => $q['state'], 'shop' => $this->shop, 'user' => $this->owner->id, 'at' => time() - 601]]);
        $this->get('/pos/seo/google/oauth/callback?code=abc&state='.$q['state'])->assertSessionHas('message', fn ($m) => str_contains($m, 'expired'));
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('ra_gbp_connections')->count());
    }

    public function test_only_the_owner_can_use_the_connection(): void
    {
        $this->enable();
        $this->connectDirect();
        foreach ([$this->manager, $this->cashier] as $u) {
            $this->actingAs($u)->get('/pos/seo/google/connect')->assertForbidden();
            $this->post('/pos/seo/google/send', ['branch_id' => $this->branch])->assertForbidden();
            $this->post('/pos/seo/google/disconnect')->assertForbidden();
            $this->get('/pos/seo/google/locations?branch='.$this->branch)->assertForbidden();
        }
        $this->actingAs($this->manager)->get('/pos/seo/google?branch='.$this->branch)->assertOk()->assertDontSee('Send to Google</button>', false);
        // Another shop's owner cannot reach this shop's branch, and has no connection of their own.
        $this->actingAs($this->rival)->post('/pos/seo/google/send', ['branch_id' => $this->branch])->assertForbidden();
        $this->post('/pos/seo/google/link', ['branch_id' => $this->branch, 'location' => 'locations/111'])->assertForbidden();
        $this->assertFalse(RaGbpApi::connected($this->other));
        Http::assertNothingSent();
    }

    public function test_link_only_accepts_locations_the_account_manages(): void
    {
        $this->enable();
        $this->connectDirect();
        $this->fakeLocations();
        $this->actingAs($this->owner)->get('/pos/seo/google/locations?branch='.$this->branch)->assertOk()
            ->assertSee('Api Phones High Street')->assertSee('1 High Street, Burnley, BB11 1AA')->assertDontSee('Bad name');
        $this->post('/pos/seo/google/link', ['branch_id' => $this->branch, 'location' => 'locations/999'])->assertStatus(422);
        $this->post('/pos/seo/google/link', ['branch_id' => $this->branch, 'location' => '../../evil'])->assertSessionHasErrors('location');
        $this->post('/pos/seo/google/link', ['branch_id' => $this->branch, 'location' => 'locations/111'])->assertSessionHas('message', fn ($m) => str_contains($m, 'linked'));
        $this->assertSame('locations/111', DB::table('ra_gbp_profiles')->where('ra_branch_id', $this->branch)->value('google_location'));
        $this->assertSame('accounts/9', DB::table('ra_gbp_profiles')->where('ra_branch_id', $this->branch)->value('google_account'));
        $this->post('/pos/seo/google/link', ['branch_id' => $this->branch2, 'location' => 'locations/111'])->assertSessionHas('message', fn ($m) => str_contains($m, 'already linked'));
        $this->assertNull(DB::table('ra_gbp_profiles')->where('ra_branch_id', $this->branch2)->value('google_location'));
        $this->post('/pos/seo/google/link', ['branch_id' => $this->branch, 'location' => ''])->assertSessionHas('message', 'Branch unlinked from Google.');
        $this->assertNull(DB::table('ra_gbp_profiles')->where('ra_branch_id', $this->branch)->value('google_location'));
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Bearer access-1'));
    }

    public function test_send_patches_only_approved_fields_with_an_update_mask(): void
    {
        $this->enable();
        $this->connectDirect();
        $this->link($this->branch);
        $this->actingAs($this->owner)->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'primary_category' => 'Mobile phone repair shop',
            'extra_categories' => ['Mobile phone shop'], 'description' => 'Phone repairs in Burnley.', 'booking_url' => 'https://www.api.example/book'])->assertRedirect();
        // A manager's change still waiting for the owner is not sent.
        $this->actingAs($this->manager)->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'website_url' => 'https://manager.example/']);
        $this->actingAs($this->owner)->post('/pos/seo/google/hours', ['branch_id' => $this->branch, 'day' => now('Europe/London')->addDays(5)->toDateString(), 'closed' => 1]);
        $this->assertSame(['changes' => 2, 'posts' => 0], RaGbpSync::pending($this->shop, $this->branch));

        Http::fake(['mybusinessbusinessinformation.googleapis.com/v1/locations/111*' => Http::response(['name' => 'locations/111'])]);
        $this->post('/pos/seo/google/send', ['branch_id' => $this->branch])->assertSessionHas('message', fn ($m) => str_starts_with($m, 'Sent to Google: 2.'));
        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $mask = explode(',', $q['updateMask']);
            sort($mask);
            return $r->method() === 'PATCH' && $mask === ['categories', 'profile.description', 'specialHours']
                && $r['categories']['primaryCategory']['name'] === 'categories/gcid:mobile_phone_repair_shop'
                && $r['categories']['additionalCategories'] === [['name' => 'categories/gcid:cell_phone_store']]
                && $r['profile']['description'] === 'Phone repairs in Burnley.'
                && count($r['specialHours']['specialHourPeriods']) === 1 && $r['specialHours']['specialHourPeriods'][0]['closed'] === true
                && !isset($r['websiteUri']) && !str_contains(json_encode($r->data()), 'book');
        });
        $this->assertSame(['sent', 'sent'], DB::table('ra_gbp_changes')->where('status', 'approved')->orderBy('id')->pluck('google_state')->all());
        $this->assertSame('not_connected', DB::table('ra_gbp_changes')->where('status', 'pending')->value('google_state'));
        // Nothing new: the button is disabled and a repeat send makes no call.
        $this->post('/pos/seo/google/send', ['branch_id' => $this->branch]);
        Http::assertSentCount(1);
    }

    public function test_manual_only_changes_are_marked_without_a_call(): void
    {
        $this->enable();
        $this->connectDirect();
        $this->link($this->branch);
        $this->actingAs($this->owner)->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'attributes' => ['card_payments'], 'booking_url' => 'https://x.example/b']);
        Http::fake();
        $this->post('/pos/seo/google/send', ['branch_id' => $this->branch])->assertSessionHas('message', fn ($m) => str_contains($m, 'To copy by hand: 1.'));
        Http::assertNothingSent();
        $this->assertSame('manual', DB::table('ra_gbp_changes')->value('google_state'));
    }

    public function test_google_error_marks_failed_and_retry_sends_again(): void
    {
        $this->enable();
        $this->connectDirect();
        $this->link($this->branch);
        $this->actingAs($this->owner)->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'website_url' => 'https://www.api.example/']);
        Http::fakeSequence('mybusinessbusinessinformation.googleapis.com/*')
            ->push(['error' => ['code' => 400, 'message' => 'Request contains an invalid argument.']], 400)
            ->push(['name' => 'locations/111'], 200);
        $this->post('/pos/seo/google/send', ['branch_id' => $this->branch])->assertSessionHas('message', fn ($m) => str_contains($m, 'Failed: 1.') && str_contains($m, 'invalid argument'));
        $c = DB::table('ra_gbp_changes')->first();
        $this->assertSame('failed', $c->google_state);
        $this->assertStringContainsString('Google said 400', $c->google_error);
        $this->get('/pos/seo/google?branch='.$this->branch)->assertSee('invalid argument');
        $this->post('/pos/seo/google/send', ['branch_id' => $this->branch]);
        $c = DB::table('ra_gbp_changes')->first();
        $this->assertSame('sent', $c->google_state);
        $this->assertNull($c->google_error);
        $this->assertNotNull($c->google_sent_at);
    }

    public function test_unlinked_branch_sends_nothing(): void
    {
        $this->enable();
        $this->connectDirect();
        $this->actingAs($this->owner)->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'website_url' => 'https://www.api.example/']);
        Http::fake();
        $this->post('/pos/seo/google/send', ['branch_id' => $this->branch])->assertSessionHas('message', fn ($m) => str_contains($m, 'Link this branch'));
        Http::assertNothingSent();
        $this->assertSame('not_connected', DB::table('ra_gbp_changes')->value('google_state'));
    }

    public function test_expired_access_token_is_refreshed_and_revoked_grant_disconnects(): void
    {
        $this->enable();
        $this->connectDirect();
        DB::table('ra_gbp_connections')->update(['access_expires_at' => now()->subMinute()]);
        Http::fake([RaGbpApi::TOKEN_URL => Http::sequence()->push(['access_token' => 'access-2', 'expires_in' => 3600])->push(['error' => 'invalid_grant'], 400)]);
        $this->assertSame('access-2', RaGbpApi::accessToken($this->shop));
        $this->assertSame('access-2', RaGbpApi::accessToken($this->shop)); // cached, no second refresh
        Http::assertSentCount(1);

        DB::table('ra_gbp_connections')->update(['access_expires_at' => now()->subMinute()]);
        $error = null;
        try {
            RaGbpApi::accessToken($this->shop);
        } catch (\RuntimeException $e) {
            $error = $e->getMessage();
        }
        $this->assertStringContainsString('Connect again', (string) $error);
        $this->assertSame('revoked', DB::table('ra_gbp_connections')->value('status'));
        $this->assertFalse(RaGbpApi::connected($this->shop));
        $this->actingAs($this->owner)->get('/pos/seo/google?branch='.$this->branch)->assertSee('Google access was removed');
    }

    public function test_posts_are_sent_as_local_posts_and_expired_ones_are_skipped(): void
    {
        $this->enable();
        $this->connectDirect();
        $this->link($this->branch);
        $today = CarbonImmutable::now('Europe/London')->startOfDay();
        $base = ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()];
        DB::table('ra_gbp_posts')->insert($base + ['type' => 'offer', 'title' => '10% off screens', 'body' => 'Ten percent off screen repairs this week.',
            'starts_on' => $today->toDateString(), 'ends_on' => $today->addDays(6)->toDateString(), 'terms' => 'One per customer.']);
        DB::table('ra_gbp_posts')->insert($base + ['type' => 'update', 'body' => 'We are open late on Thursday.', 'cta_type' => 'LEARN_MORE', 'cta_url' => 'https://www.api.example/']);
        DB::table('ra_gbp_posts')->insert($base + ['type' => 'offer', 'title' => 'Old', 'body' => 'Old offer.', 'starts_on' => '2026-01-01', 'ends_on' => $today->subDay()->toDateString()]);
        DB::table('ra_gbp_posts')->insert(['status' => 'pending', 'type' => 'update', 'body' => 'Waiting for owner.'] + $base);
        Http::fake(['mybusiness.googleapis.com/v4/accounts/9/locations/111/localPosts' => Http::sequence()
            ->push(['name' => 'accounts/9/locations/111/localPosts/aaa'])->push(['name' => 'accounts/9/locations/111/localPosts/bbb'])]);

        $this->actingAs($this->owner)->post('/pos/seo/google/send', ['branch_id' => $this->branch])
            ->assertSessionHas('message', fn ($m) => str_contains($m, 'Sent to Google: 2.') && str_contains($m, 'Expired posts skipped: 1.'));
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $r) => $r['topicType'] === 'OFFER' && $r['event']['title'] === '10% off screens'
            && $r['offer'] === ['termsConditions' => 'One per customer.'] && !isset($r['callToAction']) && $r['languageCode'] === 'en-GB');
        Http::assertSent(fn (HttpRequest $r) => $r['topicType'] === 'STANDARD' && $r['callToAction'] === ['actionType' => 'LEARN_MORE', 'url' => 'https://www.api.example/']);
        $this->assertSame(['sent', 'sent', 'expired', 'not_connected'], DB::table('ra_gbp_posts')->orderBy('id')->pluck('google_state')->all());
        $this->assertSame('accounts/9/locations/111/localPosts/aaa', DB::table('ra_gbp_posts')->orderBy('id')->value('google_name'));
    }

    public function test_disconnect_revokes_and_forgets_tokens_and_links(): void
    {
        $this->enable();
        $this->connectDirect();
        $this->link($this->branch);
        Http::fake([RaGbpApi::REVOKE_URL => Http::response([], 200)]);
        $this->actingAs($this->owner)->post('/pos/seo/google/disconnect')->assertSessionHas('message', fn ($m) => str_starts_with($m, 'Disconnected'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === RaGbpApi::REVOKE_URL && $r['token'] === 'refresh-1');
        $this->assertSame(0, DB::table('ra_gbp_connections')->count());
        $this->assertNull(DB::table('ra_gbp_profiles')->where('ra_branch_id', $this->branch)->value('google_location'));
        // Revoke failing at Google still forgets the tokens locally.
        $this->connectDirect();
        Http::fake([RaGbpApi::REVOKE_URL => Http::response([], 500)]);
        $this->post('/pos/seo/google/disconnect');
        $this->assertSame(0, DB::table('ra_gbp_connections')->count());
    }

    public function test_special_hours_and_category_mapping(): void
    {
        $today = CarbonImmutable::parse('2026-12-13');
        DB::table('ra_gbp_special_hours')->insert([
            ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'day' => '2026-12-24', 'closed' => false, 'opens' => '09:00', 'closes' => '13:30'],
            ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'day' => '2026-12-25', 'closed' => true, 'opens' => null, 'closes' => null],
            ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'day' => '2026-12-01', 'closed' => true, 'opens' => null, 'closes' => null],
        ]);
        $this->assertSame([
            ['startDate' => ['year' => 2026, 'month' => 12, 'day' => 24], 'openTime' => ['hours' => 9, 'minutes' => 0], 'endDate' => ['year' => 2026, 'month' => 12, 'day' => 24], 'closeTime' => ['hours' => 13, 'minutes' => 30]],
            ['startDate' => ['year' => 2026, 'month' => 12, 'day' => 25], 'closed' => true],
        ], RaGbpSync::specialPeriods($this->branch, $today));
        foreach (\App\Services\RaGbp::CATEGORIES as $name) $this->assertArrayHasKey($name, RaGbpSync::CATEGORY_IDS);
    }
}
