<?php
// Loads the approved UK repair market prices (low, medium, high) for the repair price sheet. Never touches a shop's own prices.
// Usage: php market-prices.php /path/to/app prices.csv preview|apply|undo
// The list itself stays on the server, outside the public repository. A second run with the same list changes nothing.
// The suggestions it replaces are kept in ~/backups first; undo puts the newest copy back.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\DevicePrices\RaModelSpelling as Spelling;
use App\Services\DevicePricing\RaReferencePrices as Refs;
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Support\Facades\DB;
const LIST_SHA = 'a1151c5b2a40c898f3da60cca9f90623fc9acd9b42c2ca91dbc84aae3602a267';
const LINES = 3492;
// Every open shop that has the sheet, unless RA_MARKET_SHOPS names some.
define('SHOPS', array_values(array_filter(getenv('RA_MARKET_SHOPS') ? array_map('intval', explode(',', getenv('RA_MARKET_SHOPS')))
    : DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(), fn ($id) => Sheet::on($id))));
$mode = $argv[3] ?? 'preview';
$apply = $mode === 'apply';
$prices = fn () => hash('sha256', DB::table('ra_repair_services')->orderBy('id')->get(['id', 'price_pence', 'is_active'])->toJson().DB::table('ra_catalog_repair_types')->orderBy('id')->get(['id', 'price_pence', 'active'])->toJson());
$before = $prices();
$copies = getenv('HOME').'/backups/market-repair-prices-before-';
if ($mode === 'undo') {
    $all = glob($copies.'*.json.gz');
    if (!$all) exit("STOPPED: there is no copy to put back.\n");
    $rows = json_decode((string) gzdecode((string) file_get_contents($last = end($all))), true);
    if (!is_array($rows)) exit("STOPPED: the copy can't be read.\n");
    DB::transaction(function () use ($rows) {
        DB::table('ra_market_repair_prices')->delete();
        foreach (array_chunk($rows, 300) as $some) DB::table('ra_market_repair_prices')->insert($some);
    });
    exit('UNDONE: '.count($rows).' earlier suggestions are back, from ~/backups/'.basename($last).'. Shops\' own prices '.($prices() === $before ? 'unchanged' : 'CHANGED').".\n");
}
if (hash_file('sha256', $argv[2]) !== LIST_SHA) exit("STOPPED: this is not the approved list.\n");

$h = fopen($argv[2], 'r');
$head = fgetcsv($h, null, ',', '"', '');
$list = [];
while ($r = fgetcsv($h, null, ',', '"', '')) $list[] = array_combine($head, $r);
fclose($h);
$bad = array_filter($list, fn ($r) => $r['currency'] !== 'GBP' || $r['region'] !== 'GB' || !ctype_digit($r['low_pence']) || !ctype_digit($r['medium_pence']) || !ctype_digit($r['high_pence']) || !(100 <= (int) $r['low_pence'] && (int) $r['low_pence'] <= (int) $r['medium_pence'] && (int) $r['medium_pence'] <= (int) $r['high_pence'] && (int) $r['high_pence'] <= 300000));
echo 'list: '.count($list).' repairs, '.count(array_unique(array_map(fn ($r) => $r['brand'].'|'.$r['model'], $list))).' models, '.count($bad)." with a price that can't be right\n";
if ($bad || count($list) !== LINES) exit("STOPPED: this is not the approved list.\n");

$models = [];
foreach (SHOPS as $shop) $models[$shop] = Sheet::models($shop);
// Phones some shops keep under Redmi or POCO are Xiaomi's.
$maker = fn (string $b) => preg_match('/^(xiaomi|redmi|poco)\b/i', $b) ? 'xiaomi' : (preg_match('/^amazon\b/i', $b) ? 'amazon' : mb_strtolower($b));
// The same model whoever writes it: "Moto G35" and "G35", with a maker's code or "4G" added. 5G stays: it is another phone, with other parts.
$same = function (string $b, string $model) use ($maker): ?string {
    if (in_array($k = $maker($b), ['apple', 'iphone'], true)) return null;
    $model = preg_replace('/\(?\s*(4g\s*&\s*5g|\/\s*5g)\s*\)?/i', ' ', $model); // the name itself says it is both
    $m = ' '.Refs::normalise(preg_replace('/\b(xt|cph|lna|crt|phz|phy|le|h|g|d|x|dub|tb)-?\d{3,4}(-\w+)?\b/i', ' ', $model)).' ';
    if ($k === 'amazon' && preg_match('/ 20\d\d /', $m)) $m = preg_replace('/ \d+(st|nd|rd|th) gen(?= )/', '', $m);
    if (preg_match('/^(redmi|poco)$/i', $b, $x) && !str_contains($m, ' '.strtolower($x[1]).' ')) $m = ' '.strtolower($x[1]).$m;
    $m = str_replace(' ', '', preg_replace('/ (4g|lte|galaxy|moto|samsung|google|huawei|oneplus|honor|sony|lenovo|motorola|amazon|oppo|xiaomi|tcl|infinix)(?= )/', '', $m));
    // Read from pages that cover the 4G and the 5G phone together.
    if ($k === 'xiaomi' && $m === 'redminote145g') $m = 'redminote14';
    // Sold only as 5G, so the name with and without it is one phone.
    if (in_array($k.' '.$m, ['samsung a735g', 'samsung a375g', 'google pixel5a5g', 'motorola g855g', 'motorola g755g', 'oneplus nord25g', 'oppo reno105g', 'xiaomi pocox7pro5g'], true)) $m = substr($m, 0, -2);
    return $m === '' ? null : $k."\0".$m;
};
// "Redmi 12" and "Xiaomi 12" are different phones, so a Redmi or POCO name keeps that word.
$spell = fn (string $b, string $model) => $maker($b)."\0".(preg_match('/^(redmi|poco)\b/i', $b, $x) ? Spelling::key('Xiaomi', $x[1].' '.Sheet::modelKey($b, $model)) : Spelling::key($b, $model));
$live = $loose = $mine = [];
$learn = function (string $b, string $model, bool $shop) use (&$live, &$loose, &$mine, $spell, $same) {
    $to = [mb_strtolower($b), Sheet::modelKey($b, $model)];
    $live[$spell($b, $model)][implode("\0", $to)] = $to;
    if ($k = $same($b, $model)) $loose[$k][implode("\0", $to)] = $to;
    if ($shop) $mine[implode("\0", $to)] = true;
};
foreach ($models as $some) foreach ($some as $m) $learn($m->brand, $m->model, true);
// The shared catalogue's names too, so a model a shop adds later finds its price.
foreach (app(Refs::class)->models() as $m) $learn(Sheet::brand((string) $m['brand'], $m['name']), $m['name'], false);
// Which row of the sheet a repair is about. Anything else keeps its own name and shows only where the shop has a repair by that name.
$kinds = ['Screen' => 'screen', 'Battery' => 'battery', 'Back glass' => 'back glass', 'Charging port' => 'charging port', 'Rear camera' => 'camera', 'Camera (front or rear)' => 'camera', 'Back cover' => 'back glass'];
$has = $owned = $written = [];
foreach ($list as $r) {
    $has[$r['brand'].'|'.$r['model']][$r['repair']] = true;
    $b = Sheet::brand($r['brand'], $r['model']);
    $owned[mb_strtolower($b)."\0".Sheet::modelKey($b, $r['model'])] = $r['brand'].'|'.$r['model'];
    if ($k = $same($b, $r['model'])) $written[$k][$r['brand'].'|'.$r['model']] = true;
}
$put = []; $miss = []; $from = []; $also = []; $clash = [];
foreach ($list as $i => $r) {
    $b = Sheet::brand($r['brand'], $r['model']); $name = $r['brand'].'|'.$r['model'];
    $own = [mb_strtolower($b), Sheet::modelKey($b, $r['model'])];
    $hits = $live[$spell($b, $r['model'])] ?? [];
    // Two names on the list for one such model: which line is right can't be told, so only the closer match counts for those.
    if (($k = $same($b, $r['model'])) && count($written[$k]) === 1) $hits += $loose[$k] ?? [];
    // A model with its own line on the list never takes another line's price.
    $hits = array_filter($hits, fn ($id) => ($owned[$id] ?? $name) === $name, ARRAY_FILTER_USE_KEY);
    $some = array_intersect_key($hits, $mine);
    if (!$some) $miss[$r['brand'].' '.$r['model']] = ($miss[$r['brand'].' '.$r['model']] ?? 0) + 1;
    if (count($some) > 1) $also[$r['brand'].' '.$r['model']] = array_map(fn ($x) => $x[1], $some);
    $keys = [Identity::key($r['repair'])];
    $better = ['Camera (front or rear)' => 'Rear camera', 'Back cover' => 'Back glass'][$r['repair']] ?? null;
    if (isset($kinds[$r['repair']]) && !($better && isset($has[$name][$better]))) $keys[] = $kinds[$r['repair']];
    // The shops' own names for the same repair. "Charging Port Repair" is named so that a port clean beside it never takes the repair's price.
    $keys = [...$keys, ...(['Rear camera lens' => ['camera lens replacement'], 'Inner screen' => ['main inner screen'], 'Screen glass (digitizer)' => ['front digitiser glass replacement'], 'Charging port' => ['charging port repair']][$r['repair']] ?? [])];
    foreach ([implode("\0", $own) => $own] + $hits as [$brand, $model]) foreach (array_unique($keys) as $key) {
        $id = "$brand\0$model\0$key";
        if (isset($put[$id])) $clash["$brand $model, $key"] = true;
        $put[$id] ??= ['brand_key' => $brand, 'model_key' => $model, 'repair_key' => $key, 'low_pence' => (int) $r['low_pence'], 'medium_pence' => (int) $r['medium_pence'], 'high_pence' => (int) $r['high_pence'], 'checked_on' => $r['observed_at']];
        $from[$id] ??= $i;
    }
}
if ($clash) echo 'two lines for one row, the first is used ('.count($clash).'): '.implode('; ', array_keys($clash))."\n";
$line = fn ($x) => implode('|', [$x['brand_key'], $x['model_key'], $x['repair_key'], $x['low_pence'], $x['medium_pence'], $x['high_pence'], substr((string) $x['checked_on'], 0, 10)]);
$old = DB::table('ra_market_repair_prices')->orderBy('id')->get()->map(fn ($x) => (array) $x)->all();
$a = array_map($line, $old); $z = array_map($line, array_values($put)); sort($a); sort($z);
if ($apply && $a === $z) exit("ALREADY LOADED: nothing to change.\n");
if ($apply) {
    $data = gzencode(json_encode($old));
    if (@file_put_contents($copy = $copies.date('Ymd-His').'.json.gz', $data) !== strlen($data)) exit("STOPPED: the copy could not be saved.\n");
    chmod($copy, 0600);
    echo 'copy kept: ~/backups/'.basename($copy).' ('.count($old)." rows)\n";
}
DB::beginTransaction();
DB::table('ra_market_repair_prices')->delete();
foreach (array_chunk(array_values($put), 300) as $some) DB::table('ra_market_repair_prices')->insert(array_map(fn ($x) => $x + ['created_at' => now(), 'updated_at' => now()], $some));
$seen = $with = [];
foreach (SHOPS as $shop) {
    $n = 0; $filled = 0; $spread = 0; $shown = [];
    foreach (Sheet::rows($shop, $models[$shop]) as $id => $rows) {
        $m = $models[$shop]->firstWhere('id', $id);
        foreach ($rows as $x) {
            $n++;
            if (!$x['market']) continue;
            $filled++; $shown[$id] = $with[$shop] = true;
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
echo ($apply ? 'LOADED' : 'PREVIEW, nothing loaded').': '.count($seen).' of the '.LINES." repairs show on a shop's sheet, in ".count($with).' of '.count(SHOPS).' shops. Market rows: '.count($put)." (before: ".count($old)."). Shops' own prices unchanged.\n";
echo 'models on the list that no shop has: '.count($miss).' ('.array_sum($miss)." repairs)\n  ".implode('; ', array_map(fn ($k, $n) => "$k ($n)", array_keys($miss), $miss))."\n";
if ($also) echo 'one line for several names ('.count($also).'): '.implode('; ', array_map(fn ($k, $v) => $k.' = '.implode(' + ', $v), array_keys($also), $also))."\n";
$rest = [];
foreach ($list as $i => $r) if (!isset($seen[$i]) && !isset($miss[$r['brand'].' '.$r['model']])) $rest[$r['repair']] = ($rest[$r['repair']] ?? 0) + 1;
arsort($rest);
echo 'model matched, but no shop has that repair as its own row: '.array_sum($rest)."\n  ".implode('; ', array_map(fn ($k, $n) => "$k ($n)", array_keys($rest), $rest))."\n";
if (!$apply) {
    // Names that differ only by 5G. They may be other phones with other parts, so they are shown here and never matched.
    $near = [];
    foreach ($list as $r) if (isset($miss[$n = $r['brand'].' '.$r['model']]) && ($k = $same(Sheet::brand($r['brand'], $r['model']), $r['model'])))
        foreach ([$k.'5g', preg_replace('/5g$/', '', $k)] as $k2) if ($k2 !== $k && ($x = array_intersect_key($loose[$k2] ?? [], $mine))) $near[$n] = implode(' + ', array_column($x, 1));
    echo 'not matched, but a shop has the name with or without 5G ('.count($near).'): '.implode('; ', array_map(fn ($k, $v) => "$k ~ $v", array_keys($near), $near))."\n";
    $names = [];
    foreach (SHOPS as $shop) foreach (Sheet::rows($shop, $models[$shop]) as $id => $rows) foreach ($rows as $x) { $n = &$names[$x['repair'].' ['.($x['kind'] ?? '-').']']; $n[0] = ($n[0] ?? 0) + 1; unset($n); }
    arsort($names);
    echo 'repair names on the sheets, rows of each: '.implode('; ', array_map(fn ($k, $n) => "$k $n[0]", array_keys($names), $names))."\n";
    $many = [];
    foreach (SHOPS as $shop) foreach (Sheet::rows($shop, $models[$shop]) as $id => $rows) foreach (collect($rows)->whereNotNull('kind')->whereNull('market')->groupBy('kind') as $k => $some) if (count($some) > 1) $many[$k.': '.$some->pluck('repair')->unique()->sort()->implode(' + ')] = ($many[$k.': '.$some->pluck('repair')->unique()->sort()->implode(' + ')] ?? 0) + 1;
    arsort($many);
    foreach (array_slice($many, 0, 14, true) as $k => $n) echo "  several rows for one repair, $k ($n models)\n";
}
