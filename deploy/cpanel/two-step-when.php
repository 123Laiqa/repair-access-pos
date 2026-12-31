<?php
// Read-only: is two-step sign-in asked for on this system, and when it was last used. Counts and times only. Never a key, code, name or address.
$dir = $argv[1]; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); use Illuminate\Support\Facades\DB;
echo 'asked for now: '.(config('ra_identity.mfa_enforce') ? 'yes' : 'NO').', roles: '.implode(',', config('ra_identity.mfa_roles'))."\n";
echo 'active logins with an authenticator: '.json_encode(DB::table('users')->where('ra_status', 'active')->whereNotNull('mfa_enabled_at')->groupBy('ra_role')->selectRaw('ra_role, count(*) n')->pluck('n', 'ra_role'))."\n";
foreach (DB::table('ra_audit_logs')->where('action', 'like', 'auth.mfa%')->groupBy('action')->selectRaw('action, count(*) n, min(created_at) a, max(created_at) z')->get() as $r) echo "$r->action: $r->n, first $r->a, last $r->z\n";
foreach (DB::table('ra_audit_logs')->where(fn ($q) => $q->where('action', 'like', 'auth.mfa%'))->where('created_at', '>', now()->subDays(10))->selectRaw('date(created_at) d, count(*) n')->groupBy('d')->orderBy('d')->get() as $r) echo "$r->d: $r->n two-step events\n";
