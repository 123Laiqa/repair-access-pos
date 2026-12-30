<?php
// Owner asked 30 Dec 2026: shops without their own Stripe keys take no online payment; Pay at Store stays. Saved keys are never read, shown or changed.
// Usage: php online-pay-pause.php /path/to/app "26,27" /path/to/backup.json look|pause
[, $dir, $list, $keep, $mode] = $argv; $why = $argv[5] ?? 'owner asked: no Stripe keys of its own yet'; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$ids = array_map('intval', explode(',', $list)); $ONLINE = ['card', 'google_pay', 'apple_pay', 'klarna', 'paypal']; $m = 'live';
$open = 0;
foreach ($ids as $id) {
    $w = DB::table('ra_storefront_requests')->where('ra_shop_id', $id)->where('status', 'awaiting_payment')->count();
    $a = DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $id)->selectRaw('status, count(*) n, max(created_at) t')->groupBy('status')->get();
    $open += $w; echo "shop $id: website payments waiting $w; POS Stripe attempts ".($a->map(fn ($r) => "$r->status $r->n (last $r->t)")->implode(', ') ?: 'none')."\n";
}
if ($mode === 'back') { // puts back exactly the saved rows
    $was = json_decode((string) @file_get_contents($keep), true) ?: exit("STOPPED: no saved copy\n");
    DB::transaction(function () use ($was, $ids) {
        foreach (['ra_payment_method_settings' => 'enabled', 'ra_workflow_payment_methods' => 'allowed'] as $t => $c) foreach ($was[$t] as $r) if (in_array((int) $r['ra_shop_id'], $ids, true)) DB::table($t)->where('id', $r['id'])->update([$c => $r[$c], 'updated_at' => now()]);
        foreach ($was['stripe_enabled'] as $r) if (in_array((int) $r['ra_shop_id'], $ids, true)) DB::table('ra_stripe_settings')->where('id', $r['id'])->update(['enabled' => $r['enabled'], 'updated_at' => now()]);
        foreach ($ids as $id) DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $id, 'action' => 'website.online_payments_resumed', 'details' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    });
    $pm = app(App\Services\RaPaymentMethods::class); foreach ($ids as $id) foreach (['buy', 'repair'] as $w) echo "shop $id $w: customers can use ".(implode(', ', $pm->eligible($id, $w)) ?: 'nothing')."\n"; exit("BACK=ok\n");
}
if ($mode !== 'pause') exit("LOOK=ok, nothing changed\n");
if ($open) exit("STOPPED: a payment is waiting; nothing changed\n");
$was = []; foreach (['ra_payment_method_settings', 'ra_workflow_payment_methods'] as $t) $was[$t] = DB::table($t)->whereIn('ra_shop_id', $ids)->get();
$was['stripe_enabled'] = DB::table('ra_stripe_settings')->whereIn('ra_shop_id', $ids)->get(['id', 'ra_shop_id', 'mode', 'enabled']);
umask(0077); file_put_contents($keep, json_encode($was)) ?: exit("STOPPED: no copy kept; nothing changed\n");
DB::transaction(function () use ($ids, $ONLINE, $m, $why) {
    foreach ($ids as $id) {
        DB::table('ra_payment_method_settings')->where('ra_shop_id', $id)->where('mode', $m)->whereIn('method', $ONLINE)->update(['enabled' => false, 'updated_at' => now()]);
        DB::table('ra_workflow_payment_methods')->where('ra_shop_id', $id)->whereIn('workflow', ['buy', 'repair'])->whereIn('method', $ONLINE)->update(['allowed' => false, 'updated_at' => now()]);
        DB::table('ra_stripe_settings')->where('ra_shop_id', $id)->where('mode', $m)->update(['enabled' => false, 'updated_at' => now()]);
        DB::table('ra_payment_method_settings')->updateOrInsert(['ra_shop_id' => $id, 'mode' => $m, 'method' => 'pay_at_store'], ['enabled' => true, 'updated_at' => now()]);
        foreach (['buy', 'repair'] as $w) DB::table('ra_workflow_payment_methods')->updateOrInsert(['ra_shop_id' => $id, 'workflow' => $w, 'method' => 'pay_at_store'], ['allowed' => true, 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $id, 'action' => 'website.online_payments_paused', 'details' => json_encode(['why' => $why]), 'created_at' => now(), 'updated_at' => now()]);
    }
});
$pm = app(App\Services\RaPaymentMethods::class);
foreach ($ids as $id) foreach (['buy', 'repair'] as $w) echo "shop $id $w: customers can use ".(implode(', ', $pm->eligible($id, $w)) ?: 'nothing')."\n";
echo "PAUSE=ok\n";
