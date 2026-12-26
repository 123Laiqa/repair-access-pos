<?php
// Tries the one price page on every open shop's real data inside a transaction that is always undone: nothing is kept. Counts only; no prices, no names.
// Usage: php price-page-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\Prices\{RaPriceAccessories as Acc, RaPriceGrades as Grades, RaPriceModels as Models, RaPricePage as Page, RaPriceStock as Stock};
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use App\Services\StorefrontCatalogue as Web;
use App\Support\StorefrontTenant as Tenant;
use Illuminate\Support\Facades\DB;
config(['cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array']); // nothing tried here may stay behind or go out
$live = (string) config('ra_price_page.shops');
echo "on now for: $live\n";
$web = function (int $shop, ?int $branch) {
    if (!$branch) return ['items' => []];
    Tenant::use($shop, $branch, 'check.example.test');
    try {
        $items = collect(Web::items(true))->map(fn ($i) => ($i['channel'] ?? '').'|'.($i['id'] ?? '').'|'.json_encode([$i['price'] ?? null, $i['stock'] ?? null, collect($i['services'] ?? [])->sort()->values(), $i['branchRepairPrices'] ?? null]))->sort()->values()->all();
        return ['items' => $items];
    } finally { Tenant::reset(); }
};
$bad = 0;
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $shop) {
    $shop = (int) $shop; $t = microtime(true); $at = 'start';
    $branch = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->orderBy('id')->value('id');
    $user = (int) DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->value('id');
    DB::beginTransaction();
    try {
        config(['ra_price_page.shops' => $live]);
        $at = 'website before'; $before = $web($shop, $branch);
        config(['ra_price_page.shops' => 'all']);
        $at = 'grades'; Grades::splitShop($shop);
        $at = 'website after'; $after = $web($shop, $branch);
        $gone = count(array_diff($before['items'], $after['items'])); $new = count(array_diff($after['items'], $before['items']));
        $at = 'models'; $all = Sheet::models($shop); $n = [];
        foreach (['repairs', 'buy', 'sell'] as $tab) {
            $at = $tab; $rows = Page::rows($shop, $tab, $all);
            if ($tab === 'repairs') Page::repairColumns($shop, $rows, $all); else Page::columns($shop, $tab);
            $n[] = "$tab ".collect($rows)->flatten(1)->sum(fn ($r) => count(array_filter($r['cells'], fn ($c) => $c['p'] || $c['q'])));
            $at = "$tab check"; Page::check($shop, $tab);
        }
        $at = 'accessories'; $cats = Acc::categories($shop); $n[] = 'accessories '.count(Acc::items($shop)).' in '.count($cats).' categories'; Acc::check($shop);
        if ($branch) {
            $at = 'stock'; $n[] = 'stock lines '.count(Stock::devices($shop, (int) $branch, $all));
            foreach ($cats as $c) Stock::accessories($shop, (int) $branch, $c, $all, 0);
            Stock::accessories($shop, (int) $branch, null, $all, 0);
        }
        if ($gone || $new) $bad++;
        echo "shop $shop ok | website items ".count($before['items'])." -> ".count($after['items']).", different $gone/$new | models ".$all->count().' | '.implode(' | ', $n).' | '.round((microtime(true) - $t) * 1000)." ms\n";
    } catch (Throwable $e) {
        $bad++; echo "shop $shop PROBLEM at $at: ".get_class($e).' '.basename($e->getFile()).':'.$e->getLine().' '.($e instanceof Illuminate\Database\QueryException ? 'query' : mb_substr($e->getMessage(), 0, 120))."\n";
    } finally {
        DB::rollBack(); config(['ra_price_page.shops' => $live]);
    }
}
echo $bad ? "NOT READY: $bad\n" : "ALL SHOPS OK\n";
