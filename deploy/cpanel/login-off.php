<?php
// Switches one POS login off (or back on), from a private file {"user": 1, "shop": 2, "to": "disabled"}. Deletes nothing. Stops unless the shop keeps another working owner login.
// Usage: login-off.php <pos folder> <json>
[$_, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$d = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no file\n");
$to = $d['to'] ?? ''; if (!in_array($to, ['active', 'disabled'], true)) exit("FAIL: not a known state\n");
DB::transaction(function () use ($d, $to) {
    $u = App\Models\User::lockForUpdate()->find((int) $d['user']);
    if (!$u || (int) $u->ra_shop_id !== (int) $d['shop'] || $u->ra_role === 'super_admin') exit("FAIL: not that shop's login; nothing changed\n");
    if ($u->ra_status === $to) exit("LOGIN=already $to\n");
    if ($to === 'disabled' && !App\Models\User::where('ra_shop_id', $u->ra_shop_id)->where('ra_role', 'owner')->where('ra_status', 'active')->where('id', '!=', $u->id)->exists()) exit("FAIL: the shop would have no owner login; nothing changed\n");
    $was = $u->ra_status; $u->forceFill(['ra_status' => $to])->save();
    DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $u->ra_shop_id, 'action' => 'staff.status_changed', 'details' => json_encode(['user_id' => $u->id, 'from' => $was, 'to' => $to, 'by' => 'platform owner']), 'created_at' => now(), 'updated_at' => now()]);
    echo "user {$u->id}: $was -> ".$u->fresh()->ra_status."\n";
});
$n = DB::table('sessions')->where('user_id', (int) $d['user'])->count(); if ($to === 'disabled' && $n) DB::table('sessions')->where('user_id', (int) $d['user'])->delete();
echo "web sign-ins ended: $n; phone sign-ins still good: ".DB::table('ra_mobile_sessions')->where('user_id', (int) $d['user'])->whereNull('revoked_at')->get()->filter(fn ($s) => App\Services\RaAppWeb::phone((int) $s->id)[0])->count()."\n";
echo 'working owner logins left at the shop: '.App\Models\User::where('ra_shop_id', (int) $d['shop'])->where('ra_role', 'owner')->where('ra_status', 'active')->count()."\nLOGIN=ok\n";
