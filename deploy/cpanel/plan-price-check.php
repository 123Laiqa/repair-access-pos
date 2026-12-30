<?php
// Read-only: everything the Plugins page can sell, with the price saved in Super Admin, and which have none. Usage: plan-price-check.php <pos folder>
[$_, $dir] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$m = fn ($p) => $p === null ? 'NO PRICE' : '£'.number_format($p / 100, 2);
foreach (DB::table('ra_marketing_plans')->orderBy('sort')->get() as $p) echo "plan {$p->key} | {$p->service} | {$p->name} | ".($p->delivery ?: '-').' | '.$m($p->price_pence).($p->active ? '' : ' | hidden').' | points '.count(array_filter(preg_split('/\r?\n/', (string) $p->features)))."\n";
foreach (DB::table('ra_platform_products')->orderBy('sort')->get() as $p) echo "product {$p->code} | {$p->name} | setup ".$m($p->setup_fee_pence).' | year '.$m($p->annual_fee_pence).($p->active ? '' : ' | hidden')."\n";
foreach (App\Services\RaResell::settings() as $k => $s) echo "service $k | {$s['name']} | ".$m($s['price_pence']).($s['enabled'] ? ' | offered' : ' | not offered').($s['account_ready'] ? '' : ' | our account not set up')."\n";
echo 'free for now: '.(App\Services\RaKeepFree::on() ? 'yes' : 'no').'; plans page on: '.(App\Services\RaMarketingPlans::plansOn() ? 'yes' : 'no').'; apps list on: '.(config('ra_platform_tools.features_catalogue') ? 'yes' : 'no').'; services on: '.(App\Services\RaResell::shopFacing() ? 'yes' : 'no')."\n";
// Which shops have the cards, and does the page draw for the test shop's own people (nothing is saved).
if (class_exists(App\Services\RaPluginCards::class)) {
    echo 'shops with the cards: '.DB::table('ra_shops')->orderBy('id')->pluck('id')->filter(fn ($s) => App\Services\RaPluginCards::ready((int) $s))->implode(',')."\n";
    foreach (App\Models\User::where('ra_shop_id', 24)->where('ra_status', 'active')->orderBy('id')->get()->unique('ra_role') as $u) {
        if (!App\Services\RaPluginCards::on($u)) { echo "{$u->ra_role}: no cards\n"; continue; }
        Illuminate\Support\Facades\Auth::setUser($u); $r = Illuminate\Http\Request::create('/pos/manage-features'); $r->setLaravelSession(app('session')->driver('array')); $r->setUserResolver(fn () => $u); app()->instance('request', $r);
        view()->share('errors', new Illuminate\Support\ViewErrorBag());
        $html = app(App\Http\Controllers\RaManageFeaturesController::class)->index($r)->render();
        echo "{$u->ra_role}: cards ".substr_count($html, '<article class="pl-card"').', free '.substr_count($html, 'pl-price free').', plans '.substr_count($html, 'data-pl="paid"').', no price '.substr_count($html, 'none">Price to be confirmed').', switches '.substr_count($html, 'role="switch"')."\nPLUGINCARDS=works\n";
    }
}
