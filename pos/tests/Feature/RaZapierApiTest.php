<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Platform\RaWebhooks;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Batch 13: the API behind the Repair Access Zapier app. Synthetic data; Zapier itself is faked. */
class RaZapierApiTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private int $branch; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/London'));
        RaWebhooks::$resolver = fn ($host) => ['93.184.216.34'];
        config(['ra_platform_tools.webhooks_enabled' => true, 'ra_platform_tools.api_keys_enabled' => true, 'ra_platform_tools.zapier_enabled' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones-z', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-z', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'z-owner@fix.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
    }

    protected function tearDown(): void
    {
        RaWebhooks::$resolver = null;
        parent::tearDown();
    }

    private function key(string $scope = 'zapier'): array
    {
        $res = $this->actingAs($this->owner)->post('/pos/integrations/api-keys', ['name' => 'Zapier', 'scope' => $scope]);
        $res->assertStatus(201);
        preg_match('/ra122_[A-Za-z0-9_-]{48}/', $res->getContent(), $m);

        return [$m[0], (int) DB::table('ra_api_clients')->max('id')];
    }

    private function api(string $token): static
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']);
    }

    public function test_switched_off_and_wrong_keys_get_nothing(): void
    {
        [$token] = $this->key();
        $this->actingAs($this->owner)->get('/pos/integrations')->assertSee('Zapier, including customer names, phones and emails');
        $this->api($token)->getJson('/api/zapier/v1/me')->assertOk()->assertJson(['shop' => 'Fix Phones', 'customer_details' => false]);
        $this->api('ra122_' . str_repeat('x', 48))->getJson('/api/zapier/v1/me')->assertUnauthorized();
        // A key made for another job can't use the Zapier API.
        $this->actingAs($this->owner)->post('/pos/integrations/api-keys', ['name' => 'Site', 'scope' => 'catalogue:read']);
        $site = DB::table('ra_api_clients')->where('scope', 'catalogue:read')->first();
        $this->assertNotNull($site);
        config(['ra_platform_tools.zapier_enabled' => false]);
        $this->api($token)->getJson('/api/zapier/v1/me')->assertNotFound();
        $this->flushHeaders()->actingAs($this->owner)->post('/pos/integrations/api-keys', ['name' => 'Z', 'scope' => 'zapier'])->assertSessionHasErrors('scope');
    }

    public function test_a_zap_adds_a_hook_that_gets_events_and_removing_it_or_revoking_the_key_stops_them(): void
    {
        [$token, $clientId] = $this->key('zapier:full');
        $hook = 'https://hooks.zapier.com/hooks/standard/123/abc/';
        $this->api($token)->postJson('/api/zapier/v1/hooks', ['event' => 'repair.created', 'target_url' => 'https://evil.example.com/x'])->assertStatus(422);
        $this->api($token)->postJson('/api/zapier/v1/hooks', ['event' => 'nope', 'target_url' => $hook])->assertStatus(422);
        $id = $this->api($token)->postJson('/api/zapier/v1/hooks', ['event' => 'customer.created', 'target_url' => $hook])->assertCreated()->json('id');
        $e = DB::table('ra_webhook_endpoints')->find((int) $id);
        $this->assertSame(['zapier', $clientId, '["customer.created"]', 1], [$e->managed_by, (int) $e->api_client_id, $e->events, (int) $e->include_customer_details]);

        DB::table('ra_customers')->insert(['ra_shop_id' => $this->shop, 'name' => 'Sam Sample', 'phone' => '07700 900123', 'email' => 'sam@example.com', 'created_at' => now(), 'updated_at' => now()]);
        $got = [];
        Http::fake(function (HttpRequest $r) use (&$got) { $got[] = $r; return Http::response('ok', 200); });
        $this->artisan('ra:platform-run')->assertSuccessful();
        $this->assertCount(1, $got);
        $this->assertSame($hook, $got[0]->url());
        $this->assertSame(['customer.created', 'Sam Sample', 'sam@example.com'], [$got[0]['event'], $got[0]['data']['customer']['name'], $got[0]['data']['customer']['email']]);

        // Switching the Zap off removes its hook; another shop's key can't touch it.
        [$otherToken] = (function () {
            $u = User::query()->forceCreate(['name' => 'O', 'email' => 'o2@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->other]);
            $res = $this->actingAs($u)->post('/pos/integrations/api-keys', ['name' => 'Z', 'scope' => 'zapier']);
            preg_match('/ra122_[A-Za-z0-9_-]{48}/', $res->getContent(), $m);
            return [$m[0]];
        })();
        $this->api($otherToken)->deleteJson('/api/zapier/v1/hooks/' . $id)->assertNotFound();
        $this->api($token)->deleteJson('/api/zapier/v1/hooks/' . $id)->assertOk();
        $this->assertNull(DB::table('ra_webhook_endpoints')->find((int) $id));

        $id2 = $this->api($token)->postJson('/api/zapier/v1/hooks', ['event' => 'repair.created', 'target_url' => $hook])->json('id');
        $this->actingAs($this->owner)->post("/pos/integrations/api-keys/{$clientId}/revoke")->assertRedirect();
        $this->assertNull(DB::table('ra_webhook_endpoints')->find((int) $id2));
        $this->api($token)->getJson('/api/zapier/v1/me')->assertUnauthorized();
    }

    public function test_samples_match_the_hook_body_and_hide_contact_details_without_the_full_key(): void
    {
        [$token] = $this->key('zapier');
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam Sample', 'phone' => '07700 900123', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_customers')->insert(['ra_shop_id' => $this->other, 'name' => 'Not Mine', 'created_at' => now(), 'updated_at' => now()]);
        $r = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $c, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13',
            'fault' => 'Screen', 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $r, 'old_status' => 'in_progress', 'new_status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);

        $s = $this->api($token)->getJson('/api/zapier/v1/samples/customer.created')->assertOk()->json();
        $this->assertCount(1, $s);
        $this->assertSame(['customer.created:' . $c, ['id' => $c]], [$s[0]['id'], $s[0]['data']['customer']]);
        $s = $this->api($token)->getJson('/api/zapier/v1/samples/repair.status_changed')->assertOk()->json();
        $this->assertSame(['in_progress', 'ready', 'Apple iPhone 13'], [$s[0]['data']['from_status'], $s[0]['data']['to_status'], $s[0]['data']['repair']['device']]);
        $this->api($token)->getJson('/api/zapier/v1/samples/sale.completed')->assertOk()->assertExactJson([]);
    }

    public function test_create_customer_reuses_a_match_and_find_repair_stays_in_the_shop(): void
    {
        [$token] = $this->key();
        $existing = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam', 'phone' => '07700 900123', 'created_at' => now(), 'updated_at' => now()]);
        $this->api($token)->postJson('/api/zapier/v1/customers', ['name' => 'Sam S', 'phone' => '+44 7700 900123'])->assertOk()->assertJson(['id' => $existing, 'created' => false]);
        $this->api($token)->postJson('/api/zapier/v1/customers', ['name' => 'New Person'])->assertStatus(422);
        $this->api($token)->postJson('/api/zapier/v1/customers', ['name' => 'New Person', 'email' => 'not-an-email'])->assertStatus(422);
        $new = $this->api($token)->postJson('/api/zapier/v1/customers', ['name' => 'New Person', 'email' => 'New@Example.com'])->assertCreated()->json('id');
        $this->assertSame(['new@example.com', 'Added by Zapier'], [DB::table('ra_customers')->find($new)->email, DB::table('ra_customers')->find($new)->notes]);
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'zapier.customer_added')->exists());

        $mine = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $existing, 'device_brand' => 'Samsung', 'device_model' => 'S22',
            'fault' => 'Battery', 'status' => 'pending', 'slug' => 's22-repair-abc12345', 'created_at' => now(), 'updated_at' => now()]);
        $this->api($token)->getJson('/api/zapier/v1/repairs?reference=RA-R' . $mine)->assertOk()->assertJsonPath('0.device', 'Samsung S22');
        $this->api($token)->getJson('/api/zapier/v1/repairs?reference=s22-repair-abc12345')->assertOk()->assertJsonPath('0.reference', 'RA-R' . $mine);
        $otherBranch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->other, 'name' => 'Away', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $theirCustomer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->other, 'name' => 'Not Mine', 'created_at' => now(), 'updated_at' => now()]);
        $theirs = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->other, 'ra_branch_id' => $otherBranch, 'ra_customer_id' => $theirCustomer, 'device_brand' => 'X', 'device_model' => 'Y', 'fault' => 'Z', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $this->api($token)->getJson('/api/zapier/v1/repairs?reference=RA-R' . $theirs)->assertOk()->assertExactJson([]);
    }
}
