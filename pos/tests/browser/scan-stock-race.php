<?php

/*
 * Two people at the same moment, for Stock In and Stock Out by scan. Needs a throwaway MariaDB or MySQL (SQLite can't show this):
 *   DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=... DB_DATABASE=race DB_USERNAME=... DB_PASSWORD=... php tests/browser/scan-stock-race.php
 * Each round starts two processes that wait for the same moment. Made-up shop, phones and IMEIs; never point it at a real database.
 */
$pos = dirname(__DIR__, 2);
require $pos.'/vendor/autoload.php';
$app = require $pos.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('local', 'testing') || config('database.connections.mysql.database') !== 'race') exit("Only a throwaway database called \"race\".\n");
use App\Services\{RaScanStock as S, RaStockCount};
use Illuminate\Support\Facades\DB;
config(['ra_scan_stock.shops' => 'all']);
$imei = function (int $n) { $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0; foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; } return $b.((10 - $t % 10) % 10); };
$x = ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128GB', 'grade' => 'Good', 'colour' => 'Blue', 'sale' => 25000];
$d = ['product' => null, 'x' => $x, 'reason' => 'purchase', 'paid' => null, 'supplier' => null, 'counted' => null];

if (($argv[1] ?? '') === 'go') { // one person: what, shop, branch, user, when, IMEIs
    [, , $what, $shop, $branch, $user, $at] = $argv; $i = array_slice($argv, 7);
    DB::select('select 1');
    while (microtime(true) < (float) $at) usleep(200);
    try {
        match ($what) {
            'add' => S::add((int) $shop, (int) $user, (int) $branch, [['imei' => $i[0], 'second' => $i[1] ?? null]], $d),
            'old' => RaStockCount::adjust((int) $shop, (int) $branch, (int) $user, ['product_id' => DB::table('ra_products')->where('ra_shop_id', $shop)->value('id'), 'change' => 1, 'serial' => $i[0], 'reason' => 'purchase']),
            'out' => S::takeOut((int) $shop, (int) $user, [(int) $branch], $i[0], 'lost', 'Not here'),
            'buy' => DB::transaction(fn () => DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first() && S::buyBack((int) $shop, (int) $branch, (int) $user, (int) DB::table('ra_products')->where('ra_shop_id', $shop)->value('id'), $i[0], 'in_stock') ?: throw new RuntimeException('not bought')),
        };
        echo 'ok';
    } catch (Illuminate\Validation\ValidationException $e) { echo 'no: '.collect($e->errors())->flatten()->first();
    } catch (Illuminate\Database\UniqueConstraintViolationException) { echo 'no: unique';
    } catch (RuntimeException $e) { echo ($e->getMessage() === 'not bought' ? 'no: ' : 'ERROR ').mb_substr($e->getMessage(), 0, 300); }
    exit;
}
$now = ['created_at' => now(), 'updated_at' => now()]; $tag = bin2hex(random_bytes(3));
$shop = DB::table('ra_shops')->insertGetId(['name' => 'Race', 'slug' => "race-$tag", 'contact_email' => 'race@example.test', 'status' => 'approved'] + $now);
$branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $now);
$user = App\Models\User::query()->forceCreate(['name' => 'Race', 'email' => "race-$tag@example.test", 'password' => 'x', 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop])->id;
$two = function (array $a, array $b) use ($shop, $branch, $user) {
    $at = sprintf('%.4F', microtime(true) + 0.9); $run = [];
    foreach ([$a, $b] as $p) $run[] = [proc_open([PHP_BINARY, __FILE__, 'go', array_shift($p), $shop, $branch, $user, $at, ...$p], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
    return array_map(function ($r) { $o = stream_get_contents($r[1][1]).stream_get_contents($r[1][2]); proc_close($r[0]); return trim($o); }, $run);
};
$in = fn () => (int) DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('status', 'in_stock')->count();
$sum = fn () => (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->sum('quantity');
$rounds = (int) (getenv('ROUNDS') ?: 6); $n = 0; $bad = 0; $said = [];
$check = function (string $name, array $out, int $want) use ($in, $sum, &$bad, &$said) {
    $ok = count(array_keys($out, 'ok')) === 1 && $in() === $want && $sum() === $want;
    foreach ($out as $o) if ($o !== 'ok') $said[$name][preg_replace('/\d{15}/', '#', $o)] = ($said[$name][preg_replace('/\d{15}/', '#', $o)] ?? 0) + 1;
    if (!$ok) { $bad++; echo "WRONG $name: ".json_encode($out).' in stock '.$in().', counted '.$sum().", wanted $want\n"; }
};
S::add($shop, $user, $branch, [['imei' => $imei(++$n), 'second' => null]], $d); $have = 1;
for ($r = 0; $r < $rounds; $r++) {
    $a = $imei(++$n); $check('same phone', $two(['add', $a], ['add', $a]), ++$have);
    $check('taken out by both', $two(['out', $a], ['out', $a]), --$have);
    $check('put back by both', $two(['add', $a], ['add', $a]), ++$have);
    DB::table('ra_serial_units')->where('serial', $a)->where('ra_shop_id', $shop)->update(['status' => 'sold']); DB::table('ra_stocks')->where('ra_shop_id', $shop)->decrement('quantity'); $have--;
    $check('bought back by both', $two(['buy', $a], ['buy', $a]), ++$have);
    $b = $imei(++$n); $c = $imei(++$n); $check('one box, other IMEI first', $two(['add', $b, $c], ['add', $c, $b]), ++$have);
    $e = $imei(++$n); $check('scanner and old Add stock', $two(['add', $e], ['old', $e]), ++$have);
}
foreach ($said as $name => $s) echo "$name: ".json_encode($s, JSON_UNESCAPED_UNICODE)."\n";
echo $bad ? "$bad WRONG\n" : ($rounds * 6)." pairs at the same moment: one went through each time, the count is right.\n";
exit($bad ? 1 : 0);
