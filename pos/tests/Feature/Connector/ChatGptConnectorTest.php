<?php

namespace Tests\Feature\Connector;

use App\Models\User;
use App\Services\Connector\{ChatGptConnector, Connector, Links, Tools};
use Illuminate\Support\Facades\DB;

final class ChatGptConnectorTest extends ConnectorCase
{
    private const CHAT_BACK = 'https://chatgpt.com/connector_platform_oauth_redirect';
    private const RESOURCE = 'http://localhost/mcp';

    private function configureChat(bool $on = true): void
    {
        config(['ra_connector.assistants.chatgpt.shops' => (string) $this->shop->id,
            'ra_connector.assistants.chatgpt.redirects' => [self::CHAT_BACK]]);
        if ($on) Connector::set($this->owner, 'chatgpt', 'enabled', true);
    }

    private function chatClient(): string
    {
        return $this->postJson('/mcp/register', ['client_name' => 'Test ChatGPT', 'redirect_uris' => [self::CHAT_BACK], 'token_endpoint_auth_method' => 'none'])->assertCreated()->assertJsonPath('token_endpoint_auth_method', 'none')->json('client_id');
    }

    private function consent(User $u, string $client): array
    {
        [$door, $verifier] = $this->door($client, [], self::CHAT_BACK);
        $page = $this->actingAs($u)->get($door)->assertOk()->assertSee('ChatGPT');
        preg_match('/name="ask" value="([^"]+)"/', $page->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? null);
        $to = $this->post('/pos/connected-apps/allow', ['ask' => $m[1], 'yes' => '1'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CHAT_BACK.'?', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertSame('http://localhost', $q['iss']);
        $this->assertSame('st-1', $q['state']);
        $this->assertNotEmpty($q['code']);
        $this->app['auth']->forgetGuards(); $this->flushSession();
        return ['grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => self::CHAT_BACK,
            'code_verifier' => $verifier, 'code' => $q['code'], 'resource' => self::RESOURCE];
    }

    private function chatKeys(User $u): array
    {
        $payload = $this->consent($u, $this->chatClient());
        return $this->post('/mcp/token', $payload)->assertOk()->assertJsonPath('scope', 'pos')->json() + ['client' => $payload['client_id']];
    }

    public function test_callback_is_exact_and_unconfigured_chatgpt_is_off(): void
    {
        $this->assertSame([], ChatGptConnector::redirects(''));
        $this->assertSame([self::CHAT_BACK], ChatGptConnector::redirects(self::CHAT_BACK));
        $specific = 'https://chatgpt.com/connector/oauth/demo_123';
        $this->assertSame([$specific], ChatGptConnector::redirects($specific));
        foreach (['https://chatgpt.com.evil.test/connector_platform_oauth_redirect', self::CHAT_BACK.'/', self::CHAT_BACK.'?next=evil', 'https://chatgpt.com/connector/oauth/*', 'http://chatgpt.com/connector_platform_oauth_redirect', 'https://chatgpt.com@evil.test/connector_platform_oauth_redirect', 'https://chatgpt.com/connector/oauth/../evil', ' https://chatgpt.com/connector_platform_oauth_redirect'] as $bad) {
            $this->assertSame([], ChatGptConnector::redirects($bad));
        }

        config(['ra_connector.assistants.claude.shops' => '', 'ra_connector.assistants.chatgpt.shops' => (string) $this->shop->id]);
        $this->assertFalse(Connector::offered((int) $this->shop->id, 'chatgpt'));
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertNotFound();
        $this->configureChat(false);
        $this->assertFalse(Connector::on((int) $this->shop->id, 'chatgpt'));
        $client = $this->chatClient();
        $this->actingAs($this->owner)->get($this->door($client, [], self::CHAT_BACK)[0])->assertForbidden();
        $this->postJson('/mcp/register', ['redirect_uris' => [self::CHAT_BACK, $specific]])->assertStatus(400);
    }

    public function test_exact_resource_scope_issuer_and_pkce_on_both_steps(): void
    {
        $this->configureChat();
        $client = $this->chatClient();
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', self::RESOURCE)->assertJsonPath('authorization_servers.0', 'http://localhost');
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('issuer', 'http://localhost')->assertJsonPath('authorization_response_iss_parameter_supported', true)->assertJsonPath('code_challenge_methods_supported.0', 'S256');

        foreach ([['resource' => ''], ['resource' => self::RESOURCE.'/'], ['resource' => 'https://different.example.test/mcp'], ['scope' => 'pos other'], ['scope' => ''], ['code_challenge_method' => 'plain']] as $bad) {
            $to = $this->actingAs($this->owner)->get($this->door($client, $bad, self::CHAT_BACK)[0])->assertRedirect()->headers->get('Location');
            parse_str(parse_url($to, PHP_URL_QUERY), $q);
            $this->assertArrayHasKey('error', $q);
            $this->assertArrayNotHasKey('code', $q);
            $this->assertSame('http://localhost', $q['iss']);
            $this->assertSame('st-1', $q['state']);
        }
        $other = $this->actingAs($this->other)->get($this->door($client, [], self::CHAT_BACK)[0])->assertForbidden();
        $this->assertStringNotContainsString('Yes, connect', $other->getContent());
        $payload = $this->consent($this->owner, $client);
        foreach ([['resource' => ''], ['resource' => self::RESOURCE.'/'], ['resource' => 'https://different.example.test/mcp'], ['code_verifier' => str_repeat('x', 64)], ['redirect_uri' => self::BACK], ['client_id' => 'different'], ['scope' => 'other']] as $bad) {
            $this->post('/mcp/token', $bad + $payload)->assertStatus(400);
        }
        $t = $this->post('/mcp/token', $payload)->assertOk()->assertJsonPath('scope', 'pos')->json();
        $link = DB::table('ra_connector_links')->where('assistant', 'chatgpt')->sole();
        $this->assertSame(self::RESOURCE, $link->resource);
        $this->assertSame('pos', $link->scope);
        $this->assertStringNotContainsString($t['access_token'], json_encode($link));
        $this->rpc($t['access_token'], 'ping')->assertOk();
        $renew = ['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $client, 'resource' => self::RESOURCE];
        $this->withoutHeader('Authorization');
        $this->post('/mcp/token', ['resource' => ''] + $renew)->assertStatus(400);
        $this->post('/mcp/token', ['resource' => self::RESOURCE.'/'] + $renew)->assertStatus(400);
        $this->post('/mcp/token', ['scope' => 'other'] + $renew)->assertStatus(400);
        $new = $this->post('/mcp/token', $renew)->assertOk()->json();
        $this->rpc($t['access_token'], 'ping')->assertStatus(401);
        $this->rpc($new['access_token'], 'ping')->assertOk();
        $this->withHeader('Authorization', 'Bearer '.$new['access_token'])->postJson('http://different.example.test/mcp', ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'ping'])->assertStatus(401);
        config(['ra_connector.assistants.chatgpt.redirects' => ['https://chatgpt.com/connector/oauth/new-id']]);
        $this->rpc($new['access_token'], 'ping')->assertStatus(401);
        config(['ra_connector.assistants.chatgpt.redirects' => [self::CHAT_BACK]]);
        DB::table('ra_connector_links')->where('id', $link->id)->update(['scope' => 'other']);
        $this->rpc($new['access_token'], 'ping')->assertStatus(401);
    }

    public function test_chatgpt_tools_are_filtered_at_both_list_and_call_and_claude_unchanged(): void
    {
        $this->configureChat();
        $t = $this->chatKeys($this->owner)['access_token'];
        $init = $this->rpc($t, 'initialize', ['protocolVersion' => '2025-11-25'])->assertOk()->json('result');
        $this->assertSame('2025-11-25', $init['protocolVersion']);
        $this->assertStringContainsString('Do not send messages, make payments', $init['instructions']);
        $names = array_column($this->rpc($t, 'tools/list')->assertOk()->json('result.tools'), 'name');
        $this->assertCount(14, $names);
        $this->assertContains('prepare_repair_booking', $names);
        foreach (['find_pos_pages', 'get_pos_job', 'open_pos_page', 'prepare_pos_form', 'prepare_pos_job'] as $forbidden) {
            $this->assertNotContains($forbidden, $names);
            $this->rpc($t, 'tools/call', ['name' => $forbidden, 'arguments' => ['job' => 'POST /pos/checkout']])->assertJsonPath('error.code', -32602);
        }
        $this->assertSame(0, DB::table('ra_connector_requests')->count());
        $claude = $this->key($this->owner);
        $this->assertSame(array_column(Tools::all(), 'name'), array_column($this->rpc($claude, 'tools/list')->assertOk()->json('result.tools'), 'name'));
    }

    public function test_shop_default_visibility_branch_and_safe_booking_journey(): void
    {
        $this->configureChat();
        $this->model('Apple', 'iPhone 13', ['LCD screen' => '89.99']);
        $this->model('Apple', 'iPhone 13', ['LCD screen' => '44.44'], $this->two);
        $this->customer('Our Sample');
        $theirs = $this->customer('Other Secret Sample', $this->two);
        $key = $this->chatKeys($this->owner)['access_token'];
        $till = $this->chatKeys($this->till)['access_token'];
        $this->assertFalse(Connector::sees((int) $this->shop->id, 'chatgpt'));
        $this->assertSame('Sample Phones', $this->tool($key, 'shop_info')['shop']);
        $this->assertTrue($this->tool($key, 'find_customers', ['words' => 'Our'])['_wrong']);
        $this->assertTrue($this->tool($till, 'switch_branch', ['branch_id' => $this->b->id])['_wrong']);
        $this->assertTrue($this->tool($key, 'switch_branch', ['branch_id' => $this->c->id])['_wrong']);
        $this->assertSame('£89.99', $this->tool($key, 'look_up_prices', ['words' => 'iPhone 13 screen'])['repairs'][0]['price']);
        $price = $this->tool($key, 'prepare_price_change', ['repairs' => [['model' => 'iPhone 13', 'repair' => 'screen', 'price' => '79.99']]]);
        $this->assertSame('yes_in_chat', $price['needs']);
        $this->assertSame(8999, $this->price('iPhone 13', 'LCD screen'));
        $this->assertTrue($this->tool($till, 'confirm_request', ['reference' => $price['reference'], 'words' => 'yes'])['_wrong']);
        $this->assertSame('done', $this->tool($key, 'confirm_request', ['reference' => $price['reference'], 'words' => 'yes please'])['status']);
        $this->assertSame(7999, $this->price('iPhone 13', 'LCD screen'));
        $r = $this->tool($key, 'prepare_repair_booking', ['model' => 'iPhone 13', 'repairs' => ['screen'], 'walk_in' => true, 'branch_id' => $this->a->id]);
        $this->assertSame('yes_in_chat', $r['needs']);
        $this->assertSame(0, DB::table('ra_repairs')->count());
        foreach ([1, 2] as $n) $this->assertSame('done', $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['status']);
        $this->assertSame(1, DB::table('ra_repairs')->where('ra_shop_id', $this->shop->id)->where('ra_branch_id', $this->a->id)->count());
        Connector::set($this->owner, 'chatgpt', 'see_data', true);
        $this->assertStringContainsString('Our Sample', json_encode($this->tool($key, 'find_customers', ['words' => 'Our'])));
        $this->assertStringNotContainsString('Other Secret Sample', json_encode($this->tool($key, 'find_customers', ['words' => 'Other'])));
        $this->assertTrue($this->tool($key, 'prepare_customer', ['customer_id' => $theirs, 'name' => 'Taken'])['_wrong']);
        Connector::set($this->owner, 'chatgpt', 'see_data', false);
        $this->assertTrue($this->tool($key, 'find_customers', ['words' => 'Our'])['_wrong']);
        Connector::set($this->owner, 'chatgpt', 'enabled', false);
        $this->rpc($key, 'ping')->assertStatus(401);
        $this->rpc($till, 'ping')->assertStatus(401);
    }
    public function test_a_chatgpt_retry_cannot_return_another_assistants_result(): void
    {
        $this->configureChat();
        $this->switches($this->shop, true, true);
        $this->model('Apple', 'iPhone 13', ['LCD screen' => '89.99']);
        $claude = $this->key($this->owner);
        $chat = $this->chatKeys($this->owner)['access_token'];
        $args = ['model' => 'iPhone 13', 'repairs' => ['screen'], 'walk_in' => true, 'branch_id' => $this->a->id];
        $r = $this->tool($claude, 'prepare_repair_booking', $args);
        $this->assertSame('done', $this->tool($claude, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['status']);
        $duplicate = $this->tool($chat, 'prepare_repair_booking', $args);
        $this->assertSame('done', $duplicate['status']);
        $this->assertArrayNotHasKey('reference', $duplicate);
        $this->assertArrayNotHasKey('result', $duplicate);
        $this->assertTrue($this->tool($chat, 'check_request', ['reference' => $r['reference']])['_wrong']);
        $this->assertSame(1, DB::table('ra_connector_requests')->count());
    }

}
