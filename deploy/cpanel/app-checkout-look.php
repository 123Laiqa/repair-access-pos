<?php
// Read-only: does this shop's owner get the everyday view in the Android app, and does checkout there carry the camera scan boxes? All rolled back. Usage: <pos> <shop>
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Http};
config(['session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']); Http::fake(fn () => Http::response('', 503));
$host = (string) config('ra_portals.staff_host'); $shop = (int) $argv[2];
echo 'camera scan switch '.(config('ra_camera_scan.enabled') ? 'ON' : 'off').', app pages switch covers shop '.(App\Services\RaAppWeb::on($shop) ? 'YES' : 'no').', look only '.(App\Services\RaMobileStaff::lookOnly($shop) ? 'yes' : 'no')."\n";
DB::beginTransaction();
try {
    foreach (App\Models\User::where('ra_shop_id', $shop)->where('ra_status', 'active')->orderBy('id')->get() as $u) {
        $t = 'ramob_'.Illuminate\Support\Str::random(48); $jar = [];
        DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $shop, 'user_id' => $u->id, 'token_hash' => hash('sha256', $t), 'credential_stamp' => App\Services\RaMobileStaff::stamp($u), 'device_name' => 'Server check', 'platform' => 'android', 'expires_at' => now()->addMinutes(9), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $ask = function (string $m, string $p, array $h = []) use ($kernel, $host, $app, &$jar) { $app['auth']->forgetGuards(); $r = $kernel->handle(Illuminate\Http\Request::create("https://$host$p", $m, [], $jar, [], $h)); foreach ($r->headers->getCookies() as $c) $jar[$c->getName()] = $c->getValue(); return $r; };
        $api = ['HTTP_AUTHORIZATION' => "Bearer $t", 'HTTP_ACCEPT' => 'application/json'];
        $a = json_decode($ask('GET', '/api/v1/staff/setup', $api)->getContent(), true)['app'] ?? []; $list = array_column(json_decode($ask('GET', '/api/v1/staff/pages', $api)->getContent(), true)['pages'] ?? [], 'path');
        $pass = json_decode($ask('POST', '/api/v1/staff/web-pass?to=/pos', $api)->getContent(), true)['pass'] ?? ''; $jar = []; $in = $ask('GET', '/pos/app-open', ['HTTP_X_RA_APP_PASS' => $pass])->getStatusCode();
        echo "$u->ra_role: everyday view ".(($a['pages'] ?? false) ? 'YES' : 'no').", app page opened $in, checkout in its list ".(in_array('/pos/checkout', $list, true) ? 'yes' : 'no: '.implode(' ', array_filter($list, fn ($x) => str_contains($x, 'check'))))."\n";
        foreach (['/pos/checkout', '/pos/repairs', '/pos/products'] as $p) { $r = $ask('GET', $p); $h = (string) $r->getContent(); preg_match_all('/<input[^>]*data-camera-scan[^>]*>/', $h, $m);
            echo "  $p {$r->getStatusCode()}".($r->headers->get('Location') ? ' to '.parse_url($r->headers->get('Location'), PHP_URL_PATH) : '').', scan script '.(str_contains($h, 'ra-camera-scan.js') ? 'YES' : 'no').', scan boxes '.count($m[0]).' ('.implode(', ', array_map(fn ($x) => preg_match('/\b(?:id|name)="([^"]+)"/', $x, $n) ? $n[1] : '?', array_slice($m[0], 0, 6))).'), camera rule "'.$r->headers->get('Permissions-Policy').'"'."\n"; }
    }
} catch (Throwable $e) { echo class_basename($e).' '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine()."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
echo "APPCHECKOUT=looked\n";
