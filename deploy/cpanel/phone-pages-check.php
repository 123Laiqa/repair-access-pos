<?php
// Read-only: opens the phone trader pages as each shop's owner and prints the answer numbers. Everything is taken back. No names or records are printed.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']);
use Illuminate\Http\Request; use Illuminate\Support\Facades\{Auth, DB, Http}; Http::fake(fn () => Http::response('', 503));
$host = (string) config('ra_portals.staff_host') ?: 'localhost';
foreach (array_slice($argv, 2) as $shop) {
    $u = App\Models\User::where('ra_shop_id', (int) $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
    if (!$u) { echo "shop $shop: no owner\n"; continue; }
    $say = []; $trader = App\Services\Phones\PhoneTrade::for($u); $parcel = $trader ? DB::table('ra_phone_batches')->where('ra_shop_id', (int) $shop)->orderByDesc('id')->value('id') : null;
    foreach ([...($parcel ? ["/pos/phones/deliveries/$parcel"] : []), '/pos/phones/add', '/pos/phones/sale', '/pos/phones/returns', '/pos/phones/returns/new/customer', '/pos/phones/returns/new/supplier', '/pos/phones/other-items', '/pos/phones/names?of=model', '/pos/phones/orders', '/pos/accounts', '/pos/accounts/ledger', '/pos/accounts/sales', '/pos/accounts/pay?way=in', '/pos/accounts/pay?way=out', '/pos/accounts/new', '/pos/help', '/pos/help/phones-add-stock', '/pos/checkout', '/pos/returns'] as $p) {
        DB::beginTransaction();
        try {
            Auth::guard('web')->setUser($u); $r = Request::create("https://$host$p"); $s = app('session')->driver('array'); $s->start(); $s->put('ra_mfa_passed', $u->id); $r->setLaravelSession($s);
            $x = $kernel->handle($r); $h = (string) $x->getContent(); $say[] = "$p ".$x->getStatusCode().($p === '/pos/checkout' ? (str_contains($h, 'id="ck-favs"') ? ' favourites' : ' no favourites') : '').($p === '/pos/help' ? (str_contains($h, 'phones-add-stock') ? ' phone guides' : ' no phone guides') : '').(str_contains($p, '/pay?') ? ' opens on '.(preg_match('/name="method" value="([a-z_]+)"[^>]*checked/', $h, $k) ? $k[1] : 'nothing') : '').($p === '/pos/accounts/new' ? ' visit again '.(preg_match('/<select[^>]*name="([a-z_]*(?:visit|chase|again)[a-z_]*)".*?<\/select>/s', $h, $k) ? count(explode('<option', $k[0])) - 1 .' choices, chosen '.(preg_match('/<option value="([^"]*)"[^>]*selected/', $k[0], $c) ? $c[1] : 'none') : 'not a list') : '').(str_contains($p, '/deliveries/') ? (str_contains($h, 'Rate') ? ' with Rate' : ' no Rate') : '');
        } catch (Throwable $e) { $say[] = "$p FAILED ".get_class($e); } finally { while (DB::transactionLevel()) DB::rollBack(); }
    }
    echo "shop $shop, phone trader screens ".($trader ? 'YES' : 'no').': '.implode(' | ', $say)."\n";
}
