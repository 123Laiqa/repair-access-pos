<?php

// Only the isolated Actions service database. Every worker boots a separate Laravel connection.
use App\Services\RaSellKeyReview;
use App\Services\RaTradeConditions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

function ensureReview(bool $ok, string $why): void
{
    if (! $ok) {
        throw new RuntimeException($why);
    }
}
ensureReview(getenv('GITHUB_ACTIONS') === 'true' && getenv('DB_DATABASE') === 'ra_ci' &&
    getenv('DB_HOST') === '127.0.0.1' && in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true), 'CI fixture only');
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
ensureReview(DB::connection()->getConfig('host') === '127.0.0.1' &&
    DB::selectOne('SELECT DATABASE() AS db')->db === 'ra_ci' && str_contains(DB::selectOne('SELECT @@sql_mode AS modes')->modes, 'STRICT_'), 'Wrong database or mode');
ensureReview(config('ra_sell_review.apply') === false, 'Production config must not expose apply');
config(['ra_sell_review.enabled' => true, 'ra_sell_review.apply' => $argv[1] === 'worker', 'ra_storefront.fallback_shop' => 19]);
$review = app(RaSellKeyReview::class);
$domain = app(RaTradeConditions::class);
if ($argv[1] === 'worker') {
    [$actor,$ticket,$ids,$undo] = json_decode(fgets(STDIN), true, 512, JSON_THROW_ON_ERROR);
    echo "ready\n";
    fflush(STDOUT);
    try {
        $review->commit($actor, $ticket, $ids, $undo);
        echo "applied\n";
    } catch (HttpExceptionInterface $e) {
        echo $e->getStatusCode()."\n";
    }
    exit;
}

if ($argv[1] === 'seed') {
    $s = ['ra_shop_id' => 3];
    DB::table('ra_shops')->insert(['id' => 3, 'name' => 'CI', 'slug' => 'ci', 'contact_email' => 'ci@example.test', 'status' => 'approved']);
    DB::table('ra_branches')->insert($s + ['id' => 4, 'name' => 'CI', 'is_active' => 1]);
    $site = $s + ['default_branch_id' => 4];
    DB::table('ra_frontend_sites')->insert($site + ['host' => RaSellKeyReview::HOST, 'slug' => 'pilot', 'secret' => Crypt::encryptString('ci-only'),
        'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false, 'assets_version' => 1]);
    DB::table('ra_storefront_domains')->insert($site + ['domain' => RaSellKeyReview::HOST]);
    $actor = DB::table('users')->insertGetId($s + ['name' => 'CI', 'email' => 'ci@example.test', 'password' => '!', 'ra_role' => 'owner', 'ra_status' => 'active']);
    $type = DB::table('ra_device_types')->insertGetId($s + ['name' => 'Phone']);
    $brand = DB::table('ra_device_brands')->insertGetId($s + ['device_type_id' => $type, 'name' => 'Example']);
    $model = DB::table('ra_catalog_devices')->insertGetId($s + ['device_type_id' => $type, 'device_brand_id' => $brand,
        'device_type' => 'Phone', 'brand' => 'Example', 'model' => 'Fixture', 'active' => 1]);
    $good = $domain->save(3, $actor, ['name' => 'Good', 'bullets' => 'Works fully', 'scope_mode' => 'global', 'scopes' => []]);
    foreach ([128 => 'a', 256 => 'b'] as $storage => $letter) {
        DB::table('ra_sell_valuations')->insert($s + ['device_id' => $model, 'storage_gb' => $storage, 'offer_pence' => 12345,
            'publish_website' => true, 'active' => 1, 'condition_variant_key' => str_repeat($letter, 64)] +
            $domain->valuationFields(3, $model, $good, ['storage_gb' => $storage]));
    }
    exit;
}

// Hold the same shop lock while both clients start, then release them together.
function raceReview(array $input, bool $domainChange = false): void
{
    $workers = [];
    DB::beginTransaction();
    DB::table('ra_shops')->where('id', 3)->lockForUpdate()->first();
    try {
        for ($i = 0; $i < 2; $i++) {
            $process = proc_open([PHP_BINARY, __FILE__, 'worker'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
            fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR)."\n");
            fclose($pipes[0]);
            $workers[] = [$process, $pipes[1]];
        }
        foreach ($workers as [, $pipe]) {
            ensureReview(fgets($pipe) === "ready\n", 'Worker startup failed');
        }
        if ($domainChange) {
            DB::table('ra_storefront_domains')->insert(['domain'=>'another.example.test','ra_shop_id'=>3,'default_branch_id'=>4]);
            DB::commit();
        }
    } finally {
        if (DB::transactionLevel()) DB::rollBack();
    }
    $results = [];
    foreach ($workers as [$process,$pipe]) {
        $results[] = trim((string) fgets($pipe));
        fclose($pipe);
        ensureReview(proc_close($process) === 0, 'Worker failed');
    }
    sort($results, SORT_STRING);
    if ($domainChange) {
        ensureReview($results === ['403','403'], 'Domain added while waiting must block both clients');
        DB::table('ra_storefront_domains')->where('domain','another.example.test')->where('ra_shop_id',3)->delete();
        echo "Locked domain revalidation passed\n";
        return;
    }
    ensureReview($results === ['409', 'applied'], 'Expected one change and one conflict: '.json_encode($results));
}

$actor = (int) DB::table('users')->where('email', 'ci@example.test')->value('id');
$rows = fn () => DB::table('ra_sell_valuations')->where('ra_shop_id', 3)->orderBy('id')->get();
$before = $rows();
$ids = $before->pluck('id')->all();
ensureReview(count($ids) === 2 && ! $domain->publishedOffers(3), 'Expected two stale keys');
$read = $review->preview($actor);
ensureReview($read['action'] === 'read' && !isset($read['ticket']) && count($read['rows']) === 2 &&
    $before->toJson() === $rows()->toJson() && DB::table('ra_sell_key_reviews')->count() === 0, 'Read-only review changed state');
echo "Read-only preview preserved saved offers and journal\n";
// Only isolated CI contention fixtures override the runtime setting.
config(['ra_sell_review.apply' => true]);
$select = $review->preview($actor);
$apply = $review->preview($actor, $ids, $select['ticket']);
raceReview([$actor, $apply['ticket'], $ids, 0], true);
ensureReview($before->toJson() === $rows()->toJson() && DB::table('ra_sell_key_reviews')->count()===0,'Blocked requests changed data');
raceReview([$actor, $apply['ticket'], $ids, 0]);
ensureReview(count($domain->publishedOffers(3)) === 2 && DB::table('ra_sell_key_reviews')->count() === 1, 'Apply failed');
$undo = $review->preview($actor)['history'][0];
raceReview([$actor, $undo['ticket'], [], $undo['id']]);
ensureReview($before->toJson() === $rows()->toJson() && ! $domain->publishedOffers(3) &&
    DB::table('ra_audit_logs')->whereIn('action',['sell_key_review', 'sell_key_undo'])->count() === 2, 'Undo failed');
echo "Concurrent owner review and undo passed\n";
