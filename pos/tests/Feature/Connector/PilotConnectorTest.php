<?php

namespace Tests\Feature\Connector;

use App\Models\User;
use App\Services\Connector\{Connector, PilotConnector};
use Illuminate\Support\Facades\{DB, Http};
use PHPUnit\Framework\Attributes\DataProvider;

final class PilotConnectorTest extends ConnectorCase
{
    public static function providers(): array
    {
        return [
            'Grok Custom' => ['grok', 'https://grok.example.test/callback', 'New Connector'],
            'Mistral Vibe Work 0' => ['mistral', 'https://mistral.example.test/callback', 'Custom MCP Connector · Keep manual approval on'],
            'Perplexity 0' => ['perplexity', 'https://www.perplexity.ai/rest/connections/oauth_callback', 'Add MCP connector · Per-member OAuth only'],
            'Perplexity 1' => ['perplexity', 'https://enterprise.perplexity.ai/rest/connections/oauth_callback', 'Add MCP connector · Per-member OAuth only'],
        ];
    }

    private function grant(User $user, string $redirect): array
    {
        $this->withoutHeader('Authorization');
        $client = $this->register($redirect);
        foreach (['scope' => 'pos extra', 'resource' => 'http://localhost/mcp/', 'state' => '', 'code_challenge_method' => 'plain'] as $field => $bad) {
            $to = $this->actingAs($user)->get($this->door($client, [$field => $bad], $redirect)[0])->assertRedirect()->headers->get('Location');
            $this->assertStringContainsString('error=', $to);
        }
        [$door, $verifier] = $this->door($client, [], $redirect);
        $page = $this->actingAs($user)->get($door)->assertOk()->assertSee('No saves');
        preg_match('/name="ask" value="([^"]+)"/', $page->getContent(), $m);
        $to = $this->post('/pos/connected-apps/allow', ['ask' => $m[1], 'yes' => '1'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith($redirect.'?', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $query);
        $this->assertSame('st-1', $query['state']);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $grant = ['grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => $redirect,
            'code_verifier' => $verifier, 'code' => $query['code'], 'resource' => 'http://localhost/mcp'];
        foreach (['resource' => '', 'scope' => 'admin', 'redirect_uri' => self::BACK, 'code_verifier' => str_repeat('a', 64)] as $field => $bad) {
            $this->post('/mcp/token', [$field => $bad] + $grant)->assertStatus(400);
        }
        $keys = $this->post('/mcp/token', $grant)->assertOk()->assertJsonPath('scope', 'pos')->json();
        return $keys + ['client_id' => $client];
    }

    #[DataProvider('providers')]
    public function test_native_profile(string $provider, string $redirect, string $setup): void
    {
        $shop = (string) $this->shop->id;
        $this->assertFalse(Connector::offered($shop, $provider));
        foreach ([$redirect.'/', $redirect.'?next=bad', 'https://invalid.example.test/', '*'] as $bad) {
            $this->assertSame('', PilotConnector::profile($provider, $shop, $bad)['shops']);
        }
        $profile = PilotConnector::profile($provider, $shop, $redirect);
        if (str_contains($redirect, '.example.test')) {
            $this->assertSame([], $profile['redirects']);
            $profile['shops'] = $shop;
            $profile['redirects'] = [$redirect];
        }
        config(["ra_connector.assistants.$provider" => $profile]);
        foreach ([[$redirect, self::BACK], [$redirect.'/'], [$redirect.'?next=bad']] as $bad) {
            $this->postJson('/mcp/register', ['redirect_uris' => $bad])->assertStatus(400);
        }
        $client = $this->register($redirect);
        $door = $this->door($client, [], $redirect)[0];
        $this->actingAs($this->owner)->get($door)->assertForbidden();
        Connector::set($this->owner, $provider, 'enabled', true);
        $this->actingAs($this->other)->get($door)->assertForbidden();
        $this->actingAs($this->owner)->get(route('ra.connector'))->assertOk()->assertSee($setup);
        $keys = $this->grant($this->owner, $redirect);
        $key = $keys['access_token'];
        $this->rpc($key, 'initialize')->assertOk()->assertJsonPath('result.instructions', PilotConnector::guide());
        $this->assertSame(['shop_info', 'preview_repair'], array_column($this->rpc($key, 'tools/list')->json('result.tools'), 'name'));
        $info = $this->tool($key, 'shop_info');
        $this->assertSame(['role', 'shop', 'branch_in_use', '_wrong'], array_keys($info));
        $this->assertSame($this->shop->name, $info['shop']);
        $args = ['device' => 'phone', 'service' => 'battery'];
        $this->assertFalse($this->tool($key, 'preview_repair', $args)['saved']);
        foreach (['shop' => $this->two->id, 'branch' => $this->c->id, 'server_url' => 'https://invalid.example.test', 'device' => 'synthetic-secret'] as $k => $v) {
            $this->assertTrue($this->tool($key, 'preview_repair', [$k => $v] + $args)['_wrong']);
        }
        foreach (['open_pos_page', 'prepare_price_change', 'confirm_request', 'send_message', 'refund', 'delete', 'find_customers'] as $tool) {
            $this->rpc($key, 'tools/call', ['name' => $tool])->assertJsonPath('error.code', -32602);
        }
        $cashier = $this->grant($this->till, $redirect)['access_token'];
        $this->assertSame($this->a->name, $this->tool($cashier, 'shop_info')['branch_in_use']['name']);
        $this->rpc($cashier, 'tools/call', ['name' => 'preview_repair', 'arguments' => $args])->assertJsonPath('error.code', -32602);
        config(["ra_connector.assistants.$provider.shops" => $shop.','.$this->two->id]);
        Connector::set($this->other, $provider, 'enabled', true);
        $other = $this->grant($this->other, $redirect)['access_token'];
        $this->assertSame($this->two->name, $this->tool($other, 'shop_info')['shop']);
        $this->withoutHeader('Authorization');
        $refresh = ['grant_type' => 'refresh_token', 'refresh_token' => $keys['refresh_token'], 'client_id' => $keys['client_id']];
        $this->post('/mcp/token', $refresh)->assertStatus(400);
        $new = $this->post('/mcp/token', $refresh + ['resource' => 'http://localhost/mcp'])->assertOk()->json('access_token');
        $this->rpc($new, 'ping')->assertOk();
        Connector::set($this->owner, $provider, 'enabled', false);
        $this->rpc($new, 'ping')->assertUnauthorized();
        $this->rpc($other, 'ping')->assertOk();
        config(["ra_connector.assistants.$provider.redirects" => []]);
        $this->rpc($other, 'ping')->assertUnauthorized();
        foreach ([$key, $keys['refresh_token'], 'synthetic-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, DB::table('ra_connector_log')->get()->toJson());
        }
        Http::assertNothingSent();
    }
}
