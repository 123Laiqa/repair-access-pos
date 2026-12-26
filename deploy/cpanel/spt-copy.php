<?php
// A restorable copy of one shop: its rows from every POS table, and SPT's own app records as SPT sends them. Reads only (GET); names, counts and sizes are printed, never a record.
// Usage: php spt-copy.php /path/to/app SHOP OUTDIR
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\Spt\RaSptDashboard as Spt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
[$shop, $dir] = [(int) $argv[2], rtrim($argv[3], '/')];
$bad = 0;
$put = function (string $name, $rows) use ($dir, &$bad): bool {
    $json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
    $file = "$dir/$name.json.gz";
    file_put_contents($file, gzencode((string) $json, 6));
    chmod($file, 0600);
    // Read it back: the copy only counts if it opens and holds the same thing.
    $ok = $json !== false && gzdecode((string) file_get_contents($file)) === $json;
    if (!$ok) { $bad++; echo "  NOT SAVED PROPERLY: $name\n"; }
    return $ok;
};

// 1. This shop's own rows, so its data can be put back without touching any other shop.
$tables = $total = 0; $counts = [];
foreach (Schema::getTables() as $t) {
    $name = $t['name'];
    if (($t['type'] ?? '') === 'view') continue;
    $cols = Schema::getColumnListing($name);
    $col = $name === 'ra_shops' ? 'id' : (in_array('ra_shop_id', $cols, true) ? 'ra_shop_id' : (in_array('shop_id', $cols, true) ? 'shop_id' : null));
    if (!$col) continue;
    $rows = DB::table($name)->where($col, $shop)->get();
    if ($rows->isEmpty()) continue;
    if ($put("pos-$name", $rows)) { $tables++; $total += $rows->count(); $counts[$name] = $rows->count(); }
}
echo "pos rows: $total in $tables tables; products ".($counts['ra_products'] ?? 0).', stock '.($counts['ra_stocks'] ?? 0).', staff '.($counts['users'] ?? 0).', sales '.($counts['ra_sales'] ?? 0).', repairs '.($counts['ra_repairs'] ?? 0)."\n";

// 2. SPT's app: everything its dashboard can read.
config(['ra_spt.cache_seconds' => 0, 'ra_spt.timeout' => 60]);
if (!Spt::configured()) { echo "FAIL: SPT is not connected\n"; exit(1); }
$spt = app(Spt::class);
$paths = [];
foreach (Spt::PAGES as $page => $p) if (!empty($p['path']) && ($path = Spt::endpoint($page))) $paths[$path] = [$p['query'] ?? [], !empty($p['server_pages'])];
$paths['/product-prices'] = [[], false];
$paths['/admin/referrals'] ??= [[], true];
foreach ($paths as $path => [$query, $paged]) {
    $name = 'app-'.trim(preg_replace('/[^a-z0-9]+/i', '-', $path), '-');
    $pages = []; $n = 0; $err = null; $seen = [];
    try {
        for ($i = 1; $i <= 500; $i++) {
            $res = $spt->call('GET', $path, $query + ($paged ? ['page' => $i, 'limit' => 100] : []));
            if (!$res->successful() || !is_array($res->json())) { $err = 'answer '.$res->status(); break; }
            $json = $res->json(); $list = Spt::listFrom($json);
            $total = Illuminate\Support\Arr::get($json, 'pagination.total');
            $last = (int) (Illuminate\Support\Arr::get($json, 'pagination.pages') ?? Illuminate\Support\Arr::get($json, 'pagination.totalPages') ?? 0);
            $mark = md5(json_encode($list));
            if (isset($seen[$mark])) break;
            $seen[$mark] = 1; $pages[] = $json; $n += count($list);
            // SPT sometimes pages an answer without being asked: carry on until the last page.
            if (!$list || ($last ? $i >= $last : !$paged || count($list) < 100)) break;
            $paged = true;
        }
    } catch (Throwable $e) { $err = class_basename($e); }
    if ($err) { $bad++; echo "  app $path: NOT COPIED ($err)\n"; continue; }
    if ($put($name, $pages)) echo "  app $path: $n records".(isset($total) && $total !== null ? " (SPT says $total)" : '').', '.count($pages)." page(s)\n";
    if (isset($total) && $total !== null && (int) $total !== $n) { $bad++; echo "    DIFFERENT NUMBER\n"; }
}
// Ticket conversations are only on each ticket's own page.
$tickets = [];
foreach (json_decode((string) @gzdecode((string) @file_get_contents("$dir/app-queries.json.gz")), true) ?: [] as $page) foreach (Spt::listFrom($page) as $t) {
    $id = (string) ($t['_id'] ?? ''); if (!preg_match('/^[a-f0-9]{24}$/i', $id)) continue;
    $one = $spt->fresh("/queries/$id"); if ($one === null) $bad++; else $tickets[$id] = $one;
}
$put('app-ticket-conversations', $tickets);
echo '  app ticket conversations: '.count($tickets)."\n";
echo $bad ? "COPY=not complete, $bad problem(s)\n" : "COPY=ok\n";
exit($bad ? 1 : 0);
