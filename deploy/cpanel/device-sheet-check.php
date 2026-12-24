<?php
// Read-only: what the buy and sell price sheet finds in each shop. Condition names and counts only; no prices, no customers.
// Usage: php device-sheet-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$yn = fn ($b) => $b ? 'yes' : 'no';
echo 'sheet shops: '.(config('ra_device_sheet.shops') ?? 'not released').' | market prices on: '.$yn(config('ra_reference_prices.enabled')).' rows '.(Schema::hasTable('ra_reference_prices') ? DB::table('ra_reference_prices')->count() : 'none')."\n";
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $shop) {
    $conds = DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->orderBy('id')->get();
    $v = DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->whereNull('junked_at');
    $p = DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')->where('p.is_active', 1);
    $drive = Schema::hasTable('ra_google_drive_connections') && DB::table('ra_google_drive_connections')->where('ra_shop_id', $shop)->exists();
    echo "shop $shop | models ".DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)->count().' | shop pays '.(clone $v)->count().' (no size '.(clone $v)->whereNull('storage_gb')->count().', with colour '.(clone $v)->where('colour', '<>', '')->count().', with RAM '.(clone $v)->whereNotNull('memory_gb')->count().', to review '.(clone $v)->whereNotNull('condition_review')->count().')'
        .' | shop charges '.(clone $p)->count().' (no model '.(clone $p)->whereNull('d.device_id')->count().', no size '.(clone $p)->whereNull('d.storage_gb')->count().', with colour '.(clone $p)->where('d.colour', '<>', '')->count().') | drive '.$yn($drive)."\n";
    echo '   models with no type or brand link: '.DB::table('ra_catalog_devices as m')->where('m.ra_shop_id', $shop)->where('m.active', 1)->whereNotExists(fn ($q) => $q->from('ra_device_brands as b')->join('ra_device_types as t', 't.id', '=', 'b.device_type_id')->whereColumn('b.id', 'm.device_brand_id')->whereColumn('b.device_type_id', 'm.device_type_id')->whereColumn('b.ra_shop_id', 'm.ra_shop_id'))->count()."\n";
    if (class_exists(App\Services\DevicePrices\RaDevicePriceSheet::class) && App\Services\DevicePrices\RaDevicePriceSheet::on((int) $shop)) {
        $t = microtime(true);
        $rows = array_merge(...array_values(App\Services\DevicePrices\RaDevicePriceSheet::rows((int) $shop, App\Services\RepairPrices\RaRepairPriceSheet::models((int) $shop)) ?: [[]]));
        echo '   sheet ON: rows '.count($rows).', with a Sell price '.count(array_filter($rows, fn ($x) => $x['sell'] !== null)).', with a Buy price '.count(array_filter($rows, fn ($x) => $x['buy'] !== null)).', kept elsewhere '.App\Services\DevicePrices\RaDevicePriceSheet::olderOffers((int) $shop).' + '.App\Services\DevicePrices\RaDevicePriceSheet::others((int) $shop).', '.round(microtime(true) - $t, 1)."s\n";
    }
    foreach ($conds as $c) echo '   condition "'.$c->name.'" '.($c->active ? 'on' : 'off')." $c->scope_mode".($c->legacy_seeded ? ' (made by the POS)' : '').' lines '.count(json_decode($c->bullets, true) ?: []).' prices '.DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('trade_condition_id', $c->id)->count()."\n";
    foreach ((clone $p)->groupBy('d.condition')->selectRaw('d.condition as c, COUNT(*) as n')->limit(15)->get() as $x) echo '   products marked "'.$x->c.'": '.$x->n."\n";
}
