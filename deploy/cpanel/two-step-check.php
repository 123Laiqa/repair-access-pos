<?php
// Read-only: why two-step set-up refuses a code. Times, counts and yes/no only; never a key, code, address or name.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
echo 'server time '.gmdate('H:i:s').' UTC | database time '.DB::selectOne('select utc_time() t')->t.' | sessions kept in '.config('session.driver')."\n";
$keys = [];
foreach (DB::table('users')->where('ra_shop_id', 23)->whereNull('deleted_at')->whereIn('ra_role', ['owner', 'manager'])->orderBy('id')->get() as $u) {
    echo "person {$u->id} | {$u->ra_role} | {$u->ra_status} | two-step ".($u->mfa_enabled_at ? "on since {$u->mfa_enabled_at}" : 'not set up')."\n";
    foreach (DB::table('ra_audit_logs')->where('actor_id', $u->id)->where('created_at', '>=', now()->subHours(12))->where('action', 'like', 'auth.%')->orderBy('id')->get(['action', 'created_at']) as $a) echo "  {$a->created_at} {$a->action}\n";
    if (config('session.driver') === 'database') foreach (DB::table(config('session.table'))->where('user_id', $u->id)->orderBy('last_activity')->get() as $s) {
        $raw = base64_decode($s->payload); if (config('session.encrypt')) { try { $raw = app('encrypter')->decrypt($raw); } catch (Throwable) { $raw = ''; } }
        $d = @unserialize($raw, ['allowed_classes' => false]) ?: (json_decode($raw, true) ?: []);
        $k = $d['ra_mfa_setup_secret'] ?? null; if ($k) $keys[$u->id][hash('sha256', $k)] = 1;
        $ua = (string) $s->user_agent; $dev = str_contains($ua, 'Android') ? 'Android' : (str_contains($ua, 'iPhone') ? 'iPhone' : 'computer').''; $in = str_contains($ua, '; wv') ? ' inside another app' : '';
        echo '  signed in on '.$dev.$in.' | last used '.gmdate('m-d H:i:s', $s->last_activity).' | set-up key waiting '.($k ? 'yes, '.strlen($k).' letters, #'.(array_search(hash('sha256', $k), array_keys($keys[$u->id])) + 1) : 'no')."\n";
    }
    if (isset($keys[$u->id])) echo '  different set-up keys waiting: '.count($keys[$u->id])."\n";
}
