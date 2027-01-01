<?php

namespace Tests\Feature\Connector;

use App\Services\Connector\Connector;
use App\Services\RaTotp;
use Illuminate\Support\Facades\DB;

/** Connecting with the person's own POS login, and everything that ends a connection. */
class ConnectorSignInTest extends ConnectorCase
{
    private function dead(string $key): void
    {
        $this->rpc($key, 'tools/list')->assertStatus(401);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([''])] #[\PHPUnit\Framework\Attributes\TestWith(['0'])]
    public function test_off_means_every_address_is_missing(string $off): void
    {
        config(['ra_connector.assistants.claude.shops' => $off]);
        foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp', '/.well-known/oauth-authorization-server'] as $p) $this->getJson($p)->assertNotFound();
        foreach (['/mcp', '/mcp/register', '/mcp/token', '/mcp/revoke'] as $p) $this->postJson($p, [])->assertNotFound();
        $this->actingAs($this->owner);
        foreach (['/pos/connected-apps', '/pos/connected-apps/authorize', '/pos/connected-apps/waiting', '/pos/connected-apps/yes/AAAA-BBBB'] as $p) $this->get($p)->assertNotFound();
        $this->get(route('ra.features.shop'))->assertOk()->assertDontSee('Connect Claude');
    }

    public function test_seeing_starts_on_for_claude_is_said_first_and_the_owners_choice_stays(): void
    {
        $c = require config_path('ra_connector.php'); $this->assertSame([true, false], [$c['assistants']['claude']['sees'], $c['assistants']['chatgpt']['sees']]);
        config(['ra_connector.assistants.chatgpt.shops' => (string) $this->shop->id, 'ra_connector.assistants.chatgpt.redirects' => ['https://chatgpt.com/connector_platform_oauth_redirect']]); DB::table('ra_connector_shops')->where('ra_shop_id', $this->shop->id)->delete();
        $id = $this->shop->id; $press = fn ($a, $what, $to) => $this->actingAs($this->owner)->post('/pos/connected-apps/switch', ['assistant' => $a, 'what' => $what, 'to' => $to])->assertRedirect();
        $said = 'When you turn it on, Claude will see customers, stock, costs and sales. Each person\'s Claude sees only what their own POS login can see. These details are sent to Claude to answer.';
        // Said before the button, and nothing is seen or saved until it is pressed.
        $this->actingAs($this->owner)->get('/pos/connected-apps')->assertOk()->assertSeeInOrder([$said, 'Turn on'])->assertSee('When you turn it on, ChatGPT will not see');
        $this->assertFalse(Connector::sees($id, 'claude')); $this->assertSame(0, DB::table('ra_connector_shops')->where('ra_shop_id', $id)->count());
        $press('claude', 'enabled', '1'); $press('chatgpt', 'enabled', '1');
        $this->assertSame([true, false], [Connector::sees($id, 'claude'), Connector::sees($id, 'chatgpt')]);
        // Turned off by the owner: it stays off through off and on, and the page says that instead.
        $press('claude', 'see_data', '0'); $press('claude', 'enabled', '0');
        $this->get('/pos/connected-apps')->assertDontSee($said)->assertSee('When you turn it on, Claude will not see');
        $press('claude', 'enabled', '1'); $this->assertFalse(Connector::sees($id, 'claude'));
        $press('claude', 'see_data', '1'); $press('claude', 'enabled', '0'); $this->assertFalse(Connector::sees($id, 'claude')); $press('claude', 'enabled', '1'); $this->assertTrue(Connector::sees($id, 'claude'));
        // Stopped before the first Turn on counts too, and the shop next door keeps its own choice.
        DB::table('ra_connector_shops')->where('ra_shop_id', $id)->delete(); $press('claude', 'see_data', '0'); $this->assertFalse(Connector::on($id, 'claude'));
        $press('claude', 'enabled', '1'); $this->assertSame([true, false, false], [Connector::on($id, 'claude'), Connector::sees($id, 'claude'), Connector::sees($this->two->id, 'claude')]);
    }

    public function test_the_shipped_switch_is_empty(): void
    {
        $c = require config_path('ra_connector.php');
        $this->assertSame(['', ''], [$c['assistants']['claude']['shops'], $c['assistants']['chatgpt']['shops']]);
        $this->assertFalse($c['loopback']); $this->assertSame([], $c['assistants']['chatgpt']['redirects']);
        $s = DB::getSchemaBuilder(); foreach (['enabled', 'see_data'] as $k) $this->assertTrue($s->hasColumn('ra_connector_shops', $k));
        DB::table('ra_connector_shops')->delete(); DB::table('ra_connector_shops')->insert(['ra_shop_id' => $this->shop->id, 'assistant' => 'claude']);
        $this->assertEquals([0, 0], [DB::table('ra_connector_shops')->value('enabled'), DB::table('ra_connector_shops')->value('see_data')]);
    }

    public function test_a_shop_that_is_not_named_or_not_switched_on_can_not_connect(): void
    {
        $client = $this->register(); [$door] = $this->door($client);
        $this->switches($this->shop, false, false);
        $this->actingAs($this->owner)->get($door)->assertForbidden()->assertDontSee('Yes, connect');
        config(['ra_connector.assistants.claude.shops' => (string) $this->two->id]);
        $this->get($door)->assertForbidden(); $this->get('/pos/connected-apps')->assertNotFound();
        $this->actingAs($this->other)->get($door)->assertOk();
    }

    /** From a signed-out browser: password, two-step code, then straight on to the question. */
    public function test_signing_in_with_password_and_code_carries_on_to_the_question(): void
    {
        config(['ra_identity.mfa_enforce' => true]);
        $this->withCode($this->owner); $client = $this->register(); [$door] = $this->door($client);
        $this->get($door)->assertRedirect(route('login'));
        $to = $this->post(route('ra.login.submit'), ['email' => $this->owner->email, 'password' => 'test-password-123456'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('http://localhost/pos/connected-apps/authorize?', $to); $this->assertStringContainsString('code_challenge_method=S256', $to);
        $this->get($door)->assertRedirect(route('ra.mfa.challenge'));
        $this->post(route('ra.mfa.verify'), ['code' => RaTotp::code($this->owner->mfa_secret, (int) floor(time() / 30))])->assertRedirect($to);
        $this->get($door)->assertOk()->assertSee('Yes, connect')->assertSee('Sample Phones')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_an_address_or_program_that_is_not_known_gets_nothing_back(): void
    {
        foreach (['https://evil.example.test/callback', 'https://claude.ai.evil.example.test/api/mcp/auth_callback', 'http://localhost:9/callback', 'javascript:alert(1)'] as $bad) $this->postJson('/mcp/register', ['redirect_uris' => [$bad]])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        $client = $this->register(); $this->actingAs($this->owner);
        $this->get($this->door($client, ['redirect_uri' => 'https://evil.example.test/callback'])[0])->assertStatus(400);
        $this->get($this->door('raclient_nobody')[0])->assertStatus(400);
        // Wrong in another way: told to the program, without a code.
        foreach ([['code_challenge_method' => 'plain'], ['code_challenge' => 'short'], ['response_type' => 'token'], ['resource' => 'https://other.example.test/mcp']] as $x) {
            $to = $this->get($this->door($client, $x)[0])->assertRedirect()->headers->get('Location');
            $this->assertStringStartsWith(self::BACK.'?error=', $to); $this->assertStringNotContainsString('code=', $to); $this->assertStringContainsString('state=st-1', $to);
        }
    }

    public function test_no_and_a_borrowed_page_connect_nothing(): void
    {
        $client = $this->register(); [$door] = $this->door($client);
        preg_match('/name="ask" value="([^"]+)"/', $this->actingAs($this->owner)->get($door)->getContent(), $m);
        $this->assertStringContainsString('error=access_denied', $this->post('/pos/connected-apps/allow', ['ask' => $m[1], 'yes' => '0'])->headers->get('Location'));
        $this->actingAs($this->manager)->post('/pos/connected-apps/allow', ['ask' => $m[1], 'yes' => '1'])->assertStatus(400);
        $this->travel(31)->minutes(); $this->actingAs($this->owner)->post('/pos/connected-apps/allow', ['ask' => $m[1], 'yes' => '1'])->assertStatus(400);
        $this->assertSame(0, DB::table('ra_connector_codes')->count());
    }

    public function test_the_code_works_once_with_its_own_secret(): void
    {
        $t = $this->connect($this->owner); $this->rpc($t['access_token'], 'ping')->assertOk();
        $this->assertStringNotContainsString($t['access_token'], json_encode(DB::table('ra_connector_links')->get()));
        $send = fn (array $x) => $this->withoutHeader('Authorization')->post('/mcp/token', $x + ['grant_type' => 'authorization_code', 'code' => $t['code'], 'client_id' => $t['client'], 'redirect_uri' => self::BACK, 'code_verifier' => $t['verifier']]);
        // Used a second time: refused, and what it made is ended, because somebody else may hold it.
        $send([])->assertStatus(400)->assertJsonPath('error', 'invalid_grant'); $this->dead($t['access_token']);
        [$door, $v] = $this->door($client = $this->register());
        preg_match('/name="ask" value="([^"]+)"/', $this->actingAs($this->owner)->get($door)->getContent(), $m);
        parse_str(parse_url($this->post('/pos/connected-apps/allow', ['ask' => $m[1], 'yes' => '1'])->headers->get('Location'), PHP_URL_QUERY), $q);
        $send(['code' => $q['code'], 'client_id' => $client, 'code_verifier' => str_repeat('x', 64)])->assertStatus(400);
        $this->travel(6)->minutes(); $send(['code' => $q['code'], 'client_id' => $client, 'code_verifier' => $v])->assertStatus(400);
    }

    public function test_keys_are_short_lived_and_change_each_time(): void
    {
        $t = $this->connect($this->owner);
        $renew = fn (string $k, ?string $c = null) => $this->withoutHeader('Authorization')->post('/mcp/token', ['grant_type' => 'refresh_token', 'refresh_token' => $k, 'client_id' => $c ?? $t['client'], 'resource' => 'http://localhost/mcp']);
        $this->travel(61)->minutes(); $this->dead($t['access_token']);
        $renew($t['refresh_token'], 'raclient_other')->assertStatus(400);
        $two = $renew($t['refresh_token'])->assertOk()->json(); $this->rpc($two['access_token'], 'ping')->assertOk();
        // The answer got lost: the same key may ask again straight away, but not later. Later means two people hold it.
        $three = $renew($t['refresh_token'])->assertOk()->json(); $this->dead($two['access_token']);
        $this->travel(2)->minutes(); $renew($two['refresh_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant'); $this->dead($three['access_token']);
        $renew($three['refresh_token'])->assertStatus(400);
    }

    public function test_disconnect_works_at_once_and_drops_what_waits(): void
    {
        $key = $this->key($this->till); $r = $this->tool($key, 'prepare_customer', ['name' => 'Waiting Sample', 'phone' => '07000 444444']);
        $this->assertSame('waiting', $r['status'], json_encode($r)); $id = DB::table('ra_connector_links')->value('id');
        $this->withoutHeader('Authorization');
        $this->actingAs($this->other)->post("/pos/connected-apps/$id/disconnect")->assertNotFound();
        $this->actingAs($this->manager)->post("/pos/connected-apps/$id/disconnect")->assertNotFound();
        $this->rpc($key, 'ping')->assertOk(); $this->withoutHeader('Authorization');
        $this->actingAs($this->owner)->post("/pos/connected-apps/$id/disconnect")->assertRedirect(); $this->dead($key);
        $this->assertSame('expired', DB::table('ra_connector_requests')->value('status'));
        // The person themselves, the assistant giving its key back, and the owner's switch for everybody.
        $key = $this->key($this->till); $this->withoutHeader('Authorization'); $this->actingAs($this->till)->post('/pos/connected-apps/'.DB::table('ra_connector_links')->max('id').'/disconnect'); $this->dead($key);
        $key = $this->key($this->till); $this->withoutHeader('Authorization'); $this->post('/mcp/revoke', ['token' => $key])->assertOk(); $this->dead($key);
        [$a, $b, $c] = [$this->key($this->till), $this->key($this->owner), $this->key($this->other)]; $this->withoutHeader('Authorization');
        $this->actingAs($this->manager)->post('/pos/connected-apps/switch', ['assistant' => 'claude', 'what' => 'see_data', 'to' => '1'])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/connected-apps/switch', ['assistant' => 'claude', 'what' => 'enabled', 'to' => '0'])->assertRedirect();
        $this->dead($a); $this->dead($b); $this->rpc($c, 'ping')->assertOk();
    }

    public function test_a_login_that_was_switched_off_or_changed_ends_the_connection(): void
    {
        foreach ([fn ($u) => $u->forceFill(['ra_status' => 'suspended'])->save(), fn ($u) => $u->forceFill(['password' => 'another-password-123456'])->save(), fn ($u) => $u->forceFill(['ra_role' => 'technician'])->save(), fn ($u) => $u->delete()] as $i => $do) {
            $u = $i === 3 ? $this->bench : $this->till; $u->forceFill(['ra_status' => 'active', 'ra_role' => 'cashier'])->save();
            $key = $this->key($u->fresh()); $this->rpc($key, 'ping')->assertOk(); $do($u); $this->dead($key);
            $this->assertNotNull(DB::table('ra_connector_links')->orderByDesc('id')->value('revoked_at'), "case $i");
        }
        // The shop is no longer named: everything stops, and starts again if it was a mistake.
        $key = $this->key($this->owner); config(['ra_connector.assistants.claude.shops' => (string) $this->two->id]); $this->dead($key);
        config(['ra_connector.assistants.claude.shops' => (string) $this->shop->id]); $this->rpc($key, 'ping')->assertOk();
        $this->shop->update(['status' => 'suspended']); $this->dead($key);
    }

    public function test_nobody_uses_a_connection_forever(): void
    {
        $key = $this->key($this->owner); DB::table('ra_connector_links')->update(['access_until' => now()->addYear(), 'last_used_at' => now()->subDays(31)]); $this->dead($key);
        $key = $this->key($this->owner); DB::table('ra_connector_links')->update(['access_until' => now()->addYear(), 'expires_at' => now()->subMinute()]); $this->dead($key);
    }

    public function test_the_wire_itself(): void
    {
        $key = $this->key($this->owner);
        $this->withHeader('Authorization', 'Bearer '.$key)->get('/mcp')->assertStatus(405);
        $this->rpc($key, 'server/discover')->assertOk()->assertJsonPath('error.code', -32601);
        $this->rpc($key, 'tools/call', ['name' => 'drop_everything'])->assertOk()->assertJsonPath('error.code', -32602);
        $this->withHeader('Authorization', 'Bearer '.$key)->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->withHeader('Authorization', 'Bearer '.$key)->call('POST', '/mcp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$key], '{oops')->assertStatus(400);
        // The key counts only in its header, never in the address.
        $this->app['auth']->forgetGuards(); $this->withoutHeader('Authorization')->postJson('/mcp?access_token='.$key, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(401);
        config(['ra_connector.per_minute' => 2]); foreach ([1, 2, 3] as $i) $last = $this->rpc($key, 'ping'); $last->assertStatus(429);
        $this->assertSame([], $this->app['session']->all() === [] ? [] : array_filter(array_keys($this->app['session']->all()), fn ($k) => str_starts_with($k, 'login_')));
    }
}
