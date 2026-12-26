<?php
// Lets the listed testweb addresses take real requests, or puts them back to preview only (5G Connect: owner request, 26 Dec 2026).
// Control file lines: <shop id>=<testweb host>|on or |off. Usage: testweb-orders.php <app> <file> [apply]
// Without "apply" nothing is kept: one sample repair booking is tried inside a database transaction that is always undone, with email and web calls off.
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\{StorefrontCatalogue, StorefrontRequests};
use App\Support\StorefrontTenant;
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\{DB, Http, Mail, Queue};
$apply = ($argv[3] ?? '') === 'apply';
if (!$apply) { Mail::fake(); Queue::fake(); Http::preventStrayRequests(); Http::fake(); }
foreach (is_file($argv[2]) ? file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
    if (!preg_match('/^(\d+)=(testweb\.[a-z0-9.-]+)\|(on|off)$/', trim($line), $m)) { echo "a line was not understood\n"; continue; }
    [$shop, $host, $on] = [(int) $m[1], $m[2], $m[3] === 'on'];
    $site = DB::table(RaFrontendSites::TABLE)->where(['ra_shop_id' => $shop, 'host' => $host, 'status' => 'active'])->first();
    if (!$site) { echo "$shop | $host | no active connection\n"; continue; }
    echo "$shop | $host | takes requests now: ".($site->preview_only ? 'no' : 'yes');
    if ($apply) {
        DB::table(RaFrontendSites::TABLE)->where('id', $site->id)->update(['preview_only' => !$on, 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'frontend_site.'.($on ? 'preview_off' : 'preview_on'),
            'details' => json_encode(['host' => $host, 'note' => 'Owner request.']), 'created_at' => now(), 'updated_at' => now()]);
        echo ' | set to: '.($on ? 'yes' : 'no')."\n";
        continue;
    }
    DB::beginTransaction();
    try {
        $branch = (int) ($site->default_branch_id ?: App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $shop))->value('id'));
        StorefrontTenant::use($shop, $branch, $host);
        $p = collect(StorefrontCatalogue::items(false, $branch))->first(fn ($i) => $i['channel'] === 'repair' && !empty($i['services']));
        if (!$p) { echo " | no repair with a price to try\n"; continue; }
        $s = array_values($p['services'])[0];
        $r = StorefrontRequests::submit(['key' => (string) Illuminate\Support\Str::uuid(), 'type' => 'repair', 'name' => 'Sample Check', 'email' => 'sample.check@example.com',
            'phone' => '07000 000000', 'notes' => '', 'terms' => true, 'method' => 'store', 'total' => (int) round($s[1] * 100), 'model' => $p['id'], 'service' => $s[0],
            'visit' => now('Europe/London')->addDays(3)->format('Y-m-d').' 10:00', 'branch' => $branch]);
        echo ' | sample booking works ('.($r['ref'] ? 'got a reference' : 'no reference').', '.$r['status'].')';
    } catch (Throwable $e) {
        echo ' | sample booking STOPPED: '.mb_substr($e instanceof Illuminate\Validation\ValidationException ? json_encode($e->errors()) : get_class($e).' '.$e->getMessage(), 0, 300);
    } finally { DB::rollBack(); StorefrontTenant::reset(); }
    echo ' | left behind: '.DB::table('ra_storefront_requests')->where('ra_shop_id', $shop)->where('customer_email', 'sample.check@example.com')->count()."\n";
}
echo $apply ? "DONE\n" : "CHECK only; nothing saved\n";
