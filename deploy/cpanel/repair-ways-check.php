<?php
// Read-only: which repair booking ways and website chat each shop has switched on, and the switches behind them.
// Switches, charges in pence and counts only; no people. Usage: php repair-ways-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$b = fn ($v) => $v ? 'on' : 'off';
echo 'repair ways '.$b(config('ra_website_home.repair_modes_enabled')).', home sections '.$b(config('ra_website_home.enabled')).', tables '.$b(App\Services\RaWebsiteHome::installed())
    .' | live chat '.$b(config('ra_live_chat.enabled')).', price lookup '.$b(config('ra_live_chat.quote_api_enabled')).', ai '.$b(config('ra_live_chat.ai_available'))."\n";
foreach (DB::table('ra_shops')->orderBy('id')->get(['id', 'status']) as $s) {
    $m = DB::table('ra_workflow_service_methods')->where('ra_shop_id', $s->id)->where('workflow', 'repair')->get()->keyBy('method');
    $c = Schema::hasTable('ra_live_chat_settings') ? DB::table('ra_live_chat_settings')->where('ra_shop_id', $s->id)->first() : null;
    if ($m->isEmpty() && !$c) continue;
    $n = DB::table('ra_live_chat_threads')->where('ra_shop_id', $s->id)->count();
    echo "shop $s->id $s->status | repair: ".($m->isEmpty() ? 'never set' : $m->map(fn ($r, $k) => $k.'='.($r->enabled ? 'ON' : 'off').($r->charge_enabled ? '' : '(free)'))->implode(' '))
        .' | charges '.DB::table('ra_service_charges')->where('ra_shop_id', $s->id)->where('active', 1)->whereIn('charge_key', ['postal_repair', 'collection_repair', 'on_site_repair', 'postal_return'])->pluck('price_pence', 'charge_key')->toJson()
        .' areas '.DB::table('ra_postcode_tariffs')->where('ra_shop_id', $s->id)->count().'/'.DB::table('ra_town_tariffs')->where('ra_shop_id', $s->id)->count().'/'.DB::table('ra_distance_bands')->where('ra_shop_id', $s->id)->count()
        .' | chat '.($c ? $b($c->enabled) : 'never set')." threads $n\n";
}
