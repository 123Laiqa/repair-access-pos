<?php
// Read-only: what the repair price sheet has to show for Phone Labs and the test shop. Counts and yes/no only; no prices, no names.
// Usage: php price-sheet-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RepairPrices\RaPartSellers;
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
$yn = fn ($b) => $b ? 'yes' : 'no';
echo 'market prices loaded: '.Illuminate\Support\Facades\DB::table('ra_market_repair_prices')->count()."\n";
echo 'supplier price lists on: '.$yn(config('ra_supplier_catalogue.enabled')).' | trade buying on: '.$yn(config('ra_trade_invites.enabled') && config('ra_trade_invites.buying'))."\n";
foreach ([3, 24] as $shop) {
    $t = microtime(true);
    $all = Sheet::models($shop);
    $rows = collect(Sheet::rows($shop, $all))->flatten(1);
    $sellers = RaPartSellers::sellers($shop);
    $parts = $sellers ? collect(RaPartSellers::parts($shop, $all, $all))->flatten(2)->count() : 0;
    echo "shop $shop | sheet on: ".$yn(Sheet::on($shop)).' | models '.$all->count().' | brands '.$all->pluck('brand')->unique()->take(12)->implode(', ').' | rows '.$rows->count().' | with your price '.$rows->whereNotNull('price')->count()
        .' | sellers '.count($sellers)." | parts matched $parts | ".round((microtime(true) - $t) * 1000)." ms\n";
}
