<?php
// Cancels our own practice Buy and Sell orders at one shop, through the POS's own Cancel, so their stock goes back. Control file {"shop":1,"email":"...@example.test","cancel":true}. Only made-up addresses.
[$_, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use App\Services\{RaPilotExchange, StorefrontRequests};
$d = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no file\n"); $shop = (int) $d['shop'];
if (!str_ends_with((string) $d['email'], '@example.test')) exit("FAIL: not a made-up address\n");
$rows = StorefrontRequests::table()->where('ra_shop_id', $shop)->where('customer_email', $d['email'])->where('kind', 'exchange')->where('created_at', '>=', now()->subHours(3))->orderBy('id')->get();
$owner = (int) DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->value('id');
echo 'orders found: '.count($rows).', bank details kept at the shop: '.DB::table('ra_exchange_payouts')->where('ra_shop_id', $shop)->count()."\n";
$left = 0;
foreach ($rows as $r) {
    $items = json_decode($r->details, true)['items'] ?? [];
    $stock = fn () => implode(',', array_map(fn ($l) => $l['product_id'].':'.StorefrontRequests::stock($l['product_id'], $r->ra_shop_id, $r->ra_branch_id)->value('quantity'), $items));
    echo "$r->reference | $r->status | email $r->email_state | held ".implode(',', array_map(fn ($l) => $l['product_id'].' x'.$l['qty'], $items)).' | stock now '.$stock();
    if (!empty($d['cancel'])) {
        DB::transaction(fn () => RaPilotExchange::cancel(StorefrontRequests::table()->where('id', $r->id)->lockForUpdate()->first(), $owner));
        $now = StorefrontRequests::table()->where('id', $r->id)->value('status'); $left += (int) ($now !== 'cancelled'); echo " | after: $now, stock ".$stock();
    }
    echo "\n";
}
echo 'bank details kept at the shop: '.DB::table('ra_exchange_payouts')->where('ra_shop_id', $shop)->count()."\n".($left ? "EXCHANGETEST=LEFT $left\n" : "EXCHANGETEST=ok\n");
