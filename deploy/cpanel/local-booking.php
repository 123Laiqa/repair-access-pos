<?php
// Local postcode booking for one shop. "look" is read-only. "set" saves that shop's booking ways and charges from a private
// control file, after keeping what was there; "undo" puts the kept copy back. No customer details are read or printed.
// Usage: php local-booking.php /path/to/app look|set|undo <json: {shop, methods, charges, bands, fee_mode, text}>
if (PHP_SAPI !== 'cli' || empty($argv[3])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaServiceQuote;
use App\Services\RaWebsiteHome;
use Illuminate\Support\Facades\DB;

$d = json_decode((string) @file_get_contents($argv[3]), true);
$shop = (int) ($d['shop'] ?? 0);
if (!$shop || !DB::table('ra_shops')->where('id', $shop)->exists()) exit("FAIL: shop not found\n");
$tables = ['ra_workflow_service_methods', 'ra_service_charges', 'ra_distance_bands', 'ra_postcode_tariffs', 'ra_town_tariffs'];
$keep = dirname($argv[3]).'/local-booking-before-'.$shop.'.json';
$q = app(RaServiceQuote::class);

if ($argv[2] === 'set') {
    if (!is_file($keep)) {
        $old = ['shops' => DB::table('ra_shops')->where('id', $shop)->first(['distance_fee_mode'])];
        foreach ($tables as $t) $old[$t] = DB::table($t)->where('ra_shop_id', $shop)->get();
        $old['text'] = app(RaWebsiteHome::class)->methodText($shop);
        if (!file_put_contents($keep, json_encode($old))) exit("FAIL: could not keep a copy. Nothing changed.\n");
        chmod($keep, 0600);
    }
    DB::transaction(function () use ($q, $shop, $d) {
        $q->saveMethods($shop, $d['methods']);
        $q->saveCharges($shop, $d['charges']);
        foreach ($d['bands'] as $type => $bands) $q->saveBands($shop, $type, $bands);
        $q->setFeeMode($shop, $d['fee_mode']);
        if (!empty($d['text'])) app(RaWebsiteHome::class)->saveMethodText($shop, $d['text']);
    });
    echo "saved\n";
}
if ($argv[2] === 'undo') {
    if (!is_file($keep)) exit("FAIL: no kept copy\n");
    $old = json_decode(file_get_contents($keep), true);
    DB::transaction(function () use ($old, $tables, $shop) {
        foreach ($tables as $t) { DB::table($t)->where('ra_shop_id', $shop)->delete(); foreach ($old[$t] as $r) DB::table($t)->insert($r); }
        DB::table('ra_shops')->where('id', $shop)->update((array) $old['shops']);
        app(RaWebsiteHome::class)->saveMethodText($shop, $old['text']);
    });
    echo "put back\n";
}

echo 'local lookup '.(config('ra_postcode.local_enabled') ? 'on' : 'off').' for this shop: '.(class_exists(App\Services\RaLocalPostcodeLookup::class) && App\Services\RaLocalPostcodeLookup::enabledFor($shop) ? 'yes' : 'no')."\n";
foreach (DB::table('ra_frontend_sites')->where('ra_shop_id', $shop)->get() as $s) echo "site $s->host status $s->status storefront ".(int) $s->storefront_enabled.' preview only '.(int) ($s->preview_only ?? 0)." branch $s->default_branch_id\n";
foreach (DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNull('deleted_at')->get() as $b) {
    echo "branch $b->id active ".(int) $b->is_active." postcode $b->postcode pin $b->latitude,$b->longitude hours ".(int) $b->hours_structured." slot $b->slot_minutes min x $b->slot_capacity\n";
    $v = app(App\Services\RaWebsiteSettings::class)->visitTimes($shop, (int) $b->id, now('Europe/London')->format('Y-m-d'));
    foreach ($v['days'] as $day => $t) echo "  $day: ".count($t).' free'.($t ? ' '.$t[0].' to '.end($t) : '')."\n";
}
foreach (['ra_workflow_service_methods' => ['workflow', 'method', 'enabled', 'charge_enabled'], 'ra_service_charges' => ['charge_key', 'price_pence', 'active'],
    'ra_distance_bands' => ['booking_type', 'min_miles', 'max_miles', 'price_pence'], 'ra_postcode_tariffs' => ['booking_type', 'postcode_prefix', 'price_pence'], 'ra_town_tariffs' => ['booking_type', 'town', 'price_pence']] as $t => $cols) {
    $rows = DB::table($t)->where('ra_shop_id', $shop)->orderBy('id')->get($cols);
    echo "$t ".$rows->count()."\n"; foreach ($rows as $r) echo '  '.implode(' ', (array) $r)."\n";
}
echo 'fee mode '.DB::table('ra_shops')->where('id', $shop)->value('distance_fee_mode').', text '.json_encode(app(RaWebsiteHome::class)->methodText($shop))."\n";
