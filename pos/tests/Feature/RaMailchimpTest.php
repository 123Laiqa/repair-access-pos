<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Connections\RaMailchimp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Mailchimp audience sync (RA_MAILCHIMP). Mailchimp is faked. */
class RaMailchimpTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private User $owner; private User $manager;
    private string $key; // fake key built at runtime so it never looks like a real one in the repo
    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = str_repeat('0', 32).'-us21';
        $this->shop = RaShop::create(['name' => 'Mc Shop', 'slug' => 'mc-shop', 'contact_email' => 'mc@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'O', 'email' => 'mc-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->manager = User::create(['name' => 'M', 'email' => 'mc-man@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        foreach (['ann@example.test' => 'subscribed', 'bob@example.test' => 'subscribed', 'cat@example.test' => 'unsubscribed', 'dan@example.test' => 'subscribed'] as $e => $st) {
            DB::table('ra_newsletter_subscribers')->insert(['ra_shop_id' => $this->shop->id, 'email' => $e, 'status' => $st, 'source' => 'website_footer', 'consent_at' => now(),
                'consent_text' => 'Yes', 'created_at' => now(), 'updated_at' => now()]);
        }
        // In Mailchimp already: bob unsubscribed there earlier; dan unsubscribes there later.
        $this->members = [md5('bob@example.test') => ['email_address' => 'bob@example.test', 'status' => 'unsubscribed']];
        $key = $this->key;
        Http::fake(function (HttpRequest $r) use ($key) {
            if (!str_starts_with($r->url(), 'https://us21.api.mailchimp.com/3.0/')) return Http::response([], 404);
            if (!$r->hasHeader('Authorization', 'Basic '.base64_encode('repairaccess:'.$key))) return Http::response([], 401);
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($path === '/3.0/lists/abc123') return Http::response(['id' => 'abc123', 'name' => 'Shop customers']);
            if ($path === '/3.0/lists/abc123/members' && $r->method() === 'GET') {
                return Http::response(['members' => array_values(array_map(fn ($m) => ['email_address' => $m['email_address']], array_filter($this->members, fn ($m) => $m['status'] === 'unsubscribed')))]);
            }
            if (preg_match('#^/3.0/lists/abc123/members/([a-f0-9]{32})$#', $path, $m)) {
                if ($r->method() === 'PUT') {
                    $this->members[$m[1]] ??= ['email_address' => $r['email_address'], 'status' => $r['status_if_new']];
                    return Http::response($this->members[$m[1]]);
                }
                if ($r->method() === 'PATCH') {
                    if (!isset($this->members[$m[1]])) return Http::response([], 404);
                    $this->members[$m[1]]['status'] = $r['status'];
                    return Http::response($this->members[$m[1]]);
                }
            }
            return Http::response([], 404);
        });
    }

    public function test_off_by_default_owner_only_and_key_checked_and_encrypted(): void
    {
        $this->actingAs($this->owner)->get('/pos/mailchimp')->assertForbidden();
        config(['ra_mailchimp.enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/mailchimp')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/mailchimp', ['api_key' => 'nope', 'list_id' => 'abc123'])->assertSessionHasErrors('api_key');
        $this->actingAs($this->owner)->post('/pos/mailchimp', ['api_key' => str_repeat('1', 32).'-us21', 'list_id' => 'abc123'])->assertSessionHasErrors('api_key');
        $this->actingAs($this->owner)->post('/pos/mailchimp', ['api_key' => $this->key, 'list_id' => 'abc123'])->assertSessionHasNoErrors();
        $c = DB::table('ra_mailchimp_connections')->first();
        $this->assertSame('us21', $c->data_centre);
        $this->assertSame('Shop customers', $c->list_name);
        $this->assertStringNotContainsString($this->key, $c->api_key_encrypted);
        $this->actingAs($this->owner)->get('/pos/mailchimp')->assertOk()->assertSee('Not syncing')->assertDontSee($this->key);
        $this->assertSame(0, RaMailchimp::sync()['added']); // saved but not started
    }

    public function test_sync_adds_consented_people_and_never_resubscribes_anyone(): void
    {
        config(['ra_mailchimp.enabled' => true]);
        $this->actingAs($this->owner)->post('/pos/mailchimp', ['api_key' => $this->key, 'list_id' => 'abc123']);
        $this->actingAs($this->owner)->post('/pos/mailchimp/start');
        $c = RaMailchimp::sync();
        $this->assertSame(2, $c['added']); // ann and dan
        $this->assertSame('subscribed', $this->members[md5('ann@example.test')]['status']);
        // bob was unsubscribed in Mailchimp: he is not re-subscribed, and is unsubscribed here too.
        $this->assertSame('unsubscribed', $this->members[md5('bob@example.test')]['status']);
        $this->assertSame('unsubscribed', DB::table('ra_newsletter_subscribers')->where('email', 'bob@example.test')->value('status'));
        $this->assertSame('mailchimp', DB::table('ra_newsletter_subscribers')->where('email', 'bob@example.test')->value('unsubscribed_via'));
        // cat (unsubscribed here, never in Mailchimp) is not added.
        $this->assertArrayNotHasKey(md5('cat@example.test'), array_filter($this->members, fn ($m) => $m['status'] === 'subscribed'));
        // dan unsubscribes in Mailchimp; ann unsubscribes here.
        $this->members[md5('dan@example.test')]['status'] = 'unsubscribed';
        DB::table('ra_newsletter_subscribers')->where('email', 'ann@example.test')->update(['status' => 'unsubscribed']);
        RaMailchimp::sync();
        $this->assertSame('unsubscribed', DB::table('ra_newsletter_subscribers')->where('email', 'dan@example.test')->value('status'));
        $this->assertSame('unsubscribed', $this->members[md5('ann@example.test')]['status']);
        // Nothing left to send; another run changes nothing.
        $again = RaMailchimp::sync();
        $this->assertSame(0, $again['added'] + $again['unsubscribed_there'] + $again['failed']);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'PUT' && ($r['status'] ?? null) === 'subscribed');
    }
}
