<?php
// Lets the listed testweb addresses take real requests, or puts them back to preview only (5G Connect: owner request, 26 Dec 2026).
// Control file lines: <shop id>=<testweb host>|on or |off, or all=on for every testweb address that refuses requests. Usage: testweb-orders.php <app> <file> [apply]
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
$lines = is_file($argv[2]) ? file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
if (array_map('trim', $lines) === ['all=on']) $lines = DB::table(RaFrontendSites::TABLE)->where('host', 'like', 'testweb.%')->where('preview_only', true)->orderBy('ra_shop_id')->get()
    ->map(fn ($s) => $s->ra_shop_id.'='.$s->host.'|on')->all();
foreach ($lines as $line) {
    if (!preg_match('/^(\d+)=(testweb\.[a-z0-9.-]+)\|(on|off)$/', trim($line), $m)) { echo "a line was not understood\n"; continue; }
    [$shop, $host, $on] = [(int) $m[1], $m[2], $m[3] === 'on'];
    $site = DB::table(RaFrontendSites::TABLE)->where(['ra_shop_id' => $shop, 'host' => $host])->first();
    if (!$site) { echo "$shop | $host | no connection\n"; continue; }
    echo "$shop | $host".($site->status === 'active' ? '' : " ({$site->status})").' | takes requests now: '.($site->preview_only ? 'no' : 'yes');
    $app->forgetScopedInstances();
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
        $visit = null;
        foreach (app(App\Services\RaWebsiteSettings::class)->visitTimes($shop, $branch, now('Europe/London')->format('Y-m-d'), 14)['days'] as $day => $times) if ($times) { $visit = $day.' '.$times[0]; break; }
        if (!$visit) { echo " | no opening hours saved, so no visit times to try\n"; continue; }
        echo " | first visit time $visit";
        $r = StorefrontRequests::submit(['key' => (string) Illuminate\Support\Str::uuid(), 'type' => 'repair', 'name' => 'Sample Check', 'email' => 'sample.check@example.com',
            'phone' => '07000 000000', 'notes' => '', 'terms' => true, 'method' => 'store', 'total' => (int) round($s[1] * 100), 'model' => $p['id'], 'service' => $s[0],
            'visit' => $visit, 'branch' => $branch]);
        echo ' | sample booking works ('.($r['ref'] ? 'got a reference' : 'no reference').', '.$r['status'].')';
    } catch (Throwable $e) {
        echo ' | sample booking STOPPED: '.mb_substr($e instanceof Illuminate\Validation\ValidationException ? json_encode($e->errors()) : get_class($e).' '.$e->getMessage(), 0, 300);
    } finally { DB::rollBack(); StorefrontTenant::reset(); }
    echo ' | left behind: '.DB::table('ra_storefront_requests')->where('ra_shop_id', $shop)->where('customer_email', 'sample.check@example.com')->count()."\n";
}
echo $apply ? "DONE\n" : "CHECK only; nothing saved\n";
