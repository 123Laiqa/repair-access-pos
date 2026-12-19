<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Super Admin research: official Meta and TikTok APIs only, each admin on their own Facebook account. */
class RaResearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['ra_research.enabled' => true]);
    }

    private function admin(string $name = 'a'): User
    {
        return User::create(['name' => 'Admin '.$name, 'email' => $name.'@research.example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
    }

    private function connect(User $u, ?string $ig = '1789'): void
    {
        DB::table('ra_research_connections')->insert(['user_id' => $u->id, 'provider' => 'meta', 'account_name' => $u->name, 'ig_business_id' => $ig,
            'token_encrypted' => Crypt::encryptString('user-token-'.$u->id), 'expires_at' => now()->addDays(50), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_off_by_default_and_super_admin_only(): void
    {
        config(['ra_research.enabled' => false]);
        $this->actingAs($this->admin())->get('/admin/research')->assertNotFound();
        config(['ra_research.enabled' => true]);
        $owner = User::create(['name' => 'o', 'email' => 'o@research.example.test', 'password' => 'test-password-123456', 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($owner)->get('/admin/research')->assertForbidden();
        $this->actingAs($this->admin('c'))->get('/admin/research')->assertOk()->assertSee('not available until the Meta app is added');
    }

    public function test_each_admin_signs_in_with_their_own_facebook_account(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->post('/admin/research/apps/meta', ['client_id' => '123456', 'client_secret' => 'app-secret'])->assertSessionHasNoErrors();
        $this->assertNotSame('app-secret', DB::table('ra_research_apps')->value('client_secret_encrypted'));
        $go = $this->actingAs($a)->get('/admin/research/meta/connect')->assertRedirect();
        $this->assertStringStartsWith('https://www.facebook.com/', $go->headers->get('Location'));
        parse_str(parse_url($go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->actingAs($a)->get('/admin/research/meta/callback?code=x&state=wrong')->assertForbidden();
        Http::fake([
            'graph.facebook.com/v21.0/oauth/access_token*' => Http::sequence()->push(['access_token' => 'short'])->push(['access_token' => 'long', 'expires_in' => 5184000]),
            'graph.facebook.com/v21.0/me/accounts*' => Http::response(['data' => [['name' => 'Shop page', 'instagram_business_account' => ['id' => '17841']]]]),
            'graph.facebook.com/v21.0/me*' => Http::response(['name' => 'Admin a']),
        ]);
        $go = $this->actingAs($a)->get('/admin/research/meta/connect');
        parse_str(parse_url($go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->actingAs($a)->get('/admin/research/meta/callback?code=abc&state='.$q['state'])->assertRedirect('/admin/research');
        $c = DB::table('ra_research_connections')->where('user_id', $a->id)->first();
        $this->assertSame(['Admin a', '17841', 'long'], [$c->account_name, $c->ig_business_id, Crypt::decryptString($c->token_encrypted)]);
        // Another admin has no connection of their own and cannot use this one.
        $this->actingAs($this->admin('b'))->get('/admin/research?tool=meta_ads&q=screen+repair')->assertSessionHasErrors('meta');
    }

    public function test_meta_ad_library_and_instagram_use_the_admins_own_token(): void
    {
        $a = $this->admin();
        $this->connect($a);
        Http::fake(function (HttpRequest $r) use ($a) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            if (($q['access_token'] ?? '') !== 'user-token-'.$a->id) return Http::response(['error' => ['message' => 'bad token']], 400);
            if (str_contains($r->url(), '/ads_archive')) return Http::response(['data' => [['page_name' => 'Rival Repairs', 'ad_creative_bodies' => ['Screens fixed in 30 minutes'], 'ad_delivery_start_time' => '2026-12-01T00:00:00+0000', 'publisher_platforms' => ['facebook', 'instagram'], 'ad_snapshot_url' => 'https://www.facebook.com/ads/archive/render_ad/?id=1']]]);
            if (str_contains($r->url(), '/ig_hashtag_search')) return Http::response(['data' => [['id' => '999']]]);
            if (str_contains($r->url(), '/999/top_media')) return Http::response(['data' => [['caption' => 'New screen!', 'like_count' => 120, 'comments_count' => 4, 'media_type' => 'IMAGE', 'permalink' => 'https://www.instagram.com/p/x/']]]);
            if (str_contains($r->url(), '/1789')) return Http::response(['business_discovery' => ['name' => 'Rival', 'followers_count' => 5000, 'media_count' => 300, 'media' => ['data' => [['caption' => 'Open today', 'like_count' => 10]]]]]);
            return Http::response([], 404);
        });
        $this->actingAs($a)->get('/admin/research?tool=meta_ads&q=screen+repair&country=GB')->assertOk()->assertSee('Rival Repairs')->assertSee('Screens fixed in 30 minutes');
        $this->actingAs($a)->get('/admin/research?tool=ig_hashtag&q=%23phonerepair')->assertOk()->assertSee('New screen!')->assertSee('120 likes');
        $this->actingAs($a)->get('/admin/research?tool=ig_account&q=@rival')->assertOk()->assertSee('5,000 followers');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'ad_reached_countries=%5B%22GB%22%5D'));
        $this->assertSame(3, DB::table('ra_research_log')->where('user_id', $a->id)->count());
    }

    public function test_tiktok_ad_library_uses_the_tiktok_app_and_reports_missing_approval(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get('/admin/research?tool=tiktok_ads&q=iphone')->assertSessionHasErrors('tiktok');
        $this->actingAs($a)->post('/admin/research/apps/tiktok', ['client_id' => 'awkey123', 'client_secret' => 'tt-secret'])->assertSessionHasNoErrors();
        Http::fake([
            'open.tiktokapis.com/v2/oauth/token/' => Http::response(['access_token' => 'clt.app']),
            'open.tiktokapis.com/v2/research/adlib/ad/query/*' => Http::sequence()
                ->push(['data' => ['ads' => [['ad' => ['id' => 77, 'status' => 'active', 'first_shown_date' => 20261210], 'advertiser' => ['business_name' => 'Fix Fast Ltd']]]]])
                ->push(['error' => ['code' => 'scope_not_authorized', 'message' => 'Research access not approved']], 403),
        ]);
        $this->actingAs($a)->get('/admin/research?tool=tiktok_ads&q=iphone&country=GB')->assertOk()->assertSee('Fix Fast Ltd');
        $this->actingAs($a)->get('/admin/research?tool=tiktok_ads&q=iphone&country=GB')->assertSessionHasErrors('research');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'adlib/ad/query') && $r->hasHeader('Authorization', 'Bearer clt.app') && $r['filters']['country_code'] === 'GB');
    }
}
