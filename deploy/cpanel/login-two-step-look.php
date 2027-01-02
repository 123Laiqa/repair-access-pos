<?php
// Read-only: does one shop's logins have an authenticator, and what would the browser and the staff phone app ask for. Ids, yes/no and times only. Never a key, code, name or address. Usage: <app> <shop id>
[, $dir, $shop] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); use Illuminate\Support\Facades\DB;
echo 'browser asks for a code: '.(config('ra_identity.mfa_enforce') ? 'yes' : 'NO').'; three skips: '.(config('ra_identity.mfa_skips_enabled') ? 'on' : 'off')."\n";
foreach (App\Models\User::where('ra_shop_id', (int) $shop)->whereNull('deleted_at')->orderBy('id')->get() as $u) {
    echo "login $u->id | $u->ra_role $u->ra_status | pos@ address ".(str_starts_with(strtolower($u->email), 'pos@') ? 'yes' : 'no').' | authenticator '.($u->hasMfa() ? 'ON since '.$u->mfa_enabled_at : 'none').' | browser needs code '.($u->mfaRequired() ? 'yes' : 'no').' | skips used '.DB::table('ra_mfa_skips')->where('user_id', $u->id)->count().' | last changed '.$u->updated_at."\n";
    foreach (DB::table('ra_audit_logs')->where('actor_id', $u->id)->where('created_at', '>', now()->subDays(4))->where(fn ($q) => $q->where('action', 'like', '%mfa%')->orWhere('action', 'like', 'mobile.%')->orWhere('action', 'like', 'auth.%'))->groupBy('action')->selectRaw('action, count(*) n, max(created_at) t')->get() as $r) echo "   $r->action x$r->n last $r->t\n";
}
echo "LOOK=ok, nothing changed\n";
