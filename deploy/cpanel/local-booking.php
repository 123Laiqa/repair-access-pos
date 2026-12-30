<?php
// Local postcode booking for one shop. "look" is read-only. "set" saves that shop's booking ways and charges from a private
// control file, after keeping what was there; "undo" puts the kept copy back. No customer details are read or printed.
// "try" makes sample bookings on the shop's test address inside a database transaction that is always undone, with email off.
// Usage: php local-booking.php /path/to/app look|set|undo|try <json: {shop, methods, charges, bands, fee_mode, text}>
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

if ($argv[2] === 'try') {
    Illuminate\Support\Facades\Mail::fake(); Illuminate\Support\Facades\Queue::fake();
    // Only the postcode service is really called.
    Illuminate\Support\Facades\Http::fake(fn ($r) => parse_url($r->url(), PHP_URL_HOST) === 'lookup.xyzmart.shop' ? null : Illuminate\Support\Facades\Http::response('', 200));
    $site = DB::table('ra_frontend_sites')->where('ra_shop_id', $shop)->where('storefront_enabled', 1)->where('host', 'like', 'testweb.%')->first();
    if (!$site) exit("FAIL: no test address\n");
    $branch = (int) $site->default_branch_id;
    App\Support\StorefrontTenant::use($shop, $branch, $site->host);
    $S = App\Services\StorefrontRequests::class;
    $why = fn (Throwable $e) => $e instanceof Illuminate\Validation\ValidationException ? implode(' ', collect($e->errors())->flatten()->all()) : get_class($e).' '.mb_substr($e->getMessage(), 0, 200);
    $near = $d['try'][0];
    foreach ($d['try'] as $pc) {
        try { $r = $S::repairQuote(['method' => 'collect', 'address' => ['postcode' => $pc]]); echo "collect $pc: ".($r['miles'] ?? '?').' miles, £'.number_format($r['feePence'] / 100, 2)."\n"; }
        catch (Throwable $e) { echo "collect $pc: refused, ".$why($e)."\n"; }
    }
    $item = collect(App\Services\StorefrontCatalogue::items(false, $branch))->first(fn ($i) => $i['channel'] === 'repair' && !empty($i['services']));
    $service = array_values($item['services'])[0]; $visit = null;
    foreach (app(App\Services\RaWebsiteSettings::class)->visitTimes($shop, $branch, now('Europe/London')->addDay()->format('Y-m-d'), 14)['days'] as $day => $times) if ($times) { $visit = $day.' '.end($times); break; }
    $rows = fn () => DB::table('ra_storefront_requests')->count().'/'.DB::table('ra_public_repair_requests')->count();
    $before = $rows();
    foreach (['store' => ['visit' => $visit], 'postal' => ['mode' => 'postal', 'serviceKey' => 'standard'], 'collect' => ['mode' => 'collect_return', 'visit' => $visit], 'collect without a time' => ['mode' => 'collect_return'],
        'home' => ['mode' => 'at_home']] as $name => $x) {
        $method = strtok($name, ' ');
        DB::beginTransaction();
        try {
            $fee = $method === 'store' || $method === 'home' ? 0 : $S::repairQuote(['method' => $method, 'address' => ['postcode' => $near]])['feePence'];
            $in = ['key' => (string) Illuminate\Support\Str::uuid(), 'type' => 'repair', 'name' => 'Sample Check', 'email' => 'sample.check@example.com', 'phone' => '07000 000000', 'notes' => '', 'terms' => true,
                'method' => $method, 'total' => (int) round($service[1] * 100) + $fee, 'model' => $item['id'], 'service' => $service[0]] + (isset($x['visit']) ? ['visit' => $x['visit']] : []);
            if ($method !== 'store') $in += ['fulfilment' => array_diff_key($x, ['visit' => 1]), 'address' => ['house' => '1', 'street' => 'Sample Street', 'town' => 'Sample', 'postcode' => $near]];
            else $in['branch'] = $branch;
            $r = $S::submit($in);
            $row = DB::table('ra_public_repair_requests')->where('reference', $r['ref'])->first(['service_method', 'fee_pence', 'appointment_at', 'status']);
            echo "$name: booked, repair £".number_format($service[1], 2).', total £'.number_format($r['total'] / 100, 2).", saved as $row->service_method fee $row->fee_pence time ".($row->appointment_at ?? 'none')." $row->status\n";
        } catch (Throwable $e) { echo "$name: refused, ".$why($e)."\n"; }
        finally { DB::rollBack(); }
    }
    foreach (['sell', 'buy'] as $w) echo "$w collection: ".($q->quote($shop, $w, 'collection', ['postcode' => $near, 'branch_id' => $branch])['available'] ? 'ON' : 'off')."\n";
    echo "bookings before and after: $before ".$rows()."\n";
    exit;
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
