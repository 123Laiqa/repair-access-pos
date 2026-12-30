<?php
// Read-only: what the phone app gets for each shop named, and that a look-only shop is refused changes. A phone sign-in is made inside a
// transaction that is always rolled back. The change it tries has a made-up name, so nothing could happen even without the block.
// Prints counts and yes/no; never a customer, price or address. Usage: php phone-view-check.php /path/to/app 23 24 3
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(["cache.default" => "array"]); // its own memory: 30 Dec 2026, this check held the shared cache table and a live page waited too long
use Illuminate\Support\Facades\DB;
$host = preg_replace('/[^a-z0-9.-]/', '', (string) config('ra_portals.staff_host')) ?: (string) parse_url((string) config('app.url'), PHP_URL_HOST);
foreach (array_slice($argv, 2) as $shop) {
    DB::beginTransaction();
    try {
        $u = App\Models\User::where('ra_shop_id', (int) $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
        if (!$u) { echo "shop $shop: no owner\n"; continue; }
        $t = 'ramob_'.Illuminate\Support\Str::random(48);
        DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'token_hash' => hash('sha256', $t), 'credential_stamp' => App\Services\RaMobileStaff::stamp($u), 'device_name' => 'Server check', 'platform' => 'android',
            'expires_at' => now()->addMinutes(5), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $ask = function (string $m, string $p) use ($kernel, $host, $t, $app) {
            $app['auth']->forgetGuards(); $at = microtime(true);
            $r = $kernel->handle(Illuminate\Http\Request::create("https://$host/api/v1/staff$p", $m, [], [], [], ['HTTP_AUTHORIZATION' => "Bearer $t", 'HTTP_ACCEPT' => 'application/json']));
            return [$r->getStatusCode(), json_decode($r->getContent(), true) ?: [], round(microtime(true) - $at, 1)];
        };
        [$c, $s] = $ask('GET', '/setup'); $desk = $s['desk'] ?? null;
        echo "shop $shop: setup $c | own dashboard ".($desk ? 'yes, '.($desk['practice'] ? 'practice records' : 'real records').', changes offered '.($desk['changes'] ? 'yes' : 'no') : 'no, usual app')."\n";
        $app2 = $s['app'] ?? []; echo '  in the app: POS pages '.(($app2['pages'] ?? false) ? 'yes' : 'no').', Eva '.(($app2['eva'] ?? false) ? 'yes' : 'no').', look only '.(($app2['look'] ?? false) ? 'yes' : 'no')."\n";
        if ($app2['pages'] ?? false) { [$c, $d, $sec] = $ask('GET', '/pages'); echo "  list of pages $c in {$sec}s | ".count($d['pages'] ?? [])." pages\n"; [$c, $d] = $ask('POST', '/web-pass?to=/pos/agent'); echo "  pass for a page $c ".(isset($d['pass']) ? 'given' : 'none')."\n"; }
        $trade = $s['trade'] ?? null; echo '  phone trader view '.($trade ? 'yes, '.count($trade['menu']).' menu sections, up to '.$trade['max'].' phones' : 'no').', its first page '.$ask('GET', '/trade/home')[0]."\n";
        if ($trade) { $out = []; foreach (['stock', 'stock?by=model', 'deliveries?state=open', 'add', 'move', 'return/customer', 'sale', 'drafts', 'sales', 'tradein', 'repairs', 'repair-new', 'handover', 'accounts', 'pay?way=in', 'day'] as $p) { [$c, $d, $sec] = $ask('GET', "/trade/$p"); $out[] = "$p $c {$sec}s".(isset($d['branches']) ? ' branches '.count(array_filter(array_column($d['branches'], 'id'))) : ''); } echo '  '.implode(' | ', $out)."\n"; }
        if ($desk) {
            [$c, $d, $sec] = $ask('GET', '/desk'); echo "  first page $c in {$sec}s | orders ".count($d['orders'] ?? []).', approvals '.count($d['verify'] ?? []).', devices '.count($d['logins'] ?? []).', tickets '.count($d['tickets'] ?? []).(isset($d['error']) ? ' | '.$d['error'] : '')."\n";
            [$c, $d, $sec] = $ask('GET', '/desk/prices'); echo "  prices $c in {$sec}s | models ".count($d['models'] ?? [])."\n";
        }
        foreach (['/desk/do/server-check', '/sales', '/repairs/0/status'] as $p) { if (!App\Services\RaMobileStaff::lookOnly((int) $shop)) continue; [$c, $d] = $ask('POST', $p); echo "  change $p: $c ".($d['error'] ?? '')."\n"; }
    } finally { DB::rollBack(); }
}
