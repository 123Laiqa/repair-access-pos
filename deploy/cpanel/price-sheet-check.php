<?php
// Read-only: what the repair price sheet has to show for every open shop, and how much Eva each has. Counts and yes/no only; no prices, no names.
// Usage: php price-sheet-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RepairPrices\RaPartSellers;
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
$yn = fn ($b) => $b ? 'yes' : 'no';
echo 'market prices loaded: '.Illuminate\Support\Facades\DB::table('ra_market_repair_prices')->count()."\n";
echo 'supplier price lists on: '.$yn(config('ra_supplier_catalogue.enabled')).' | trade buying on: '.$yn(config('ra_trade_invites.enabled') && config('ra_trade_invites.buying'))."\n";
foreach (Illuminate\Support\Facades\DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $shop) {
    $shop = (int) $shop; $eva = App\Services\AgentPro\EvaVoice::class; $lim = $eva::limits($shop);
    echo "shop $shop | chat ".$yn(App\Services\AgentChat\RaAgentChat::on($shop)).' | Eva '.$yn($eva::on($shop))." | minutes a day: calls {$lim['live']['limit']}, push to talk {$lim['ptt']['limit']}".' | plan '.(App\Services\AgentPro\AgentProSettings::tier($shop)['name'] ?? 'none')
        .' | video '.$yn(App\Services\Videos\RaVideos::on($shop)).' | seller ID '.$yn(App\Services\RaSellerIds::on($shop)).' | owners '.App\Models\User::where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->count()."\n";
    $t = microtime(true);
    $all = Sheet::models($shop);
    $rows = collect(Sheet::rows($shop, $all))->flatten(1);
    $sellers = RaPartSellers::sellers($shop);
    $parts = $sellers ? collect(RaPartSellers::parts($shop, $all, $all))->flatten(2)->count() : 0;
    echo "shop $shop | sheet on: ".$yn(Sheet::on($shop)).' | models '.$all->count().' | brands '.$all->pluck('brand')->unique()->take(12)->implode(', ').' | rows '.$rows->count().' | with your price '.$rows->whereNotNull('price')->count()
        .' | sellers '.count($sellers)." | parts matched $parts | ".round((microtime(true) - $t) * 1000)." ms\n";
}
