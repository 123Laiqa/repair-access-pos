<?php
// One shop's branch phone. Control file {"shop":1,"old":"...","new":"...","set":true}. Without "set" it only looks. Changes that one field, and only when
// the shop has exactly one branch, it holds the old number and the website's public number is the new one.
[$_, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaStorefrontPublicContact; use Illuminate\Support\Facades\DB;
$d = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no file\n"); $shop = (int) $d['shop'];
$n = fn ($v) => preg_replace('/^44/', '0', preg_replace('/\D/', '', (string) $v));
$all = DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNull('deleted_at')->orderBy('id')->get();
foreach ($all as $b) echo "branch $b->id | $b->name | ".($b->is_active ? 'open' : 'off')." | phone \"$b->phone\" | last changed $b->updated_at\n";
$web = RaStorefrontPublicContact::saved($shop)['phone'] ?? null; echo 'website public number: '.($web === null ? 'none of its own' : "\"$web\"")."\n";
$ok = count($all) === 1 && $n($all[0]->phone) === $n($d['old']) && $n($web) === $n($d['new']); echo 'as described in the request: '.($ok ? 'yes' : 'NO, nothing changed')."\n";
if (!$ok || empty($d['set'])) exit("BRANCHPHONE=looked\n");
$was = (array) $all[0]; $at = now();
DB::transaction(function () use ($shop, $was, $d, $at) {
    if (DB::table('ra_branches')->where('id', $was['id'])->where('phone', $was['phone'])->update(['phone' => $d['new'], 'updated_at' => $at]) !== 1) throw new RuntimeException('changed by someone else meanwhile');
    DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'branch.updated', 'details' => json_encode(['branch_id' => $was['id'], 'fields' => ['phone'], 'by' => 'platform', 'reason' => 'the owner asked for the main number']), 'created_at' => $at, 'updated_at' => $at]);
});
$now = (array) DB::table('ra_branches')->where('id', $was['id'])->first();
echo "old \"{$was['phone']}\", new \"{$now['phone']}\", changed $at UTC; fields that differ: ".implode(', ', array_keys(array_diff_assoc(array_map('strval', $now), array_map('strval', $was))))."\nBRANCHPHONE=set\n";
