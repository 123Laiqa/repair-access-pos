<?php
// Read-only: what a shop has in its POS and what its website is given to show, so an empty site explains itself.
// Counts, switches and yes/no only: no prices, customers or people. Usage: php site-empty-check.php /path/to/app <shop ids...>
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\StorefrontCatalogue;
use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
foreach (array_slice($argv, 2) as $id) {
    $id = (int) $id;
    try {
        $s = DB::table('ra_shops')->find($id); echo "== $id {$s->name} status={$s->status} main branch={$s->main_branch_id}\n";
        $n = fn ($t, $w = []) => DB::table($t)->where('ra_shop_id', $id)->where($w)->count();
        foreach (DB::table('ra_branches')->where('ra_shop_id', $id)->get() as $b) {
            echo "  branch $b->id active=$b->is_active deleted=".($b->deleted_at ? 'yes' : 'no').' | '.implode(' ', array_map(fn ($k) => $k.'='.(trim((string) ($b->$k ?? '')) !== '' ? 'filled' : 'EMPTY'), ['address', 'postcode', 'phone', 'mobile', 'landline', 'email', 'opening_hours', 'hours_structured']))."\n";
        }
        echo '  models '.$n('ra_catalog_devices').', active '.$n('ra_catalog_devices', ['active' => 1]).', types '.$n('ra_device_types').', brands '.$n('ra_device_brands')."\n";
        echo '  repairs '.$n('ra_repair_services').', active '.$n('ra_repair_services', ['is_active' => 1]).', on website '.$n('ra_repair_services', ['publish_website' => 1]).', both '.$n('ra_repair_services', ['is_active' => 1, 'publish_website' => 1]).', with a price '.DB::table('ra_repair_services')->where('ra_shop_id', $id)->where('price_pence', '>', 0)->count()."\n";
        echo '  drafts on the price page '.$n('ra_price_changes')."\n";
        foreach (DB::table('ra_products as p')->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $id)->groupBy('d.channel')->selectRaw('d.channel, count(*) n, sum(p.is_active) a, sum(p.publish_website) w')->get() as $p) echo '  products '.($p->channel ?? 'no channel').": $p->n, active $p->a, on website $p->w\n";
        echo '  stock lines above zero '.DB::table('ra_stocks')->where('ra_shop_id', $id)->where('quantity', '>', 0)->count().', phones customers can sell '.(Illuminate\Support\Facades\Schema::hasTable('ra_buyback_prices') ? $n('ra_buyback_prices') : '?')."\n";
        foreach (DB::table('ra_storefront_domains')->where('ra_shop_id', $id)->get() as $d) echo "  address $d->domain branch=".($d->default_branch_id ?? '-')."\n";
        foreach (DB::table(App\Support\RaFrontendSites::TABLE)->where('ra_shop_id', $id)->get() as $d) echo "  connection $d->host $d->status storefront=$d->storefront_enabled preview=".($d->preview_only ?? '?')."\n";
        StorefrontTenant::use($id, $s->main_branch_id ? (int) $s->main_branch_id : null, null);
        $items = collect(StorefrontCatalogue::items(true));
        echo '  website is given: '.($items->countBy('channel')->toJson()).', ask for quote '.count(StorefrontCatalogue::$quotes)."\n";
        $c = App\Services\RaStorefrontPublicContact::profile($id, StorefrontTenant::publicProfile());
        $yes = fn ($v) => is_array($v) ? count($v) : (trim((string) $v) !== '' ? 'yes' : 'NO');
        $c = ($c['publicContact'] ?? []) + $c; // the website reads the contact details from here
        echo '  contact given: '; foreach (['name', 'phone', 'email', 'address', 'opening_hours', 'branches'] as $k) echo $k.'='.$yes($c[$k] ?? '').' '; echo "\n";
        foreach ((array) ($c['branches'] ?? []) as $b) { $b = (array) $b; echo '   shown branch: '; foreach (['name', 'phone', 'email', 'address', 'opening_hours'] as $k) echo $k.'='.$yes($b[$k] ?? '').' '; echo "\n"; }
        foreach (DB::table('ra_audit_logs')->where('ra_shop_id', $id)->where(fn ($q) => $q->where('action', 'like', '%price%')->orWhere('action', 'like', '%publish%')->orWhere('action', 'like', '%import%')->orWhere('action', 'like', 'website.%'))->orderByDesc('id')->limit(12)->get(['action', 'created_at']) as $l) echo "   $l->created_at $l->action\n";
    } catch (Throwable $e) { echo '  stopped: '.get_class($e).': '.mb_substr($e->getMessage(), 0, 200)."\n"; }
}
