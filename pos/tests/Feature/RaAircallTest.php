<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Tests\TestCase;

/** Aircall caller look-up (RA_AIRCALL). Aircall is faked. */
class RaAircallTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaShop $other; private User $owner; private User $manager;
    private string $apiId = 'aircallid1234'; private string $token; // token built at runtime
    private array $cards = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = str_repeat('a1', 16);
        $this->shop = RaShop::create(['name' => 'Ac Shop', 'slug' => 'ac-shop', 'contact_email' => 'ac@example.test', 'status' => 'approved']);
        $this->other = RaShop::create(['name' => 'Other', 'slug' => 'ac-other', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'O', 'email' => 'ac-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->manager = User::create(['name' => 'M', 'email' => 'ac-man@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Main', 'is_active' => 1] + $now);
        $sam = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Sam Sample', 'phone' => '07700 900123'] + $now);
        DB::table('ra_customers')->insert(['ra_shop_id' => $this->other->id, 'name' => 'Other Shop Person', 'phone' => '07700900999'] + $now);
        DB::table('ra_customers')->insert(['ra_shop_id' => $this->shop->id, 'name' => 'Twin A', 'phone' => '07700900555'] + $now);
        DB::table('ra_customers')->insert(['ra_shop_id' => $this->shop->id, 'name' => 'Twin B', 'phone' => '+44 7700 900555'] + $now);
        DB::table('ra_repairs')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $branch, 'ra_customer_id' => $sam, 'created_by' => $this->owner->id,
            'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Screen', 'status' => 'in_progress'] + $now);
        $auth = 'Basic '.base64_encode($this->apiId.':'.$this->token);
        Http::fake(function (HttpRequest $r) use ($auth) {
            if (!str_starts_with($r->url(), 'https://api.aircall.io/v1/')) return Http::response([], 404);
            if (!$r->hasHeader('Authorization', $auth)) return Http::response([], 401);
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($path === '/v1/ping') return Http::response(['ping' => 'pong']);
            if (preg_match('#^/v1/calls/(\d+)/insight_cards$#', $path, $m)) { $this->cards[$m[1]] = $r['contents']; return Http::response([], 201); }
            return Http::response([], 404);
        });
    }

    private function hook(): string
    {
        return parse_url(\App\Services\Connections\RaAircall::hookUrl(DB::table('ra_aircall_connections')->first()), PHP_URL_PATH);
    }

    private function callEvent(int $id, string $digits, string $direction = 'inbound', string $event = 'call.created'): array
    {
        return ['event' => $event, 'resource' => 'call', 'token' => 'wh-token-1', 'data' => ['id' => $id, 'direction' => $direction, 'raw_digits' => $digits]];
    }

    public function test_off_by_default_owner_only_and_a_card_only_for_one_matching_customer_of_this_shop(): void
    {
        $this->actingAs($this->owner)->get('/pos/aircall')->assertForbidden();
        config(['ra_aircall.enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/aircall')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/aircall', ['api_id' => $this->apiId, 'api_token' => str_repeat('b2', 16)])->assertSessionHasErrors('api_token');
        $this->actingAs($this->owner)->post('/pos/aircall', ['api_id' => $this->apiId, 'api_token' => $this->token, 'webhook_token' => 'wh-token-1'])->assertRedirect('/pos/aircall');
        $this->assertStringNotContainsString($this->token, DB::table('ra_aircall_connections')->value('api_token_encrypted'));
        $this->actingAs($this->owner)->get('/pos/aircall')->assertOk()->assertDontSee($this->token)->assertSee('/api/v1/aircall/');
        auth()->logout();
        $hook = $this->hook();
        // Not started yet: ignored.
        $this->postJson($hook, $this->callEvent(1, '+44 7700 900123'))->assertOk()->assertJson(['result' => 'ignored']);
        DB::table('ra_aircall_connections')->update(['active' => true]);
        $this->postJson($hook, $this->callEvent(2, '+44 7700 900123'))->assertJson(['result' => 'card_sent']);
        $card = $this->cards[2];
        $this->assertSame(['shortText', 'Customer', 'Sam Sample'], [$card[1]['type'], $card[1]['label'], $card[1]['text']]);
        $this->assertStringContainsString('iPhone 13', $card[2]['text']);
        // Another shop's customer, an ambiguous number, outbound calls, other events and a wrong Aircall token: nothing sent.
        $this->postJson($hook, $this->callEvent(3, '+44 7700 900999'))->assertJson(['result' => 'unknown']);
        $this->postJson($hook, $this->callEvent(4, '+44 7700 900555'))->assertJson(['result' => 'several']);
        $this->postJson($hook, $this->callEvent(5, '+44 7700 900123', 'outbound'))->assertJson(['result' => 'ignored']);
        $this->postJson($hook, $this->callEvent(6, '+44 7700 900123', 'inbound', 'call.ended'))->assertJson(['result' => 'ignored']);
        $this->postJson($hook, ['token' => 'wrong'] + $this->callEvent(7, '+44 7700 900123'))->assertJson(['result' => 'ignored']);
        $this->postJson('/api/v1/aircall/'.str_repeat('x', 48), $this->callEvent(8, '+44 7700 900123'))->assertJson(['result' => 'ignored']);
        $this->assertSame([2], array_keys($this->cards));
        // Switch off: ignored even with the right address.
        config(['ra_aircall.enabled' => false]);
        $this->postJson($hook, $this->callEvent(9, '+44 7700 900123'))->assertJson(['result' => 'ignored']);
        $this->assertSame(1, (int) DB::table('ra_aircall_connections')->value('cards_sent'));
    }
}
