<?php
// Read-only: opens every page of the phone app's own list the way the app does, for the shops named, and says which ones still name Eva; then
// that her own addresses are refused there and still open on the web. Everything happens inside a transaction that is always rolled back, and
// nothing leaves the server (no email, no other website). Prints page addresses and counts; words only for the made-up shops 24 and 25.
// Usage: php phone-eva-check.php /path/to/pos 25 24 23
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(["cache.default" => "array"]); // its own memory: 30 Dec 2026, this check held the shared cache table and a live page waited too long
use Illuminate\Support\Facades\{DB, Http};
config(['session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']); Http::fake(fn () => Http::response('', 503));
$host = preg_replace('/[^a-z0-9.-]/', '', (string) config('ra_portals.staff_host')) ?: (string) parse_url((string) config('app.url'), PHP_URL_HOST);
$bad = 0; $word = getenv('WORD') ?: 'Eva'; // or AI: which pages speak of any AI
foreach (array_slice($argv, 2) as $shop) {
    DB::beginTransaction();
    try {
        $u = App\Models\User::where('ra_shop_id', (int) $shop)->whereIn('ra_role', ['owner', 'manager'])->where('ra_status', 'active')->orderByRaw("ra_role = 'owner' desc")->orderBy('id')->first();
        if (!$u) { echo "shop $shop: no owner or manager\n"; continue; }
        $t = 'ramob_'.Illuminate\Support\Str::random(48); $jar = [];
        DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'token_hash' => hash('sha256', $t), 'credential_stamp' => App\Services\RaMobileStaff::stamp($u), 'device_name' => 'Server check', 'platform' => 'android',
            'expires_at' => now()->addMinutes(9), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $ask = function (string $m, string $p, array $head = []) use ($kernel, $host, $app, &$jar) {
            $app['auth']->forgetGuards();
            $r = $kernel->handle(Illuminate\Http\Request::create("https://$host$p", $m, [], $jar, [], $head));
            foreach ($r->headers->getCookies() as $c) $jar[$c->getName()] = $c->getValue();
            return $r;
        };
        $api = ['HTTP_AUTHORIZATION' => "Bearer $t", 'HTTP_ACCEPT' => 'application/json'];
        if (getenv('APP') === 'eva') $api['HTTP_X_RA_APP'] = 'eva'; // as an Android version built with her
        $a = json_decode($ask('GET', '/api/v1/staff/setup', $api)->getContent(), true)['app'] ?? [];
        $said = $ask('GET', '/api/v1/staff/pages', $api)->getContent(); $list = array_column(json_decode($said, true)['pages'] ?? [], 'path');
        $pass = json_decode($ask('POST', '/api/v1/staff/web-pass?to=/pos', $api)->getContent(), true)['pass'] ?? '';
        $jar = []; $in = $ask('GET', '/pos/app-open', ['HTTP_X_RA_APP_PASS' => $pass])->getStatusCode();
        echo "shop $shop ($u->ra_role): Eva in the app ".(($a['eva'] ?? false) ? 'YES' : 'no').', look only '.(($a['look'] ?? false) ? 'yes' : 'no').", app page opened $in, ".count($list).' pages listed, list names her: '.(preg_match('/\beva\b/i', $said) ? 'YES' : 'no')."\n";
        if (getenv('APP') === 'eva') { // she should be there: her pages open, and where a shop pays us stays out
            $page = $ask('GET', '/pos/agent'); $her = $page->getStatusCode(); $boot = preg_match('/id="ra-chat-boot">(.*?)<\/script>/s', (string) $page->getContent(), $b) ? json_decode($b[1], true) : []; echo '  minutes left in the app: calls '.intdiv((int) ($boot['left']['live']['seconds'] ?? 0), 60).', push to talk '.intdiv((int) ($boot['left']['ptt']['seconds'] ?? 0), 60).', typed jobs '.(!empty($boot['typed']) ? 'yes' : 'no')."\n"; $pay = $ask('GET', '/pos/billing')->getStatusCode(); echo "  her page $her, billing $pay\n";
            if ($her !== 200 || $pay !== 403 || !($a['eva'] ?? false)) $bad++;
            continue;
        }
        $open = 0; $other = []; $named = [];
        foreach (['/pos', ...$list] as $p) {
            $r = $ask('GET', $p); $c = $r->getStatusCode(); if ($c !== 200) { $other[$c] = ($other[$c] ?? 0) + 1; if ($c >= 500) echo "  $p answered $c\n"; continue; }
            $open++; $h = preg_replace(['~<(style|script)\b.*?</\1>~is', '~<!--.*?-->~s'], ' ', (string) $r->getContent());
            preg_match_all('~\b(?:aria-label|title|placeholder|alt)="([^"]*)"~i', $h, $m);
            if (preg_match("/.{0,50}\\b$word\\b.{0,50}/", html_entity_decode(strip_tags($h).' '.implode(' ', $m[1]), ENT_QUOTES), $x)) $named[$p] = in_array((int) $shop, [24, 25], true) ? trim($x[0]) : '';
        }
        echo "  read $open pages, others ".json_encode($other).", naming $word: ".count($named)."\n"; foreach ($named as $p => $x) echo "    $p $x\n"; $bad += count($named);
        $web = fn (string $c) => ($c)::{$c === App\Services\AgentPro\EvaVoice::class ? 'inChat' : ($c === App\Services\AgentChat\RaAgentChat::class ? 'for' : 'on')}($u) ? 'yes' : 'no';
        app()->instance('request', Illuminate\Http\Request::create("https://$host/pos")); // the same person on the web
        echo '  on the web: chat '.$web(App\Services\AgentChat\RaAgentChat::class).', calls '.$web(App\Services\AgentPro\EvaVoice::class).', reminders '.$web(App\Services\AgentPro\EvaReminders::class)."\n";
        $no = []; foreach (['/pos/agent', '/pos/eva', '/pos/eva/alerts', '/pos/ai-usage', '/pos/billing', '/pos/videos', '/pos/growth', '/pos/ai-feature-chat', '/pos/marketing/studio', '/pos/marketing/designs'] as $p) $no[] = $ask('GET', $p)->getStatusCode();
        echo '  addresses left out of the app: '.implode(' ', $no)." (403 = refused)\n"; if (array_unique($no) !== [403]) $bad++;
    } catch (Throwable $e) { $bad++; echo "shop $shop: ".class_basename($e).' at '.basename($e->getFile()).':'.$e->getLine()."\n"; }
    finally { while (DB::transactionLevel()) DB::rollBack(); }
}
echo $bad ? "PHONEEVA=look ($bad)\n" : "PHONEEVA=none\n";
