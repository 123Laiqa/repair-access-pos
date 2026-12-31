<?php
// Read-only: the "Find a page" box in AI view per shop, as its owner. All rolled back. Usage: <pos> <shop,...> [forced]
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Http};
config(['session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']); Http::fake(fn () => Http::response('', 503));
if (($argv[3] ?? '') === 'forced') config(['ra_agent_chat.find_shops' => '44']); $host = (string) config('ra_portals.staff_host'); $bad = 0; echo 'switch in use: '.config('ra_agent_chat.find_shops')."\n";
foreach (explode(',', $argv[2]) as $shop) { DB::beginTransaction();
    try {
        $u = App\Models\User::where('ra_shop_id', (int) $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first(); if (!$u) { echo "$shop: no owner\n"; continue; }
        $t = 'ramob_'.Illuminate\Support\Str::random(48); $jar = [];
        DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $shop, 'user_id' => $u->id, 'token_hash' => hash('sha256', $t), 'credential_stamp' => App\Services\RaMobileStaff::stamp($u), 'device_name' => 'Server check', 'platform' => 'android', 'expires_at' => now()->addMinutes(9), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $ask = function (string $m, string $p, array $h = []) use ($kernel, $host, $app, &$jar) { $app['auth']->forgetGuards(); $r = $kernel->handle(Illuminate\Http\Request::create("https://$host$p", $m, [], $jar, [], $h)); foreach ($r->headers->getCookies() as $c) $jar[$c->getName()] = $c->getValue(); return $r; };
        $pass = json_decode($ask('POST', '/api/v1/staff/web-pass?to=/pos', ['HTTP_AUTHORIZATION' => "Bearer $t", 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RA_APP' => 'eva'])->getContent(), true)['pass'] ?? ''; $jar = []; $e = ['HTTP_X_RA_APP' => 'eva']; $ask('GET', '/pos/app-open', $e + ['HTTP_X_RA_APP_PASS' => $pass]);
        $r = $ask('GET', '/pos/agent', $e); $has = str_contains((string) $r->getContent(), 'id="ap-find-q"'); $l = $ask('GET', route('ra.find_pages', [], false), $e + ['HTTP_ACCEPT' => 'application/json']); $items = json_decode($l->getContent(), true)['items'] ?? [];
        echo "$shop: AI view {$r->getStatusCode()}, search box ".($has ? 'YES' : 'no').", list {$l->getStatusCode()} with ".count($items).' entries, customers '.count(array_filter($items, fn ($i) => stripos($i['label'], 'customer') !== false)).', stock '.count(array_filter($items, fn ($i) => stripos($i['label'], 'stock') !== false))."\n";
        if ($r->getStatusCode() === 200 && $has !== App\Services\AgentChat\RaAgentChat::finds((int) $shop)) $bad++; if ((int) $shop === 44 && (!$has || !$items)) $bad++;
    } catch (Throwable $e) { $bad++; echo "$shop: ".class_basename($e).' at '.basename($e->getFile()).':'.$e->getLine()."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
}
echo $bad ? "AIFIND=look ($bad)\n" : "AIFIND=works\n";
