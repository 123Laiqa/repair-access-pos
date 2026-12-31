<?php
// Read-only: opens Prices > Accessories as each shop's owner, taken back afterwards, and gives one mark for all shops' own prices, names and stock.
// Compare the mark before and after a switch. Prints no names and no prices.  Usage: php accessory-tab-check.php /path/to/app
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']);
use Illuminate\Http\Request; use Illuminate\Support\Facades\{Auth, DB, Http, Schema}; Http::fake(fn () => Http::response('', 503));
$host = (string) config('ra_portals.staff_host');
$mark = function (int $s): string {
    $h = '';
    foreach (['ra_products' => ['id', 'name', 'price_pence', 'trade_price_pence', 'website_price_pence', 'publish_website', 'is_active'], 'ra_stocks' => ['id', 'ra_product_id', 'quantity'], 'ra_catalog_categories' => ['id', 'name', 'active']] as $t => $c) {
        if (!Schema::hasTable($t)) continue;
        $h = hash('sha256', $h.DB::table($t)->where('ra_shop_id', $s)->orderBy('id')->get(array_values(array_filter($c, fn ($x) => Schema::hasColumn($t, $x))))->toJson());
    }
    return $h;
};
echo 'new types: '.config('ra_price_page.accessory_types.shops')."\n"; $all = ''; $ok = 0; $bad = 0;
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $id) {
    $m = $mark((int) $id); $all .= $m;
    $u = App\Models\User::where('ra_shop_id', $id)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
    if (!$u) { echo "shop $id: no owner to open it as; own records ".substr($m, 0, 8)."\n"; continue; }
    DB::beginTransaction();
    try {
        Auth::guard('web')->setUser($u); $r = Request::create("https://$host/pos/prices/accessories"); $s = app('session')->driver('array'); $s->start(); $s->put('ra_mfa_passed', $u->id); $r->setLaravelSession($s);
        $x = $kernel->handle($r); $h = (string) $x->getContent(); $c = $x->getStatusCode(); $to = $c === 302 ? ' to '.parse_url((string) $x->headers->get('Location'), PHP_URL_PATH) : '';
        $fine = $c === 200 && !str_contains($h, 'Whoops'); $fine ? $ok++ : $bad++;
        echo "shop $id: ".$c.$to.', '.strlen($h).' long'.(str_contains($h, 'Sort them') ? ', offers Sort them' : '').'; own records '.substr($m, 0, 8)."\n";
    } catch (Throwable $e) { $bad++; echo "shop $id: FAILED ".get_class($e).' '.basename($e->getFile()).':'.$e->getLine()."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
}
echo "opened $ok, not opened $bad; all shops' own records: ".substr(hash('sha256', $all), 0, 16)."\n";
