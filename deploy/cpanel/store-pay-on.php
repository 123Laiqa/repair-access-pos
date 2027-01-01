<?php
// Switches Pay at Store on for repairs at ONE shop, asked for by the owner (1 Jan 2027). Online methods, keys and every other row stay as they are. Usage: <app> <shop id> <private backup.json> look|set|undo
[, $dir, $id, $keep, $mode] = $argv; $id = (int) $id; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); use Illuminate\Support\Facades\DB;
$pm = app(App\Services\RaPaymentMethods::class); $m = $pm->mode($id); $T = ['ra_payment_method_settings', 'ra_workflow_payment_methods', 'ra_stripe_settings'];
$rows = fn () => collect($T)->mapWithKeys(fn ($t) => [$t => DB::table($t)->where('ra_shop_id', $id)->orderBy('id')->get()->map(fn ($r) => $t === 'ra_stripe_settings' ? ['id' => $r->id, 'mode' => $r->mode, 'enabled' => $r->enabled] : (array) $r)->all()])->all();
$show = function (string $w) use ($pm, $id, $m) { echo "$w shop $id mode $m: "; foreach (['buy', 'repair'] as $f) echo "$f = ".(implode(', ', $pm->eligible($id, $f)) ?: 'nothing').'; '; echo 'online checkout '.(app(App\Services\RaStorefrontOnlinePay::class)->available($id) ? 'ON' : 'off')."\n"; };
$others = fn () => md5(json_encode(array_map(fn ($t) => DB::table($t)->where('ra_shop_id', '!=', $id)->orderBy('id')->get($t === 'ra_stripe_settings' ? ['id', 'mode', 'enabled'] : ['*']), $T)));
$show('before'); if ($mode === 'look') exit("LOOK=ok, nothing changed\n"); $o = $others();
if ($mode === 'set') {
    if (is_file($keep)) exit("STOPPED: already done once, a copy is kept\n"); umask(0077); file_put_contents($keep, json_encode($rows())) ?: exit("STOPPED: no copy kept\n");
    DB::transaction(function () use ($id, $m) { $n = ['updated_at' => now()];
        foreach ([['ra_payment_method_settings', ['ra_shop_id' => $id, 'mode' => $m, 'method' => 'pay_at_store'], 'enabled'], ['ra_workflow_payment_methods', ['ra_shop_id' => $id, 'workflow' => 'repair', 'method' => 'pay_at_store'], 'allowed']] as [$t, $k, $c]) if (!DB::table($t)->where($k)->update([$c => true] + $n)) DB::table($t)->insert($k + [$c => true, 'created_at' => now()] + $n);
        DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $id, 'action' => 'website.pay_at_store_on', 'details' => json_encode(['workflow' => 'repair', 'why' => 'owner asked']), 'created_at' => now(), 'updated_at' => now()]); });
} elseif ($mode === 'undo') { $was = json_decode((string) @file_get_contents($keep), true) ?: exit("STOPPED: no saved copy\n");
    DB::transaction(function () use ($was, $id) { foreach (['ra_payment_method_settings' => 'mode', 'ra_workflow_payment_methods' => 'workflow'] as $t => $c) { $old = collect($was[$t])->keyBy('id'); foreach (DB::table($t)->where('ra_shop_id', $id)->where('method', 'pay_at_store')->get() as $r) $old->has($r->id) ? DB::table($t)->where('id', $r->id)->update($old[$r->id]) : DB::table($t)->where('id', $r->id)->delete(); } }); rename($keep, $keep.'.undone-'.time());
}
$show('after'); echo 'other shops unchanged: '.($others() === $o ? 'yes' : 'NO')."\nSTOREPAY=ok\n";
