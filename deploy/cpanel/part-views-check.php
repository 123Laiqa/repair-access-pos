<?php
// Part views on the parts website: totals for each day and the last parts. With a control file ("SKU=n" lines) it takes our own
// test views of today off again, never below what is there. Usage: php part-views-check.php /path/to/app [file]
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\Spt\{RaSptPartViews, RaSptWebsite};
use Illuminate\Support\Facades\DB;
$shop = RaSptWebsite::shop(); $t = fn () => DB::table('ra_spt_part_views')->where('ra_shop_id', $shop);
echo 'shop '.$shop.' | counting '.(RaSptPartViews::available() ? 'on' : 'off').' | parts known '.count((fn () => $this->parts())->call(new RaSptPartViews))."\n";
try { $r = Illuminate\Support\Facades\Http::acceptJson()->timeout(20)->get(rtrim((string) config('ra_spt.base_url'), '/').'/website/catalog/products'); echo 'list answers '.$r->status().' '.$r->header('Content-Type').' '.strlen($r->body()).' bytes '.count((array) $r->json('data'))." parts\n"; } catch (Throwable $e) { echo 'list: '.class_basename($e).' '.mb_substr(preg_replace('#https?://\S+#', '', $e->getMessage()), 0, 120)."\n"; }
foreach (is_file($argv[2] ?? '') ? file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $l) {
    if (!preg_match('/^([A-Za-z0-9-]{1,60})=(\d{1,2})$/', trim($l), $m)) continue;
    $r = $t()->where('day', RaSptPartViews::today())->where('sku', $m[1])->first();
    if (!$r || $r->views < (int) $m[2]) { echo "$m[1]: not enough views, left alone\n"; continue; }
    $r->views == (int) $m[2] ? $t()->where('id', $r->id)->delete() : $t()->where('id', $r->id)->decrement('views', (int) $m[2]);
    echo "$m[1]: $m[2] test view(s) taken off\n";
}
foreach ($t()->selectRaw('day, count(*) as parts, sum(views) as v')->groupBy('day')->orderByDesc('day')->limit(14)->get() as $d) echo "$d->day: $d->parts parts, $d->v views\n";
foreach ($t()->orderByDesc('day')->orderByDesc('views')->limit(15)->get() as $r) echo "  $r->day $r->sku | $r->model | $r->name | $r->category | $r->brand | $r->views\n";
