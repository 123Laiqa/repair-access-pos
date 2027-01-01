<?php

namespace App\Http\Controllers;

use App\Services\Connector\{ChatGptConnector, Connector, Links, PilotConnector, Tools};
use App\Services\{RaPrivacyLock, RaWebsiteRenewal};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{Auth, RateLimiter};

/**
 * The connector's own addresses: where an assistant learns how to sign in, gets its keys and calls the tools (MCP, Streamable HTTP, answers as
 * plain JSON). No cookies and no session: a call is known only by its key. The rules live in App\Services\Connector, not here.
 */
class RaConnectorController extends Controller
{
    private const SPEAKS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private function open(): void
    {
        abort_unless(Connector::live(), 404);
    }

    private static function plain(array $d, int $status = 200): JsonResponse
    {
        return response()->json($d, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // ---- how to sign in ---------------------------------------------------------------------------------------

    /** RFC 9728 */
    public function resource(): JsonResponse
    {
        $this->open();
        return self::plain(['resource' => Connector::url(), 'authorization_servers' => [Connector::base()], 'scopes_supported' => ['pos'], 'bearer_methods_supported' => ['header'], 'resource_name' => 'Repair Access POS']);
    }

    /** RFC 8414 */
    public function server(): JsonResponse
    {
        $this->open(); $b = Connector::base();
        return self::plain(['issuer' => $b, 'authorization_endpoint' => $b.'/pos/connected-apps/authorize', 'token_endpoint' => $b.'/mcp/token', 'registration_endpoint' => $b.'/mcp/register', 'revocation_endpoint' => $b.'/mcp/revoke',
            'response_types_supported' => ['code'], 'response_modes_supported' => ['query'], 'grant_types_supported' => ['authorization_code', 'refresh_token'], 'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'], 'revocation_endpoint_auth_methods_supported' => ['none'], 'scopes_supported' => ['pos'], 'authorization_response_iss_parameter_supported' => true]);
    }

    /** RFC 7591. Registering gives access to nothing: a person still has to sign in and say yes. */
    public function register(Request $r): JsonResponse
    {
        $this->open();
        $to = $r->json('redirect_uris'); $name = $r->json('client_name');
        $c = is_array($to) ? Links::register(is_string($name) ? $name : '', array_values($to)) : null;
        if (!$c) return self::plain(['error' => 'invalid_redirect_uri', 'error_description' => 'That address may not receive a sign-in here.'], 400);
        return self::plain(['client_id' => $c->client_id, 'client_id_issued_at' => now()->timestamp, 'client_name' => $c->name, 'redirect_uris' => json_decode($c->redirects, true),
            'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'token_endpoint_auth_method' => 'none', 'scope' => 'pos'], 201);
    }

    public function token(Request $r): JsonResponse
    {
        $this->open();
        $f = fn (string $k) => is_string($v = $r->request->get($k)) ? $v : '';
        $for = $f('resource');
        if ($for !== '' && rtrim($for, '/') !== Connector::url()) return self::plain(['error' => 'invalid_target', 'error_description' => 'That is not this connector.'], 400);
        $keys = match ($f('grant_type')) {
            'authorization_code' => Links::swap($f('code'), $f('client_id'), $f('redirect_uri'), $f('code_verifier'), $for, $f('scope')),
            'refresh_token' => Links::renew($f('refresh_token'), $f('client_id'), $for, $f('scope')),
            default => false,
        };
        if ($keys === false) return self::plain(['error' => 'unsupported_grant_type'], 400);
        return $keys ? self::plain($keys) : self::plain(['error' => 'invalid_grant', 'error_description' => 'Connect again from the assistant.'], 400);
    }

    /** RFC 7009: the answer is the same whether the key was known or not. */
    public function revoke(Request $r): JsonResponse
    {
        $this->open();
        if (is_string($t = $r->request->get('token'))) Links::giveBack($t);
        return self::plain([]);
    }

    // ---- the tools --------------------------------------------------------------------------------------------

    public function mcp(Request $r)
    {
        $this->open();
        if (!$r->isMethod('POST')) return self::plain(['error' => 'Only POST here.'], 405)->header('Allow', 'POST'); // no stream from our side, no session to end
        RaPrivacyLock::flush(); RaWebsiteRenewal::flush();
        $who = Links::who($r->bearerToken());
        if ($who && Connector::scoped($who[1]->assistant) && !ChatGptConnector::exactResource($r->getSchemeAndHttpHost().$r->getPathInfo())) $who = null;
        if (!$who) return self::plain(['error' => 'invalid_token', 'error_description' => 'Connect again.'], 401)
            ->header('WWW-Authenticate', 'Bearer '.($r->bearerToken() ? 'error="invalid_token", ' : '').'resource_metadata="'.Connector::page('/.well-known/oauth-protected-resource/mcp').'", scope="pos"');
        [$u, $link] = $who;
        if (RateLimiter::tooManyAttempts($k = 'connector:'.$link->id, (int) config('ra_connector.per_minute'))) return self::plain(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32000, 'message' => 'Too many calls. Wait a minute.']], 429)->header('Retry-After', (string) RateLimiter::availableIn($k));
        RateLimiter::hit($k, 60);
        $m = json_decode((string) $r->getContent(), true, 64);
        if (!is_array($m)) return $this->wrong(null, -32700, 'That was not JSON.', 400);
        if (array_is_list($m) || ($m['jsonrpc'] ?? null) !== '2.0' || !is_string($m['method'] ?? null)) return $this->wrong(null, -32600, 'One JSON-RPC message at a time.', 400);
        if (!array_key_exists('id', $m)) return response('', 202); // a note, such as notifications/initialized
        $id = is_string($m['id']) || is_int($m['id']) ? $m['id'] : null; $p = is_array($m['params'] ?? null) ? $m['params'] : [];
        if ($id === null) return $this->wrong(null, -32600, 'The id is missing.', 400);

        // The page code reads who is signed in from here, as on any POS page.
        Auth::setUser($u);
        $pilot = PilotConnector::supports($link->assistant);
        if ($pilot && $m['method'] === 'tools/call' && array_key_exists('arguments', $p) && !is_array($p['arguments'])) {
            return $this->wrong($id, -32602, 'Invalid arguments.');
        }
        $available = $pilot ? PilotConnector::tools($u) : ($link->assistant === 'chatgpt' ? ChatGptConnector::tools() : Tools::all());
        return match ($m['method']) {
            'initialize' => $this->right($id, ['protocolVersion' => in_array($p['protocolVersion'] ?? null, self::SPEAKS, true) ? $p['protocolVersion'] : self::SPEAKS[0], 'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => 'repair-access-pos', 'title' => 'Repair Access POS', 'version' => (string) config('ra_connector.version')], 'instructions' => $pilot ? PilotConnector::guide() : ($link->assistant === 'chatgpt' ? ChatGptConnector::guide() : Tools::guide())]),
            'ping' => $this->right($id, (object) []),
            'tools/list' => $this->right($id, ['tools' => $available]),
            'tools/call' => $this->call($id, $p, new Tools($u, $link), $available),
            default => $this->wrong($id, -32601, 'This connector does not do that.'),
        };
    }

    private function call(string|int $id, array $p, Tools $tools, array $available): JsonResponse
    {
        $name = $p['name'] ?? null; $a = $p['arguments'] ?? [];
        if (!is_string($name) || !in_array($name, array_column($available, 'name'), true)) return $this->wrong($id, -32602, 'There is no such tool.');
        try {
            [$out, $bad] = $tools->call($name, is_array($a) ? $a : []);
        } catch (\Throwable $e) {
            report($e);
            [$out, $bad] = [['refused' => 'The POS had a problem with that. If it was a save, call check_request before trying again.'], true];
        }
        return $this->right($id, ['content' => [['type' => 'text', 'text' => json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR)]], 'isError' => $bad]);
    }

    private function right(string|int $id, mixed $result): JsonResponse
    {
        return self::plain(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    private function wrong(string|int|null $id, int $code, string $say, int $status = 200): JsonResponse
    {
        return self::plain(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $say]], $status);
    }
}
