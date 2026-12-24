<?php
// Loads the approved UK repair market prices (low, medium, high) for the repair price sheet. Never touches a shop's own prices.
// Usage: php market-prices.php /path/to/app prices.csv preview|apply
// The list itself stays on the server, outside the public repository. A second run with the same list changes nothing.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Support\Facades\DB;
define('SHOPS', array_map('intval', explode(',', getenv('RA_MARKET_SHOPS') ?: '3,24')));
$apply = ($argv[3] ?? '') === 'apply';

/** One spelling for the same model: "S23+" and "S23 Plus", "Z Flip 5" and "Flip5", "iPad Air 4" and "iPad Air (4th generation)", "A52 (A526)" and "A52". */
function canon(string $brand, string $model): string
{
    // A maker's code in brackets names the same phone. "A51 5G" keeps its 5G: that is another phone from "A51".
    if (preg_match('/\bA12\s*\(A127/i', $model)) $model = 'Galaxy A12 Nacho';
    $model = preg_replace('/\(\s*(sm-)?[a-z]?\d{3,4}[a-z]{0,2}\s*\)/i', ' ', $model);
    $m = ' '.preg_replace('/[^a-z0-9.]+/', ' ', str_replace('+', ' plus ', Sheet::modelKey($brand, $model))).' ';
    $m = preg_replace(['/ (inch|samsung|google|huawei|oneplus|apple|galaxy|wi fi)(?= )/', '/ (\d+)(st|nd|rd|th)( gen(eration)?)?(?= )/', '/ z? ?(flip|fold) ?(\d)/', '/ a (\d\d) /', '/(\d)xl /'], ['', ' g$1', ' $1$2', ' a$1 ', '$1 xl '], $m);
    $m = trim(preg_replace('/\s+/', ' ', $m));
    if (preg_match('/^iphone se\b(.*)$/', $m, $x)) return 'iphone se g'.(preg_match('/2022|g3|\b3\b/', $x[1]) ? 3 : (preg_match('/2020|g2|\b2\b/', $x[1]) ? 2 : (preg_match('/2016|g1|\b1\b/', $x[1]) ? 1 : 0)));
    if ($m === 'iphone 17 air') return 'iphone air';
    if (str_starts_with($m, 'ipad')) {
        $m = preg_replace(['/ 20[12]\d$/', '/^ipad (air|mini) (\d)$/'], ['', 'ipad $1 g$2'], $m);
        return ['ipad a16 11' => 'ipad a16', 'ipad pro 11 m1' => 'ipad pro 11 g3', 'ipad air 11 m4' => 'ipad air 11 g8', 'ipad air 13 m4' => 'ipad air 13 g8'][$m] ?? $m;
    }
    // Sold only as 5G, so the name with and without it is one phone.
    if (preg_match('/^(a34|a42|a53|a54|a55|a56|s2[1-6].*|flip\d|fold\d) 5g$/', $m, $x)) $m = $x[1];
    return $m;
}

$h = fopen($argv[2], 'r');
$head = fgetcsv($h, null, ',', '"', '');
$list = [];
while ($r = fgetcsv($h, null, ',', '"', '')) $list[] = array_combine($head, $r);
fclose($h);
$bad = array_filter($list, fn ($r) => $r['currency'] !== 'GBP' || $r['region'] !== 'GB' || !ctype_digit($r['low_pence']) || !ctype_digit($r['medium_pence']) || !ctype_digit($r['high_pence']) || !(100 <= (int) $r['low_pence'] && (int) $r['low_pence'] <= (int) $r['medium_pence'] && (int) $r['medium_pence'] <= (int) $r['high_pence'] && (int) $r['high_pence'] <= 300000));
echo 'list: '.count($list).' repairs, '.count(array_unique(array_map(fn ($r) => $r['brand'].'|'.$r['model'], $list))).' models, '.count($bad)." with a price that can't be right\n";
if ($bad || count($list) !== 920) exit("STOPPED: this is not the approved list.\n");

$models = [];
foreach (SHOPS as $shop) $models[$shop] = Sheet::models($shop);
$live = [];
foreach ($models as $some) foreach ($some as $m) $live[mb_strtolower($m->brand)][canon($m->brand, $m->model)][Sheet::modelKey($m->brand, $m->model)] = true;
// Which row of the sheet a repair is about. Anything else keeps its own name and shows only where the shop has a repair by that name.
$kinds = ['Screen' => 'screen', 'Battery' => 'battery', 'Back glass' => 'back glass', 'Charging port' => 'charging port', 'Rear camera' => 'camera', 'Camera (front or rear)' => 'camera'];
$has = [];
foreach ($list as $r) $has[$r['brand'].'|'.$r['model']][$r['repair']] = true;
$put = []; $miss = []; $from = [];
foreach ($list as $i => $r) {
    $brand = mb_strtolower(Sheet::brand($r['brand'], $r['model']));
    $own = Sheet::modelKey(Sheet::brand($r['brand'], $r['model']), $r['model']);
    $hits = array_keys($live[$brand][canon(Sheet::brand($r['brand'], $r['model']), $r['model'])] ?? []);
    if (!$hits) $miss[$r['brand'].' '.$r['model']] = ($miss[$r['brand'].' '.$r['model']] ?? 0) + 1;
    $keys = [Identity::key($r['repair'])];
    if (isset($kinds[$r['repair']]) && !($r['repair'] === 'Camera (front or rear)' && isset($has[$r['brand'].'|'.$r['model']]['Rear camera']))) $keys[] = $kinds[$r['repair']];
    // The shops' own names for the same repair. "Charging Port Repair" is named so that a port clean beside it never takes the repair's price.
    $keys = [...$keys, ...(['Rear camera lens' => ['camera lens replacement'], 'Inner screen' => ['main inner screen'], 'Screen glass (digitizer)' => ['front digitiser glass replacement'], 'Charging port' => ['charging port repair']][$r['repair']] ?? [])];
    foreach (array_unique([$own, ...$hits]) as $model) foreach (array_unique($keys) as $key) {
        $id = "$brand\0$model\0$key";
        if (isset($put[$id])) echo "two prices for $model, $key\n";
        $put[$id] ??= ['brand_key' => $brand, 'model_key' => $model, 'repair_key' => $key, 'low_pence' => (int) $r['low_pence'], 'medium_pence' => (int) $r['medium_pence'], 'high_pence' => (int) $r['high_pence'], 'checked_on' => $r['observed_at']];
        $from[$id] = $i;
    }
}
$prices = fn () => hash('sha256', DB::table('ra_repair_services')->orderBy('id')->get(['id', 'price_pence', 'is_active'])->toJson().DB::table('ra_catalog_repair_types')->orderBy('id')->get(['id', 'price_pence', 'active'])->toJson());
$before = $prices();
DB::beginTransaction();
DB::table('ra_market_repair_prices')->delete();
foreach (array_chunk(array_values($put), 300) as $some) DB::table('ra_market_repair_prices')->insert(array_map(fn ($x) => $x + ['created_at' => now(), 'updated_at' => now()], $some));
$seen = [];
foreach (SHOPS as $shop) {
    $n = 0; $filled = 0; $spread = 0; $shown = [];
    foreach (Sheet::rows($shop, $models[$shop]) as $id => $rows) {
        $m = $models[$shop]->firstWhere('id', $id);
        foreach ($rows as $x) {
            $n++;
            if (!$x['market']) continue;
            $filled++; $shown[$id] = true;
            if ($x['market'][0] !== $x['market'][2]) $spread++;
            $b = mb_strtolower($m->brand)."\0".Sheet::modelKey($m->brand, $m->model)."\0";
            $hit = $from[$b.Identity::key($x['repair'])] ?? $from[$b.$x['kind']] ?? null;
            if ($hit !== null) $seen[$hit] = true;
        }
    }
    echo "shop $shop: ".$models[$shop]->count()." models, $n rows, $filled rows now show Low, Medium and High on ".count($shown)." models ($spread with a real spread)\n";
}
if ($prices() !== $before) { DB::rollBack(); exit("STOPPED: a shop's own price would have changed. Nothing was loaded.\n"); }
$apply ? DB::commit() : DB::rollBack();
echo ($apply ? 'LOADED' : 'PREVIEW, nothing loaded').': '.count($seen).' of the 920 repairs show on a sheet. Market rows in the table: '.DB::table('ra_market_repair_prices')->count()." . Shops' own prices unchanged.\n";
echo 'models on the list with no match in either shop: '.count($miss).' ('.array_sum($miss)." repairs)\n  ".implode('; ', array_map(fn ($k, $n) => "$k ($n)", array_keys($miss), $miss))."\n";
$rest = [];
foreach ($list as $i => $r) if (!isset($seen[$i]) && !isset($miss[$r['brand'].' '.$r['model']])) $rest[$r['repair']] = ($rest[$r['repair']] ?? 0) + 1;
arsort($rest);
echo 'model matched, but neither shop has that repair as its own row: '.array_sum($rest)."\n  ".implode('; ', array_map(fn ($k, $n) => "$k ($n)", array_keys($rest), $rest))."\n";
if (!$apply) {
    $names = [];
    foreach (SHOPS as $shop) foreach (Sheet::rows($shop, $models[$shop]) as $id => $rows) foreach ($rows as $x) { $n = &$names[$x['repair'].' ['.($x['kind'] ?? '-').']']; $n[0] = ($n[0] ?? 0) + 1; unset($n); }
    arsort($names);
    echo 'repair names on the sheets, rows of each: '.implode('; ', array_map(fn ($k, $n) => "$k $n[0]", array_keys($names), $names))."\n";
    $many = [];
    foreach (SHOPS as $shop) foreach (Sheet::rows($shop, $models[$shop]) as $id => $rows) foreach (collect($rows)->whereNotNull('kind')->whereNull('market')->groupBy('kind') as $k => $some) if (count($some) > 1) $many[$k.': '.$some->pluck('repair')->unique()->sort()->implode(' + ')] = ($many[$k.': '.$some->pluck('repair')->unique()->sort()->implode(' + ')] ?? 0) + 1;
    arsort($many);
    foreach (array_slice($many, 0, 14, true) as $k => $n) echo "  several rows for one repair, $k ($n models)\n";
    $listed = [];
    foreach ($list as $r) $listed[mb_strtolower(Sheet::brand($r['brand'], $r['model']))][canon(Sheet::brand($r['brand'], $r['model']), $r['model'])] = true;
    foreach (SHOPS as $shop) foreach ($models[$shop]->groupBy('brand') as $b => $some) if (isset($listed[mb_strtolower($b)]))
        echo "shop $shop $b models with no market price: ".$some->filter(fn ($m) => !isset($listed[mb_strtolower($b)][canon($m->brand, $m->model)]))->pluck('model')->implode('; ')."\n";
}
