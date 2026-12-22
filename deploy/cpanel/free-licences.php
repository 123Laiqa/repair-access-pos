<?php
// Usage: free-licences.php <app folder> <links file: "shop id=domain" per line> [apply]
// Lists the hosting accounts as free-licence addresses and gives the licence to the linked POS shops. Without "apply" nothing is saved.
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage: free-licences.php <app folder> <links file> [apply]\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaFreeLicences as F;
use Illuminate\Support\Facades\DB;

if (!class_exists(F::class) || !F::available()) exit("FAIL: this release is not on the server yet\n");
$apply = ($argv[3] ?? '') === 'apply';
$whm = new App\Services\Hosting\WhmHostingDriver;
$domains = array_map(fn ($a) => strtolower((string) ($a['domain'] ?? '')), (array) ((new ReflectionMethod($whm, 'whm'))->invoke($whm, 'listaccts', ['want' => 'domain'])['acct'] ?? []));
if (!$domains) exit("FAIL: no hosting accounts listed; nothing changed\n");
echo 'hosting accounts: '.count($domains)."\n";
$run = function () use ($domains, $argv) {
    echo 'new addresses listed: '.F::remember($domains)."\n";
    foreach (is_file($argv[2]) ? file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        if (!preg_match('/^(\d+)=([a-z0-9.-]+)$/', trim($line), $m)) { echo "skipped a line that is not id=domain\n"; continue; }
        $name = DB::table('ra_shops')->where('id', $m[1])->value('name') ?? 'unknown shop';
        echo "$m[1] | $name | $m[2] | ".(F::give((int) $m[1], $m[2]) ? 'free licence given' : 'no change')."\n";
    }
    echo 'licences now: '.DB::table('ra_website_licences')->count()."\n";
};
DB::beginTransaction();
try {
    $run();
    $apply ? DB::commit() : DB::rollBack();
    echo $apply ? "APPLIED=ok\n" : "PREVIEW only; nothing saved\n";
} catch (Throwable $e) {
    DB::rollBack();
    echo 'FAIL: '.mb_substr($e->getMessage(), 0, 160)."; nothing changed\n";
}
