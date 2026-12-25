<?php
// Read-only: reads one shop's own old website and compares it with that shop's POS prices. Saves nothing, on either side.
// Usage: php site-copy-check.php /path/to/live/app /path/to/release/pos SHOP HOST
[, $live, $new, $shop, $host] = $argv; $shop = (int) $shop;
require $live.'/vendor/autoload.php';
$app = require $live.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (['PageReader', 'SiteReader', 'SiteCopy'] as $c) require_once "$new/app/Services/SiteCopy/$c.php";
config(['ra_site_copy' => require "$new/config/ra_site_copy.php"]);
use App\Services\SiteCopy\{SiteCopy, SiteReader};
use Illuminate\Support\Facades\DB;
$sum = fn () => md5(json_encode([DB::table('ra_repair_services')->where('ra_shop_id', $shop)->orderBy('id')->get(['id', 'price_pence']), DB::table('ra_products')->where('ra_shop_id', $shop)->orderBy('id')->get(['id', 'price_pence', 'website_price_pence']), DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->orderBy('id')->get(['id', 'offer_pence'])]));
$before = $sum(); $t = microtime(true); $s = SiteReader::all($host, 420); $c = SiteCopy::compare($shop, $s['items']);
$g = fn ($p) => number_format($p / 100, 2, '.', '');
echo 'read '.$s['opened'].' pages, '.count($s['items']).' prices, '.round(microtime(true) - $t).'s'.($s['stage'] !== 'end' ? ', stopped before the end' : '')."\n";
echo "pos {$c['pos']} | same {$c['same']} | different ".count($c['diff']).' | only there '.count($c['only'])." | unsure {$c['unsure']} | sell {$c['sell']}\n";
foreach ($c['diff'] as $r) echo "D|$r->kind|$r->name|".$g($r->web).'|'.$g($r->pos).'|'.($r->odd ? 'ODD '.$r->odd : '')."\n";
foreach ($c['both'] as $r) echo "B|$r->kind|$r->name|".$g($r->web)."|$r->odd\n";
foreach ($c['only'] as $r) echo "O|$r->kind|$r->name|".$g($r->web).'|'.($r->odd ?? '')."\n";
foreach ($c['doubt'] as $n) echo "U|$n\n";
foreach (DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->orderBy('device_brand')->orderBy('device_model')->get(['device_brand', 'device_model', 'repair_name', 'price_pence', 'ask_quote']) as $r) echo "P|$r->device_brand|$r->device_model|$r->repair_name|".$g($r->price_pence).($r->ask_quote ? '|ask' : '')."\n";
foreach (DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)->orderBy('brand')->get(['brand', 'model']) as $r) echo "M|$r->brand|$r->model\n";
echo $sum() === $before ? "no POS price changed\n" : "WARNING: a POS price changed while this ran\n";
