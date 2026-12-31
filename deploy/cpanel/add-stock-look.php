<?php
// Read-only: the Add stock page inside the Android app, as each shop's owner, and its camera boxes. All rolled back. Usage: <pos> <shop,...>
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Http};
config(['session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']); Http::fake(fn () => Http::response('', 503)); $host = (string) config('ra_portals.staff_host'); $bad = 0;
foreach (explode(',', $argv[2]) as $shop) { DB::beginTransaction();
    try {
        $u = App\Models\User::where('ra_shop_id', (int) $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first(); if (!$u) { echo "$shop: no owner\n"; continue; }
        $t = 'ramob_'.Illuminate\Support\Str::random(48); $jar = [];
        DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $shop, 'user_id' => $u->id, 'token_hash' => hash('sha256', $t), 'credential_stamp' => App\Services\RaMobileStaff::stamp($u), 'device_name' => 'Server check', 'platform' => 'android', 'expires_at' => now()->addMinutes(9), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $ask = function (string $m, string $p, array $h = []) use ($kernel, $host, $app, &$jar) { $app['auth']->forgetGuards(); $r = $kernel->handle(Illuminate\Http\Request::create("https://$host$p", $m, [], $jar, [], $h)); foreach ($r->headers->getCookies() as $c) $jar[$c->getName()] = $c->getValue(); return $r; };
        $pass = json_decode($ask('POST', '/api/v1/staff/web-pass?to=/pos', ['HTTP_AUTHORIZATION' => "Bearer $t", 'HTTP_ACCEPT' => 'application/json'])->getContent(), true)['pass'] ?? ''; $jar = []; $ask('GET', '/pos/app-open', ['HTTP_X_RA_APP_PASS' => $pass]);
        $p = route('ra.stock-wizard', [], false); $has = fn ($r, $id) => (bool) preg_match('/id="'.$id.'"[^>]*data-camera-scan/', (string) $r->getContent());
        $one = $ask('GET', $p); $made = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Server Check Phone', 'sku' => 'SRV-CHECK-'.random_int(1e6, 9e6), 'price_pence' => 100, 'serialized' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $two = $ask('GET', "$p?product=$made"); $ok = $one->getStatusCode() === 200 && $has($one, 'sw-q') && $has($two, 'sw-serials') && str_contains((string) $one->getContent(), 'ra-camera-scan.js'); $bad += $ok ? 0 : 1;
        echo "$shop: Add stock {$one->getStatusCode()}, camera on product box ".($has($one, 'sw-q') ? 'YES' : 'no').", step 2 {$two->getStatusCode()}, camera on IMEI box ".($has($two, 'sw-serials') ? 'YES' : 'no').', scan script '.(str_contains((string) $one->getContent(), 'ra-camera-scan.js') ? 'YES' : 'no')."\n";
    } catch (Throwable $e) { $bad++; echo "$shop: ".class_basename($e).' '.substr($e->getMessage(), 0, 160)."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
}
echo $bad ? "ADDSTOCK=look ($bad)\n" : "ADDSTOCK=works\n";
