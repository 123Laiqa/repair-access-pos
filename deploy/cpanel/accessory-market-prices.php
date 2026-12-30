<?php
// Loads the approved accessory market prices as suggestions for the Accessories tab. Never touches a shop's own prices, drafts or website.
// Usage: php accessory-market-prices.php /path/to/app prices.csv preview|apply|undo|count   (count is for a test copy of the database)
// The list stays on the server. Website names and links in it are never saved in the POS and never printed. Undo puts the newest copy back.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\DevicePrices\RaModelSpelling as Spelling;
use App\Services\DevicePricing\RaReferencePrices as Refs;
use App\Services\Prices\{RaAccessorySuggest as Suggest, RaFindAccessories as Find, RaPriceAccessories as Page};
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use Illuminate\Support\Facades\DB;
const LIST_SHA = '88259224336da7afb1bc09a1c7d9f855e8cfedf8812e458b417b9884a2ffdb06';
const LINES = 962;
const T = 'ra_market_accessory_prices';
// The list's words for something the page has a place for. Anything else keeps its own words, and shows only where a shop uses the same ones.
const PLACE = [
    'Screen protectors|Tempered glass' => 'tempered glass', 'Screen protectors|Privacy glass' => 'privacy glass', 'Screen protectors|Camera lens protector' => 'camera glass',
    'Cases|Clear case' => 'clear case', 'Cases|Magnetic case' => 'magnetic case', 'Cases|Silicone or soft case' => 'silicone case', 'Cases|Tough case' => 'tough case', 'Cases|Wallet or folio case' => 'wallet case',
    'Earphones and headphones|Wired earphones, 3.5mm' => 'Wired earphones 3.5mm', 'Earphones and headphones|Wired earphones, Lightning' => 'Wired earphones Lightning', 'Earphones and headphones|Wired earphones, USB-C' => 'Wired earphones USB-C',
    'Earphones and headphones|Wireless earbuds' => 'Wireless earbuds', 'Earphones and headphones|Over-ear wired headphones' => 'Headphones wired', 'Earphones and headphones|Over-ear wireless headphones' => 'Headphones wireless',
    'Power banks|10,000mAh' => 'Power bank 10,000 mAh', 'Power banks|20,000mAh' => 'Power bank 20,000 mAh',
];
$mode = $argv[3] ?? 'preview'; $apply = $mode === 'apply';
$own = function () {
    $h = [];
    foreach (['ra_products' => ['id', 'price_pence', 'trade_price_pence', 'is_active'], 'ra_price_changes' => null, 'ra_accessory_picks' => null, 'ra_catalog_product_details' => null, 'ra_catalog_categories' => null] as $t => $cols)
        if (Illuminate\Support\Facades\Schema::hasTable($t)) $h[$t] = hash('sha256', DB::table($t)->orderBy('id')->get($cols ?? ['*'])->toJson());
    return $h;
};
$before = $own(); $copies = getenv('HOME').'/backups/market-accessory-prices-before-';
if ($mode === 'undo') {
    $all = glob($copies.'*.json.gz') ?: exit("STOPPED: there is no copy to put back.\n");
    $rows = json_decode((string) gzdecode((string) file_get_contents($last = end($all))), true);
    if (!is_array($rows)) exit("STOPPED: the copy can't be read.\n");
    DB::transaction(function () use ($rows) { DB::table(T)->delete(); foreach (array_chunk($rows, 300) as $some) DB::table(T)->insert($some); });
    exit('UNDONE: '.count($rows).' earlier suggestions are back, from ~/backups/'.basename($last).'. Shops\' own prices '.($own() === $before ? 'unchanged' : 'CHANGED').".\n");
}
if (hash_file('sha256', $argv[2]) !== LIST_SHA) exit("STOPPED: this is not the approved list.\n");
$h = fopen($argv[2], 'r'); $head = fgetcsv($h, null, ',', '"', ''); $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
$list = []; while ($r = fgetcsv($h, null, ',', '"', '')) $list[] = array_combine($head, $r); fclose($h);
$bad = array_filter($list, fn ($r) => $r['currency'] !== 'GBP' || $r['region'] !== 'GB' || !ctype_digit($r['low_pence'].$r['medium_pence'].$r['high_pence'])
    || !((int) $r['low_pence'] >= 50 && (int) $r['low_pence'] <= (int) $r['medium_pence'] && (int) $r['medium_pence'] <= (int) $r['high_pence'] && (int) $r['high_pence'] <= 60000));
echo 'list: '.count($list).' lines, '.count($bad)." with a price that can't be right\n";
if ($bad || count($list) !== LINES) exit("STOPPED: this is not the approved list.\n");

$shops = DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->filter(fn ($i) => Page::on($i))->values();
$models = $shops->mapWithKeys(fn ($s) => [$s => Sheet::models($s)]);
// The same model whoever writes it, as for the repair prices. A 5G name stays another phone unless it was only ever sold as 5G.
$maker = fn (string $b) => preg_match('/^(xiaomi|redmi|poco)\b/i', $b) ? 'xiaomi' : (preg_match('/^amazon\b/i', $b) ? 'amazon' : (preg_match('/^(apple|iphone)$/i', $b) ? 'apple' : mb_strtolower($b)));
$same = function (string $b, string $model) use ($maker): ?string {
    if (($k = $maker($b)) === 'apple') return null;
    $m = ' '.Refs::normalise(preg_replace('/\b(xt|cph|lna|crt|phz|phy|le|h|g|d|x|dub|tb)-?\d{3,4}(-\w+)?\b/i', ' ', $model)).' ';
    if (preg_match('/^(redmi|poco)$/i', $b, $x) && !str_contains($m, ' '.strtolower($x[1]).' ')) $m = ' '.strtolower($x[1]).$m;
    $m = str_replace(' ', '', preg_replace('/ (4g|lte|galaxy|moto|samsung|google|huawei|oneplus|honor|sony|motorola|amazon|oppo|xiaomi)(?= )/', '', $m));
    return $m === '' ? null : $k."\0".$m;
};
$spell = fn (string $b, string $m) => $maker($b)."\0".(preg_match('/^(redmi|poco)\b/i', $b, $x) ? Spelling::key('Xiaomi', $x[1].' '.Sheet::modelKey($b, $m)) : Spelling::key($b, $m));
$live = $loose = $mine = [];
$learn = function (string $b, string $m, bool $shop) use (&$live, &$loose, &$mine, $spell, $same) {
    $to = [mb_strtolower($b), Sheet::modelKey($b, $m)]; $id = implode("\0", $to);
    $live[$spell($b, $m)][$id] = $to; if ($k = $same($b, $m)) $loose[$k][$id] = $to; if ($shop) $mine[$id] = true;
};
foreach ($models as $some) foreach ($some as $m) $learn($m->brand, $m->model, true);
foreach (app(Refs::class)->models() as $m) $learn(Sheet::brand((string) $m['brand'], $m['name']), $m['name'], false);
$owned = $written = [];
foreach ($list as $r) if ($r['model'] !== 'Any phone') {
    $b = Sheet::brand($r['brand'], $r['model']); $owned[mb_strtolower($b)."\0".Sheet::modelKey($b, $r['model'])] = $r['brand'].'|'.$r['model'];
    if ($k = $same($b, $r['model'])) $written[$k][$r['brand'].'|'.$r['model']] = true;
}
$put = $from = $miss = $also = $clash = []; $at = now(); $seenOn = max(array_column($list, 'observed_at')).' 12:00:00';
foreach ($list as $i => $r) {
    $any = $r['model'] === 'Any phone'; $kind = $r['accessory'].'|'.$r['type'];
    $item = isset(PLACE[$kind]) ? ($any ? Suggest::full(PLACE[$kind]) : Suggest::base(PLACE[$kind])) : mb_strtolower($r['accessory'].': '.$r['type']);
    $to = [['', '']];
    if (!$any) {
        $b = Sheet::brand($r['brand'], $r['model']); $name = $r['brand'].'|'.$r['model']; $me = [mb_strtolower($b), Sheet::modelKey($b, $r['model'])];
        $hits = $live[$spell($b, $r['model'])] ?? [];
        if (($k = $same($b, $r['model'])) && count($written[$k]) === 1) $hits += $loose[$k] ?? [];
        $hits = array_filter($hits, fn ($id) => ($owned[$id] ?? $name) === $name, ARRAY_FILTER_USE_KEY);
        $some = array_intersect_key($hits, $mine);
        if (!$some) $miss[$r['brand'].' '.$r['model']][] = $i;
        if (count($some) > 1) $also[$r['brand'].' '.$r['model']] = array_column($some, 1);
        $to = [implode("\0", $me) => $me] + $hits;
    }
    foreach ($to as [$bk, $mk]) {
        $id = "$bk\0$mk\0$item"; if (isset($put[$id])) { $clash[] = "$mk $item"; continue; }
        $put[$id] = ['item_key' => mb_substr($item, 0, 120), 'brand_key' => mb_substr($bk, 0, 60), 'model_key' => mb_substr($mk, 0, 120), 'low_pence' => (int) $r['low_pence'], 'medium_pence' => (int) $r['medium_pence'], 'high_pence' => (int) $r['high_pence'], 'created_at' => $at, 'updated_at' => $seenOn];
        $from[$id] = $i;
    }
}
echo 'two lines for one place, the first is used: '.count($clash).($clash ? ' ('.implode('; ', $clash).')' : '')."\n";
$old = DB::table(T)->orderBy('id')->get()->map(fn ($x) => (array) $x)->all();
if ($apply) {
    $data = gzencode(json_encode($old)); $copy = $copies.date('Ymd-His').'.json.gz';
    if (@file_put_contents($copy, $data) !== strlen($data)) exit("STOPPED: the copy could not be saved.\n");
    chmod($copy, 0600); echo 'copy kept: ~/backups/'.basename($copy).' ('.count($old)." rows)\n";
}
DB::beginTransaction();
DB::table(T)->delete(); foreach (array_chunk(array_values($put), 300) as $some) DB::table(T)->insert($some);
if ($mode === 'count') {
    require __DIR__.'/accessory-types-count.php';
    DB::rollBack(); exit($own() === $before ? "COUNT, nothing changed. ACCESSORYCOUNT=ok\n" : "STOPPED: something of a shop's own changed.\n");
}
// What each shop's page now offers, asked with the page's own lookup. $shape keeps the line's keys so a hit can be traced to the list.
$seen = $with = []; $cats = 0; $find = [];
foreach (Find::catalogue() as $c) if ($c['goes'] === 'any') $find['f|'.$c['k']] = Suggest::line('any', $c['n']);
foreach (Suggest::market($find, collect()) as $k => $_) $find[$k][] = 'hit';
foreach ($shops as $s) {
    $lines = []; $picks = Find::picks($s); $cat = Page::categories($s); if ($cat) $cats++;
    foreach ($cat as $c) {
        $cols = $c['subs'] ?: [$c['id'] => $c['n']];
        if ($c['goes'] === 'model') foreach ($cols as $id => $n) foreach ($models[$s] as $m) { if (Find::on($picks, $id, (string) $m->id)) $lines["$id|$m->id"] = Suggest::line('model', $n, (string) $m->id); }
        if ($c['goes'] === 'plug') foreach ($cols as $id => $n) foreach (array_keys(Page::PLUGS) as $p) $lines["$id|$p"] = Suggest::line('plug', $n, $p);
    }
    $mode = array_column($cat, 'goes', 'id'); $root = []; foreach ($cat as $id => $c) { $root[$id] = $id; foreach ($c['subs'] as $x => $_) $root[$x] = $id; }
    $names = DB::table('ra_catalog_product_details as d')->join('ra_products as p', 'p.id', '=', 'd.product_id')->where('d.ra_shop_id', $s)->where('d.channel', 'accessories')->whereNotNull('d.category_id')->get(['p.id', 'p.name', 'd.category_id']);
    foreach ($names as $p) if (($mode[$root[$p->category_id] ?? 0] ?? '') === 'any') $lines["p|$p->id"] = Suggest::line('any', $p->name);
    $hit = Suggest::market($lines, $models[$s]); $by = $models[$s]->keyBy('id'); $on = []; $anyN = 0;
    foreach ($hit as $k => $_) {
        [$item, $model, $plug] = $lines[$k]; $m = $model ? $by[$model] : null; $id = ($m ? mb_strtolower($m->brand) : '')."\0".($m ? Sheet::modelKey($m->brand, $m->model) : '')."\0".($plug === null ? $item : trim($item.' '.mb_strtolower($plug)));
        if (isset($from[$id])) $seen[$from[$id]] = true; $m ? $on[$model] = 1 : $anyN++;
    }
    if ($hit) $with[] = $s;
    echo "shop $s: ".$models[$s]->count().' models, '.($cat ? count($cat).' accessory categories, '.count($hit).' places show a suggestion ('.count($on)." models, $anyN any-phone items)" : 'no accessory categories started yet')."\n";
    foreach ($cat as $c) echo "   {$c['n']} [{$c['goes']}".($c['set'] ? '' : ', guessed').']: '.(implode(', ', $c['subs']) ?: '-').' | items '.$names->filter(fn ($p) => ($root[$p->category_id] ?? 0) === $c['id'])->count()."\n";
}
if ($own() !== $before) { DB::rollBack(); exit("STOPPED: something of a shop's own would have changed. Nothing was loaded.\n"); }
// Lines that will show as soon as a shop starts the usual categories and has the model, or ticks the item.
$ready = array_filter(array_keys($list), fn ($i) => isset(PLACE[$list[$i]['accessory'].'|'.$list[$i]['type']]) && !isset($seen[$i]));
$apply ? DB::commit() : DB::rollBack();
echo ($apply ? 'LOADED' : 'PREVIEW, nothing loaded').': '.count($put).' suggestion rows from '.LINES.' lines (before: '.count($old).'). '.count($seen).' lines show on a shop now, '.(LINES - count($seen)).' do not. '.count($with).' of '.$shops->count()." shops show some. Shops' own prices, drafts and categories unchanged.\n";
$noPlace = $noModel = $noItem = [];
foreach ($list as $i => $r) if (!isset($seen[$i])) {
    $n = $r['brand'].' '.$r['model'];
    if (!isset(PLACE[$r['accessory'].'|'.$r['type']])) $noPlace[$r['accessory'].': '.$r['type']] = ($noPlace[$r['accessory'].': '.$r['type']] ?? 0) + 1;
    elseif (isset($miss[$n])) $noModel[$n] = ($noModel[$n] ?? 0) + 1; else $noItem[$r['type'].' / '.$n] = 1;
}
foreach (['no such kind on the page' => $noPlace, 'no shop has the model' => $noModel, 'has a place, but no shop has the item or the column yet' => $noItem] as $w => $x) echo "not showing, $w: ".array_sum($x)."\n  ".implode('; ', array_map(fn ($k, $n) => "$k ($n)", array_keys($x), $x))."\n";
echo 'Find accessories items with a suggestion: '.implode('; ', array_keys(array_filter($find, fn ($l) => end($l) === 'hit')))."\n";
echo 'one line for several names: '.implode('; ', array_map(fn ($k, $v) => $k.' = '.implode(' + ', $v), array_keys($also), $also))."\n";
echo "ACCESSORYPRICES=ok\n";
