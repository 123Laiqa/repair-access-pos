<?php
// Read-only facts a trade website needs: whose website shows it, whose phones it sells. Counts only, no prices, names of people or IMEIs. Usage: trade-site-look.php <app> <file "web shop=stock shop">
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
use App\Services\{RaWebsiteLive, RaTradeCredit};
use App\Services\Phones\{PhoneSale, PhoneTrade, Accounts};
if (!preg_match('/^(\d+)=(\d+)$/', trim((string) @file_get_contents($argv[2])), $m)) exit("the control file needs: web shop=stock shop\n");
[$web, $shop] = [(int) $m[1], (int) $m[2]];
foreach (['website' => $web, 'stock' => $shop] as $k => $id) { $s = DB::table('ra_shops')->find($id); echo "$k shop $id: ".($s ? "{$s->name} | {$s->status} | test copy ".($s->test_copy ? 'yes' : 'no').' | logo '.($s->logo_path ? 'yes' : 'no') : 'not found')."\n"; }
foreach (DB::table('ra_frontend_sites')->whereIn('ra_shop_id', [$web, $shop])->orderBy('id')->get() as $f) echo "address {$f->host} | shop {$f->ra_shop_id} | {$f->status} | website ".($f->storefront_enabled ? 'yes' : 'no')."\n";
echo 'phones module '.(PhoneTrade::shop($shop) ? 'on' : 'off').' | accounts '.(Accounts::on($shop) ? 'on' : 'off').' | credit accounts '.(app(RaTradeCredit::class)->enabled($shop) ? 'on' : 'off')."\n";
foreach (DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNull('deleted_at')->get() as $b) {
    $q = DB::table('ra_serial_units as u')->leftJoin('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->where('u.ra_shop_id', $shop)->where('u.ra_branch_id', $b->id)->where('u.status', 'in_stock');
    echo "branch {$b->id} | ready to sell ".(clone $q)->count().' | without a price '.(clone $q)->whereNull('i.sale_pence')->count().' | kinds '.(clone $q)->distinct()->count('u.ra_product_id').' | VAT '.(clone $q)->groupBy('i.tax')->selectRaw('i.tax, count(*) n')->pluck('n', 'tax')->map(fn ($n, $t) => ($t ?: 'none').":$n")->implode(' ').' | VAT choices on a sale '.(implode(',', array_keys(PhoneSale::taxes($shop, (int) $b->id))) ?: 'none')."\n";
}
foreach (DB::table('ra_phone_products as k')->join('ra_serial_units as u', 'u.ra_product_id', '=', 'k.ra_product_id')->leftJoin('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->where('u.ra_shop_id', $shop)->where('u.status', 'in_stock')->groupBy('k.ra_product_id', 'k.type', 'k.make', 'k.model', 'k.capacity', 'k.grade', 'k.colour')
    ->selectRaw('k.type, k.make, k.model, k.capacity, k.grade, k.colour, count(*) n, count(distinct i.sale_pence) prices')->get() as $r) echo '  '.implode(' | ', array_map(fn ($v) => $v ?? '-', (array) $r))."\n";
$l = RaWebsiteLive::state($web);
echo 'theme '.($l['theme']['slug'] ?? 'none').' | preview '.($l['preview'] ?? 'none').' | main '.($l['domain'] ?? 'none').' | connected '.($l['connected'] ? 'yes' : 'no').' | self go live '.(RaWebsiteLive::enabled() ? 'on' : 'off')."\n";
foreach (RaWebsiteLive::check($web)['checks'] as $c) echo '  '.($c['ok'] ? 'ok  ' : 'NO  ').$c['label'].($c['ok'] ? '' : ' | '.$c['detail'])."\n";
echo 'owners: website shop '.DB::table('users')->where('ra_shop_id', $web)->where('ra_role', 'owner')->where('ra_status', 'active')->count().', stock shop '.DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->count()."\n";
