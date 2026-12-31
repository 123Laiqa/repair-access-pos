<?php
// The New customer button at checkout, tried on the live database with a made-up person and then rolled back. Usage: <pos> <shop,...> [forced: listed shops count as switched on for this run only]
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{Auth, DB, Http};
config(['session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']); Http::fake(fn () => Http::response('', 503)); Illuminate\Support\Facades\Mail::fake();
if (($argv[3] ?? '') === 'forced') config(['ra_checkout_customers.shops' => '44']); $host = (string) config('ra_portals.staff_host'); $bad = 0; echo 'switch in use: '.config('ra_checkout_customers.shops')."\n";
foreach (explode(',', $argv[2]) as $shop) { $n = DB::table('ra_customers')->where('ra_shop_id', $shop)->count(); DB::beginTransaction();
    try {
        $u = App\Models\User::where('ra_shop_id', (int) $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first(); if (!$u) { echo "$shop: no owner\n"; continue; }
        $t = 'ramob_'.Illuminate\Support\Str::random(48); $jar = [];
        DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $shop, 'user_id' => $u->id, 'token_hash' => hash('sha256', $t), 'credential_stamp' => App\Services\RaMobileStaff::stamp($u), 'device_name' => 'Server check', 'platform' => 'android', 'expires_at' => now()->addMinutes(9), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $ask = function (string $m, string $p, array $h = [], array $d = []) use ($kernel, $host, $app, &$jar) { $app['auth']->forgetGuards(); $r = $kernel->handle(Illuminate\Http\Request::create("https://$host$p", $m, $d, $jar, [], $h)); foreach ($r->headers->getCookies() as $c) $jar[$c->getName()] = $c->getValue(); return $r; };
        $pass = json_decode($ask('POST', '/api/v1/staff/web-pass?to=/pos', ['HTTP_AUTHORIZATION' => "Bearer $t", 'HTTP_ACCEPT' => 'application/json'])->getContent(), true)['pass'] ?? ''; $jar = []; $ask('GET', '/pos/app-open', ['HTTP_X_RA_APP_PASS' => $pass]);
        $r = $ask('GET', '/pos/checkout'); $h = (string) $r->getContent(); $new = str_contains($h, 'data-cust="new"'); $tok = preg_match('/name="_token"[^>]*value="([^"]+)"/', $h, $x) ? $x[1] : '';
        $j = ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $tok]; $s = $ask('GET', '/pos/checkout/customers?q=a', $j);
        echo "$shop: checkout {$r->getStatusCode()}, New customer button ".($new ? 'YES' : 'no').", search {$s->getStatusCode()}";
        if ($new) { $p = ['name' => 'Server Check Person', 'phone' => '07700 900987', 'notes' => 'Check note', 'address' => '1 Check Street', 'customer_source' => array_key_first(App\Services\Customers\RaCustomerSources::choices()), 'customer_request_key' => (string) Illuminate\Support\Str::uuid()]; $c = $ask('POST', '/pos/checkout/customers', $j, $p); $again = $ask('POST', '/pos/checkout/customers', $j, ['customer_request_key' => (string) Illuminate\Support\Str::uuid()] + $p);
            $f = json_decode($ask('GET', '/pos/checkout/customers?q=07700900987', $j)->getContent(), true)['customers'] ?? []; echo ", add {$c->getStatusCode()}, same again {$again->getStatusCode()}, found by phone ".count($f); if ([$c->getStatusCode(), $again->getStatusCode(), count($f)] !== [201, 409, 1]) { $bad++; echo ' '.substr((string) $c->getContent(), 0, 200); } }
        if ($new) { $row = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('name', 'Server Check Person')->first(); $more = str_contains($h, 'id="rc-more-btn"') && str_contains($h, 'id="rc-source"'); $kept = $row && $row->notes === 'Check note' && $row->address === '1 Check Street' && ($row->first_source ?? null) === $p['customer_source']; echo ', More button '.($more ? 'YES' : 'no').', its three boxes saved '.($kept ? 'yes' : 'NO'); if (!$more || !$kept) $bad++; }
        if ($r->getStatusCode() !== 200 || $new !== App\Services\RaCustomerRecords::tillOn((int) $shop)) $bad++;
    } catch (Throwable $e) { $bad++; echo "$shop: ".class_basename($e).' at '.basename($e->getFile()).':'.$e->getLine(); } finally { while (DB::transactionLevel()) DB::rollBack(); }
    $left = DB::table('ra_customers')->where('ra_shop_id', $shop)->count(); echo ', customers as before '.($left >= $n && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('name', 'Server Check Person')->exists() ? 'yes' : 'NO')."\n";
}
echo $bad ? "TILLCUSTOMER=look ($bad)\n" : "TILLCUSTOMER=works\n";
