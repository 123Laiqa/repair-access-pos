<?php
// Read-only: opens the phone trader pages as each shop's owner and prints the answer numbers. Everything is taken back. No names or records are printed.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']);
use Illuminate\Http\Request; use Illuminate\Support\Facades\{Auth, DB, Http}; Http::fake(fn () => Http::response('', 503));
$host = (string) config('ra_portals.staff_host');
foreach (array_slice($argv, 2) as $shop) {
    $u = App\Models\User::where('ra_shop_id', (int) $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
    if (!$u) { echo "shop $shop: no owner\n"; continue; }
    $say = []; $trader = App\Services\Phones\PhoneTrade::for($u);
    foreach (['/pos/phones/add', '/pos/phones/sale', '/pos/phones/returns', '/pos/phones/returns/new?kind=customer', '/pos/phones/returns/new?kind=supplier', '/pos/phones/other', '/pos/phones/names?of=model', '/pos/phones/orders', '/pos/accounts', '/pos/accounts/ledger', '/pos/accounts/sales', '/pos/help', '/pos/help/phones-add-stock', '/pos/checkout', '/pos/returns'] as $p) {
        DB::beginTransaction();
        try {
            Auth::guard('web')->setUser($u); $r = Request::create("https://$host$p"); $s = app('session')->driver('array'); $s->start(); $s->put('ra_mfa_passed', $u->id); $r->setLaravelSession($s);
            $x = $kernel->handle($r); $h = (string) $x->getContent(); $say[] = "$p ".$x->getStatusCode().($p === '/pos/checkout' ? (str_contains($h, 'id="ck-favs"') ? ' favourites' : ' no favourites') : '').($p === '/pos/help' ? (str_contains($h, 'phones-add-stock') ? ' phone guides' : ' no phone guides') : '');
        } catch (Throwable $e) { $say[] = "$p FAILED ".get_class($e); } finally { while (DB::transactionLevel()) DB::rollBack(); }
    }
    echo "shop $shop, phone trader screens ".($trader ? 'YES' : 'no').': '.implode(' | ', $say)."\n";
}
