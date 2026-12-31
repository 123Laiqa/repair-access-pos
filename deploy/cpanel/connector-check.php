<?php
// The assistant connector on the live system: the public addresses, who is offered it, and one whole connection rehearsed as the shop's owner and rolled back.
// Prints yes/no and numbers only, never a key, a name or a record. Usage: <pos> <shop to rehearse> <shops that must not have it,...> [forced: the switch counts as on for this run only]
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\Connector\Connector; use Illuminate\Http\Request; use Illuminate\Support\Facades\{Auth, DB, Http, Mail}; use Illuminate\Support\Str;
config(['session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']); Http::fake(fn () => Http::response('', 503)); Mail::fake();
$shop = (int) $argv[2]; if (($argv[4] ?? '') === 'forced') config(['ra_connector.assistants.claude.shops' => (string) $shop]);
$host = (string) config('ra_portals.staff_host') ?: 'localhost'; $bad = 0; $back = 'https://claude.ai/api/mcp/auth_callback';
$see = function (string $what, bool $ok, string $more = '') use (&$bad) { echo ($ok ? 'ok   ' : 'LOOK ').$what.($more !== '' ? ": $more" : '')."\n"; $bad += $ok ? 0 : 1; };
$owner = fn (int $id) => App\Models\User::where('ra_shop_id', $id)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
$web = function (?App\Models\User $u, string $m, string $p, array $d = [], array $h = [], ?string $body = null) use ($kernel, $host, $app) {
    $app['auth']->forgetGuards(); $s = app('session')->driver('array'); $s->flush(); $s->setId(null);
    $r = Request::create("https://$host$p", $m, $d, [], [], $h, $body);
    if ($u) { Auth::guard('web')->setUser($u); $s->start(); $s->put('ra_mfa_passed', $u->id); if ($m === 'POST') $r->request->set('_token', $s->token()); $r->setLaravelSession($s); }
    return $kernel->handle($r);
};
echo 'Claude on for: '.(config('ra_connector.assistants.claude.shops') ?: 'nobody').', ChatGPT on for: '.(config('ra_connector.assistants.chatgpt.shops') ?: 'nobody').', own-computer programs: '.(config('ra_connector.loopback') ? 'YES' : 'no').', address: '.Connector::url()."\n";
$count = fn () => array_map(fn ($t) => DB::table($t)->count(), ['ra_connector_clients', 'ra_connector_codes', 'ra_connector_links', 'ra_connector_requests', 'ra_connector_shops']); $before = $count();
DB::beginTransaction();
try {
    foreach (array_filter(explode(',', $argv[3])) as $no) { if (!$o = $owner((int) $no)) continue; $x = $web($o, 'GET', '/pos/connected-apps')->getStatusCode(); $see("shop $no does not have it", $x === 404 && Connector::offers($o) === [], (string) $x); }
    $x = $web(null, 'GET', '/.well-known/oauth-protected-resource/mcp'); $see('how to sign in', $x->getStatusCode() === 200 && (json_decode($x->getContent(), true)['resource'] ?? '') === Connector::url(), (string) $x->getStatusCode());
    $x = $web(null, 'POST', '/mcp', [], ['CONTENT_TYPE' => 'application/json'], '{}'); $see('a call without a key is refused', $x->getStatusCode() === 401 && $x->headers->has('WWW-Authenticate'), (string) $x->getStatusCode());
    $u = $owner($shop); $see('its Plugins page has the card', str_contains((string) $web($u, 'GET', '/pos/manage-features')->getContent(), 'pl-connector-claude'));
    foreach ([['enabled', true]] as [$w, $to]) $x = $web($u, 'POST', '/pos/connected-apps/switch', ['assistant' => 'claude', 'what' => $w, 'to' => $to ? '1' : '0']); $see('Turn on', Connector::on($shop, 'claude'), (string) $x->getStatusCode());
    $see('its Connected apps page', ($x = $web($u, 'GET', '/pos/connected-apps')->getStatusCode()) === 200, (string) $x);
    $c = json_decode($web(null, 'POST', '/mcp/register', [], ['CONTENT_TYPE' => 'application/json'], json_encode(['client_name' => 'Server check', 'redirect_uris' => [$back]]))->getContent(), true)['client_id'] ?? ''; $see('a program can register', $c !== '');
    $x = $web(null, 'POST', '/mcp/register', [], ['CONTENT_TYPE' => 'application/json'], json_encode(['client_name' => 'Other', 'redirect_uris' => ['https://example.test/back']])); $see('any other address is refused', $x->getStatusCode() === 400);
    $v = Str::random(64); $q = http_build_query(['response_type' => 'code', 'client_id' => $c, 'redirect_uri' => $back, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $v, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'state' => 's', 'resource' => Connector::url()]);
    $x = $web(null, 'GET', "/pos/connected-apps/authorize?$q"); $see('without a login it goes to sign-in', $x->getStatusCode() === 302 && str_contains((string) $x->headers->get('Location'), 'login'));
    $x = $web($u, 'GET', "/pos/connected-apps/authorize?$q"); preg_match('/name="ask" value="([^"]+)"/', (string) $x->getContent(), $m); $see('the Yes, connect page', $x->getStatusCode() === 200 && isset($m[1]), (string) $x->getStatusCode());
    $x = $web($u, 'POST', '/pos/connected-apps/allow', ['ask' => html_entity_decode($m[1] ?? ''), 'yes' => '1']); parse_str((string) parse_url((string) $x->headers->get('Location'), PHP_URL_QUERY), $got); $see('yes goes back to Claude', str_starts_with((string) $x->headers->get('Location'), $back.'?') && isset($got['code']), (string) $x->getStatusCode());
    $k = json_decode($web(null, 'POST', '/mcp/token', ['grant_type' => 'authorization_code', 'code' => $got['code'] ?? '', 'client_id' => $c, 'redirect_uri' => $back, 'code_verifier' => $v, 'resource' => Connector::url()])->getContent(), true)['access_token'] ?? ''; $see('it gets its key', $k !== '');
    $rpc = fn (string $method, array $p = []) => json_decode($web(null, 'POST', '/mcp', [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $k"], json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $p]))->getContent(), true)['result'] ?? [];
    $tool = function (string $n, array $a = []) use ($rpc) { $r = $rpc('tools/call', ['name' => $n, 'arguments' => (object) $a]); return [json_decode($r['content'][0]['text'] ?? '[]', true) ?: [], $r['isError'] ?? true]; };
    $see('it says hello', isset($rpc('initialize', ['protocolVersion' => '2025-06-18'])['serverInfo'])); $see('its list of tools', ($n = count($rpc('tools/list')['tools'] ?? [])) > 10, (string) $n);
    foreach ([['shop_info', []], ['find_pos_pages', ['words' => 'opening hours']], ['open_pos_page', ['address' => '/pos/customers']], ['look_up_prices', ['words' => 'iPhone 13 screen']], ['look_up_stock', ['words' => 'case']], ['sales_summary', []]] as [$t, $a]) { [$o, $wrong] = $tool($t, $a); $see("tool $t", !$wrong && $o); }
    $people = DB::table('ra_customers')->where('ra_shop_id', $shop)->count(); [$o] = $tool('prepare_customer', ['name' => 'Server Check Person', 'phone' => '07700 900987']); $ref = $o['reference'] ?? '';
    $see('a save waits for a yes', $ref !== '' && ($o['status'] ?? '') === 'waiting' && DB::table('ra_customers')->where('ra_shop_id', $shop)->count() === $people);
    [$o] = $tool('cancel_request', ['reference' => $ref]); $see('and can be dropped', ($o['status'] ?? '') === 'declined' && DB::table('ra_customers')->where('ra_shop_id', $shop)->count() === $people);
    $web($u, 'POST', '/pos/connected-apps/switch', ['assistant' => 'claude', 'what' => 'enabled', 'to' => '0']); $see('Turn off ends it at once', $rpc('ping') === [] && $web(null, 'POST', '/mcp', [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $k"], '{}')->getStatusCode() === 401);
} catch (Throwable $e) { $see('stopped', false, class_basename($e).' at '.basename($e->getFile()).':'.$e->getLine()); } finally { while (DB::transactionLevel()) DB::rollBack(); }
$see('nothing left behind', $count() === $before);
echo $bad ? "CONNECTOR=look ($bad)\n" : "CONNECTOR=works\n";
