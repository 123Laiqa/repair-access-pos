<?php
// Loads the approved UK market prices for the buy and sell price sheet. Never touches a shop's own prices.
// Usage: php device-market-prices.php /path/to/app prices.csv preview|apply
// The list itself stays on the server, outside the public repository. Loading the same list again changes nothing.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\DevicePrices\RaDevicePriceSheet as Sheet;
use App\Services\DevicePrices\RaModelSpelling as Spelling;
use App\Services\DevicePricing\RaReferencePrices as Refs;
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Support\Facades\DB;
$apply = ($argv[3] ?? '') === 'apply';
if (!Refs::enabled()) exit("STOPPED: market prices are switched off.\n");
const SIDES = ['sell' => ['cex-cash', 'CeX (cash)', 'buyback_cash', 'CeX'], 'buy' => ['fonehouse', 'Fonehouse', 'retail_sale', 'Fonehouse']];

$h = fopen($argv[2], 'r');
$head = fgetcsv($h, null, ',', '"', '');
$list = [];
while ($r = fgetcsv($h, null, ',', '"', '')) $list[] = array_combine($head, $r);
fclose($h);
$name = fn ($r) => $r['brand'].' '.$r['model'];
$bad = array_filter($list, fn ($r) => !isset(SIDES[$r['side']]) || SIDES[$r['side']][3] !== $r['source'] || $r['currency'] !== 'GBP' || $r['region'] !== 'GB' || Refs::grade($r['condition']) === null || ($r['storage'] === 'Any') !== ($r['condition'] === 'Faulty')
    || !ctype_digit($r['low_pence'].$r['medium_pence'].$r['high_pence']) || !(100 <= (int) $r['low_pence'] && (int) $r['low_pence'] <= (int) $r['medium_pence'] && (int) $r['medium_pence'] <= (int) $r['high_pence'] && (int) $r['high_pence'] <= 400000));
echo 'list: '.count($list).' lines, '.count($bad)." that can't be right\n";
if ($bad || count($list) !== 1057) exit("STOPPED: this is not the approved list.\n");

$hash = fn () => hash('sha256', DB::table('ra_sell_valuations')->orderBy('id')->get(['id', 'offer_pence'])->toJson().DB::table('ra_products')->orderBy('id')->get(['id', 'price_pence', 'is_active'])->toJson());
$before = $hash();
DB::beginTransaction();
$svc = app(Refs::class);
$known = [];
foreach ($svc->models() as $id => $m) $known[mb_strtolower(Models::brand((string) $m['brand'], $m['name']))."\0".Spelling::key(Models::brand((string) $m['brand'], $m['name']), $m['name'])][] = $id;
echo 'shared catalogue: '.array_sum(array_map('count', $known))." models\n";
$lost = [];
foreach ($list as $r) { $b = Models::brand($r['brand'], $r['model']); if (count($known[mb_strtolower($b)."\0".Spelling::key($b, $r['model'])] ?? []) !== 1) $lost[$name($r)] = count($known[mb_strtolower($b)."\0".Spelling::key($b, $r['model'])] ?? []); }
foreach (SIDES as $side => [$key, $title, $type, $source]) {
    $src = DB::table('ra_reference_sources')->where('key', $key)->first();
    $id = $src->id ?? DB::table('ra_reference_sources')->insertGetId(['key' => $key, 'name' => $title, 'price_type' => $type, 'status' => 'proposed', 'allowed_uses' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    // Show only: shops see these beside their own prices, and nothing can copy them into a shop's prices.
    $svc->updateSource((int) $id, ['status' => 'approved', 'allowed_uses' => ['show'], 'licence_note' => "Shown as a guide on the owner's instruction, 24 Dec 2026, from a list read that day. The site's own terms have not been checked."], 0);
    DB::table('ra_reference_prices')->where('source_id', $id)->where('entered_via', 'list')->delete();
    $rows = array_values(array_map(fn ($r) => ['brand' => $r['brand'], 'model' => $r['model'], 'storage' => $r['storage'] === 'Any' ? null : $r['storage'], 'grade' => $r['condition'], 'price_pence' => (int) $r['medium_pence'],
        'low_pence' => (int) $r['low_pence'], 'high_pence' => (int) $r['high_pence'], 'link' => $r['example_link'], 'observed_at' => $r['observed_at']], array_filter($list, fn ($r) => $r['side'] === $side)));
    $n = $svc->ingest((int) $id, $rows, 'list', null);
    $ok = $svc->review(DB::table('ra_reference_prices')->where('source_id', $id)->where('entered_via', 'list')->pluck('id')->all(), 'accepted', 0);
    echo "$side ($title): {$n['saved']} lines, {$n['matched']} matched, {$n['unmatched']} not matched, {$n['ambiguous']} unclear, $ok accepted\n";
    foreach (DB::table('ra_reference_prices')->where('source_id', $id)->where('entered_via', 'list')->where('match_status', '<>', 'matched')->get(['raw_brand', 'raw_model', 'storage_gb', 'match_status']) as $x)
        if (!isset($lost["$x->raw_brand $x->raw_model"])) $size["$x->raw_model"][$x->storage_gb ?: 'any'] = true;
}
if (!empty($size)) echo 'memory sizes the shared catalogue does not list: '.implode('; ', array_map(fn ($k, $v) => $k.' '.implode('/', array_keys($v)), array_keys($size), $size))."\n";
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
