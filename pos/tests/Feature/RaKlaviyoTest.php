<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Connections\RaKlaviyo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Klaviyo list sync (RA_KLAVIYO). Klaviyo is faked. */
class RaKlaviyoTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private User $owner; private User $manager;
    private string $key; // built at runtime so nothing looks like a real key in the repo
    private array $unsubscribedThere = ['bob@example.test'];
    private array $jobs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = 'pk_'.str_repeat('0', 34);
        $this->shop = RaShop::create(['name' => 'Kl Shop', 'slug' => 'kl-shop', 'contact_email' => 'kl@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'O', 'email' => 'kl-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->manager = User::create(['name' => 'M', 'email' => 'kl-man@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        foreach (['ann@example.test' => 'subscribed', 'bob@example.test' => 'subscribed', 'cat@example.test' => 'unsubscribed'] as $e => $st) {
            DB::table('ra_newsletter_subscribers')->insert(['ra_shop_id' => $this->shop->id, 'email' => $e, 'status' => $st, 'source' => 'website_footer', 'consent_at' => now(),
                'consent_text' => 'Yes', 'created_at' => now(), 'updated_at' => now()]);
        }
        $key = $this->key;
        Http::fake(function (HttpRequest $r) use ($key) {
            if (!str_starts_with($r->url(), 'https://a.klaviyo.com/api/')) return Http::response([], 404);
            if (!$r->hasHeader('Authorization', 'Klaviyo-API-Key '.$key) || !$r->hasHeader('revision')) return Http::response([], 401);
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($path === '/api/lists/LsT123') return Http::response(['data' => ['id' => 'LsT123', 'attributes' => ['name' => 'Shop customers']]]);
            if ($path === '/api/profiles') return Http::response(['data' => array_map(fn ($e) => ['type' => 'profile', 'attributes' => ['email' => $e]], $this->unsubscribedThere), 'links' => ['next' => null]]);
            if (in_array($path, ['/api/profile-subscription-bulk-create-jobs', '/api/profile-subscription-bulk-delete-jobs'], true)) {
                $this->jobs[] = [$r['data']['type'], array_map(fn ($p) => $p['attributes']['email'], $r['data']['attributes']['profiles']['data']), $r['data']['relationships']['list']['data']['id']];
                return Http::response([], 202);
            }
            return Http::response([], 404);
        });
    }

    public function test_off_by_default_owner_only_and_unsubscribes_win_both_ways(): void
    {
        $this->actingAs($this->owner)->get('/pos/klaviyo')->assertForbidden();
        config(['ra_klaviyo.enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/klaviyo')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/klaviyo', ['api_key' => 'pk_'.str_repeat('1', 34), 'list_id' => 'LsT123'])->assertSessionHasErrors('api_key');
        $this->actingAs($this->owner)->post('/pos/klaviyo', ['api_key' => $this->key, 'list_id' => 'LsT123'])->assertRedirect('/pos/klaviyo');
        $c = DB::table('ra_klaviyo_connections')->first();
        $this->assertSame('Shop customers', $c->list_name);
        $this->assertStringNotContainsString($this->key, $c->api_key_encrypted);
        $this->assertSame(0, RaKlaviyo::sync()['added']); // not started
        $this->actingAs($this->owner)->post('/pos/klaviyo/start');
        $counts = RaKlaviyo::sync();
        // Bob unsubscribed in Klaviyo: unsubscribed here, never sent as subscribed. Ann subscribed, Cat unsubscribed there.
        $this->assertSame(['added' => 1, 'unsubscribed_there' => 1, 'unsubscribed_here' => 1, 'failed' => 0], $counts);
        $this->assertSame('unsubscribed', DB::table('ra_newsletter_subscribers')->where('email', 'bob@example.test')->value('status'));
        $this->assertContains(['profile-subscription-bulk-create-job', ['ann@example.test'], 'LsT123'], $this->jobs);
        foreach ($this->jobs as $j) if ($j[0] === 'profile-subscription-bulk-create-job') $this->assertNotContains('bob@example.test', $j[1]);
        // Nothing changed: nothing sent again.
        $this->jobs = []; $this->unsubscribedThere = [];
        RaKlaviyo::sync();
        $this->assertSame([], $this->jobs);
        $this->actingAs($this->owner)->get('/pos/klaviyo')->assertOk()->assertDontSee($this->key)->assertSee('Shop customers');
        $this->actingAs($this->owner)->post('/pos/klaviyo/disconnect');
        $this->assertDatabaseCount('ra_klaviyo_connections', 0);
    }
}
