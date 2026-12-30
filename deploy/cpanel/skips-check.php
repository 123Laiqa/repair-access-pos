<?php
// Live check of the three authenticator skips. The made-up owner (shop 24 only) is made and taken back inside one database step; nothing stays.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User; use App\Services\RaMfaSkips; use Illuminate\Support\Facades\DB;
$s = app(RaMfaSkips::class); $n = []; $before = [DB::table('users')->count(), DB::table('ra_mfa_skips')->count()];
echo 'skips on: '.(RaMfaSkips::enabled() ? 'yes' : 'NO')."\n";
foreach (User::whereNull('mfa_enabled_at')->whereIn('ra_role', ['super_admin', 'owner', 'manager'])->where('ra_status', 'active')->get() as $u) {
    $k = $u->ra_role.($s->covers($u) ? ' may skip' : ' no skips'); $n[$k] = ($n[$k] ?? 0) + 1;
}
echo 'active logins without an authenticator: '.json_encode($n)."\n";
DB::beginTransaction();
try {
    $mk = fn ($role) => User::forceCreate(['name' => 'Skip check', 'email' => 'skip-'.bin2hex(random_bytes(6)).'@example.test', 'password' => bcrypt(bin2hex(random_bytes(20))), 'ra_shop_id' => 24, 'ra_role' => $role, 'ra_status' => 'active']);
    foreach (['owner', 'manager', 'cashier'] as $role) { $u = $mk($role); $r = [];
        foreach (['web-a', 'web-a', 'app-b', 'web-c', 'web-d'] as $in) $r[] = $s->take($u, $in.$u->id, str_starts_with($in, 'app') ? 'app' : 'web') ?? 'refused';
        echo "$role, skips left after each try (first sign-in pressed twice): ".implode(', ', $r)."\n"; }
} finally { DB::rollBack(); }
echo 'nothing left behind: '.([DB::table('users')->count(), DB::table('ra_mfa_skips')->count()] === $before ? 'yes' : 'counts differ, look')."\n";
