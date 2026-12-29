<?php
// Sets a shop's trade website up on its test address: joins the website shop to the stock shop, first settings, logo and pictures.
// Settings the owner has already changed are kept. Usage: trade-site-set.php <app> <json {web, stock, branch, settings}> <folder with pictures.json and its files>
if (PHP_SAPI !== 'cli' || empty($argv[3])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Services\TradeSite\TradeSite;
use App\Services\RaWebsiteLive;
$d = json_decode((string) @file_get_contents($argv[2]), true);
if (!isset($d['web'], $d['stock'], $d['branch'], $d['settings'])) exit("the control file needs web, stock, branch and settings\n");
if (!DB::table('ra_shops')->where('id', $d['web'])->exists() || !DB::table('ra_branches')->where('id', $d['branch'])->where('ra_shop_id', $d['stock'])->exists()) exit("FAIL: shop or branch not found\n");
if (!RaWebsiteLive::previewHost((int) $d['web'])) exit("FAIL: this shop has no test website\n");
$row = DB::table('ra_trade_sites')->where('web_shop_id', $d['web'])->first();
if ($row && ((int) $row->stock_shop_id !== (int) $d['stock'] || $row->live_design)) exit("FAIL: already set up with another stock shop, or live. Nothing changed.\n");
$touched = $row && DB::table('ra_audit_logs')->where('ra_shop_id', $d['stock'])->where('action', 'like', 'trade_site.setting')->exists();
if (!$row) $id = DB::table('ra_trade_sites')->insertGetId(['web_shop_id' => $d['web'], 'stock_shop_id' => $d['stock'], 'ra_branch_id' => $d['branch'], 'settings' => json_encode($d['settings']), 'created_at' => now(), 'updated_at' => now()]);
else { $id = $row->id; if (!$touched) DB::table('ra_trade_sites')->where('id', $id)->update(['settings' => json_encode($d['settings']), 'updated_at' => now()]); }
$dir = TradeSite::dir((object) ['id' => $id]);
if (!is_dir($dir)) mkdir($dir, 0750, true);
$n = 0;
foreach (glob($argv[3].'/*') ?: [] as $f) if (preg_match('/^(pictures\.json|[a-z0-9_-]{1,60}\.(webp|png|jpg))$/D', basename($f)) && copy($f, $dir.'/'.basename($f))) $n++;
echo ($row ? 'updated' : 'made').' trade website '.$id.($touched ? ', owner settings kept' : '').", $n files\n";
$s = TradeSite::forWeb((int) $d['web']);
if (!$s) exit("not showing: the switch or the phones module is off\n");
$lines = TradeSite::lines($s);
echo 'kinds '.count($lines).', phones '.array_sum(array_column($lines, 'n')).', without a picture '.count(array_filter($lines, fn ($l) => !App\Services\TradeSite\Pictures::find(App\Services\TradeSite\Pictures::all($s), $l['model'], $l['col']))).', logo '.($s->set['logo_file'] && is_file($dir.'/'.$s->set['logo_file']) ? 'yes' : 'no').', opens at '.TradeSite::webUrl($s)."\n";
foreach ($lines as $l) echo '  '.implode(' | ', [$l['model'], $l['st'], $l['col'], $l['g'], $l['n']])."\n";
