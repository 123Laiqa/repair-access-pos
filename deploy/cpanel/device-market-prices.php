<?php
// Loads the approved UK market prices for the buy and sell price page. Never touches a shop's own prices.
// Usage: php device-market-prices.php /path/to/app prices.csv preview|apply|undo
// The list itself stays on the server, outside the public repository. The list it replaces is paused, not deleted; undo swaps them back.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\DevicePrices\RaDevicePriceSheet as Sheet;
use App\Services\DevicePrices\RaModelSpelling as Spelling;
use App\Services\DevicePricing\RaReferencePrices as Refs;
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Support\Facades\DB;
$mode = $argv[3] ?? 'preview';
$apply = $mode === 'apply';
if (!Refs::enabled()) exit("STOPPED: market prices are switched off.\n");
const LIST_SHA = '3543f31d31b62dc1943eec1db0a8b30e1d9c77a580bd13585730166942034e62';
const LINES = 4476;
const SIDES = ['sell' => ['uk-market-sell', 'UK market prices, customer sells', 'buyback_cash'], 'buy' => ['uk-market-buy', 'UK market prices, customer buys', 'retail_sale']];
const BEFORE = ['cex-cash', 'fonehouse'];
// The list's grades and the names suggested prices are kept under (config/ra_price_page.php, 'from').
const GRADES = ['sell' => ['Excellent' => 'As new', 'Good' => 'Very good', 'Fair' => 'Good', 'Faulty' => 'Faulty'], 'buy' => ['A' => 'As new', 'B' => 'Very good', 'C' => 'Good']];
$sources = fn ($keys) => DB::table('ra_reference_sources')->whereIn('key', $keys);
$new = array_column(SIDES, 0);
if ($mode === 'undo') {
    if (!$sources($new)->exists()) exit("STOPPED: there is nothing to undo.\n");
    DB::transaction(function () use ($sources, $new) {
        $sources($new)->update(['status' => 'paused', 'updated_at' => now()]);
        $sources(BEFORE)->update(['status' => 'approved', 'updated_at' => now()]);
    });
    exit("UNDONE: the earlier market prices show again. Shops' own prices unchanged.\n");
}
if (hash_file('sha256', $argv[2]) !== LIST_SHA) exit("STOPPED: this is not the approved list.\n");

$h = fopen($argv[2], 'r');
$head = fgetcsv($h, null, ',', '"', '');
$head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
$list = [];
while ($r = fgetcsv($h, null, ',', '"', '')) $list[] = array_combine($head, $r);
fclose($h);
$name = fn ($r) => $r['brand'].' '.$r['model'];
$bad = array_filter($list, fn ($r) => !isset(GRADES[$r['side']][$r['condition']]) || $r['currency'] !== 'GBP' || $r['region'] !== 'GB' || ($r['storage'] === 'Any') !== ($r['condition'] === 'Faulty')
    || !($r['storage'] === 'Any' || $r['storage'] === 'Not shown' || Refs::storage($r['storage']) > 0) || !ctype_digit($r['low_pence'].$r['medium_pence'].$r['high_pence'])
    || !(100 <= (int) $r['low_pence'] && (int) $r['low_pence'] <= (int) $r['medium_pence'] && (int) $r['medium_pence'] <= (int) $r['high_pence'] && (int) $r['high_pence'] <= 400000));
echo 'list: '.count($list).' lines, '.count($bad)." that can't be right\n";
if ($bad || count($list) !== LINES) exit("STOPPED: this is not the approved list.\n");

$hash = fn () => hash('sha256', DB::table('ra_sell_valuations')->orderBy('id')->get(['id', 'offer_pence'])->toJson().DB::table('ra_products')->orderBy('id')->get(['id', 'price_pence', 'is_active'])->toJson());
$before = $hash();
if ($apply) {
    $copy = getenv('HOME').'/backups/market-device-prices-before-'.date('Ymd-His').'.json.gz';
    $data = gzencode(json_encode(['sources' => DB::table('ra_reference_sources')->get(), 'prices' => DB::table('ra_reference_prices')->get()]));
    if (@file_put_contents($copy, $data) !== strlen($data)) exit("STOPPED: the copy could not be saved.\n");
    echo 'copy kept: ~/backups/'.basename($copy)."\n";
}
DB::beginTransaction();
$svc = app(Refs::class);
$models = $svc->models();
$known = $exact = [];
foreach ($models as $id => $m) {
    $b = Models::brand((string) $m['brand'], $m['name']);
    $known[mb_strtolower($b)."\0".Spelling::key($b, $m['name'])][] = $id;
    $exact[mb_strtolower($b)."\0".Refs::normalise($m['name'])][] = $id;
}
echo 'shared catalogue: '.count($models)." models\n";
// One catalogue model by exactly this name, else one by the same model written another way.
$find = function ($r) use ($known, $exact) {
    $b = Models::brand($r['brand'], $r['model']);
    $hits = $exact[mb_strtolower($b)."\0".Refs::normalise($r['model'])] ?? $known[mb_strtolower($b)."\0".Spelling::key($b, $r['model'])] ?? [];
    return count($hits) === 1 ? [$hits[0], 1] : [null, count($hits)];
};
$lost = $size = $vague = [];
foreach (SIDES as $side => [$key, $title, $type]) {
    $id = $sources([$key])->value('id') ?? DB::table('ra_reference_sources')->insertGetId(['key' => $key, 'name' => $title, 'price_type' => $type, 'status' => 'proposed', 'allowed_uses' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    // Show only: shops see these beside their own prices, and nothing can copy them into a shop's prices.
    $svc->updateSource((int) $id, ['status' => 'approved', 'allowed_uses' => ['show'], 'licence_note' => "Shown as a guide on the owner's instruction, 26 Dec 2026, from a list read 18 to 26 December. The sites' own terms have not been checked."], 0);
    DB::table('ra_reference_prices')->where('source_id', $id)->where('entered_via', 'list')->delete();
    $rows = []; $n = ['matched' => 0, 'unmatched' => 0, 'ambiguous' => 0];
    foreach ($list as $r) {
        if ($r['side'] !== $side) continue;
        [$model, $hits] = $find($r);
        $gb = Refs::storage(in_array($r['storage'], ['Any', 'Not shown'], true) ? null : $r['storage']);
        $status = $model ? 'matched' : ($hits ? 'ambiguous' : 'unmatched');
        if (!$model) $lost[$name($r)] = $hits;
        elseif ($gb && $models[$model]['storage'] && !in_array($gb, $models[$model]['storage'], true)) { $size[$name($r)][$gb] = true; $status = 'unmatched'; }
        // No memory size on the website: used only where the model comes in one size, so it can't stand beside the wrong one.
        elseif ($r['storage'] === 'Not shown' && count($models[$model]['storage'] ?? []) > 1) { $vague[$name($r)] = true; $status = 'unmatched'; }
        $n[$status]++;
        $rows[] = ['source_id' => $id, 'master_model_id' => $status === 'matched' ? $model : null, 'raw_brand' => $r['brand'], 'raw_model' => $r['model'], 'storage_gb' => $gb, 'grade' => GRADES[$side][$r['condition']],
            'region' => 'GB', 'currency' => 'GBP', 'price_type' => $type, 'price_pence' => (int) $r['medium_pence'], 'low_pence' => (int) $r['low_pence'], 'high_pence' => (int) $r['high_pence'],
            'link' => mb_substr($r['example_link'], 0, 255), 'observed_at' => $r['observed_at'].' 00:00:00', 'entered_via' => 'list', 'entered_by' => null, 'match_status' => $status, 'review_status' => 'pending', 'created_at' => now(), 'updated_at' => now()];
    }
    foreach (array_chunk($rows, 200) as $some) DB::table('ra_reference_prices')->insert($some);
    $ok = $svc->review(DB::table('ra_reference_prices')->where('source_id', $id)->where('entered_via', 'list')->pluck('id')->all(), 'accepted', 0);
    echo "$side: ".count($rows)." lines, {$n['matched']} matched, {$n['unmatched']} not matched, {$n['ambiguous']} unclear, $ok accepted\n";
}
$old = $sources(BEFORE)->pluck('id');
echo 'earlier list paused, kept: '.DB::table('ra_reference_prices')->whereIn('source_id', $old)->where('entered_via', 'list')->count().' lines; entered another way under those two: '.DB::table('ra_reference_prices')->whereIn('source_id', $old)->where('entered_via', '<>', 'list')->count()."\n";
$sources(BEFORE)->update(['status' => 'paused', 'updated_at' => now()]);
if ($size) echo 'memory sizes the shared catalogue does not list ('.count($size).' models): '.implode('; ', array_map(fn ($k, $v) => $k.' '.implode('/', array_keys($v)), array_keys($size), $size))."\n";
if ($vague) echo 'no memory size given and the model comes in several: '.implode('; ', array_keys($vague))."\n";
$listed = [];
foreach ($list as $r) { $b = Models::brand($r['brand'], $r['model']); $listed[mb_strtolower($b)."\0".Spelling::key($b, $r['model'])] = $name($r); }
$anywhere = [];
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $shop) {
    if (!Sheet::on((int) $shop) || ($models = Models::models((int) $shop))->isEmpty()) continue;
    $n = ['sell' => 0, 'buy' => 0]; $seen = []; $rows = 0; $f = 0;
    foreach (Sheet::rows((int) $shop, $models) as $id => $some) foreach ($some as $x) { $rows++; foreach ($n as $s => $_) if ($x['market'][$s]) { $n[$s]++; $seen[$id] = true; } if (array_filter($x['market']['fill'] ?? [])) $f++; }
    $mine = [];
    foreach ($models as $m) if ($hit = $listed[mb_strtolower($m->brand)."\0".Spelling::key($m->brand, $m->model)] ?? null) $mine[$hit] = $anywhere[$hit] = true;
    echo "shop $shop: ".$models->count()." models, $rows rows, {$n['sell']} show a Sell market price, {$n['buy']} a Buy one, on ".count($seen).' models; '.count($mine).' of the '.count($listed)." listed models are in this shop".($f ? ", $f FILLABLE" : '')."\n";
}
if ($hash() !== $before) { DB::rollBack(); exit("STOPPED: a shop's own price would have changed. Nothing was loaded.\n"); }
$apply ? DB::commit() : DB::rollBack();
echo ($apply ? 'LOADED' : 'PREVIEW, nothing loaded').". Shops' own prices unchanged.\n";
echo 'listed models not in the shared catalogue: '.count($lost).($lost ? ' ('.implode('; ', array_map(fn ($k, $v) => $k.($v ? " x$v" : ''), array_keys($lost), $lost)).')' : '')."\n";
$none = array_diff(array_values($listed), array_keys($anywhere));
echo 'listed models no shop has: '.count($none).' ('.implode('; ', $none).")\n";
