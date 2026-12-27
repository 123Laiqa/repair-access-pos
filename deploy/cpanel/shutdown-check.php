<?php
// Read-only: which shops can use the Shut down button, whether a backup code exists (yes or no, never the code), who is shut now,
// what the public website links say, and how Eva's kept chats are doing. No names of people, no codes, no chat words.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AgentPro\EvaChats;
use App\Services\RaShutdown;
use Illuminate\Support\Facades\DB;
$n = $o = $c = 0;
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $id) {
    $on = RaShutdown::on((int) $id); $owners = App\Models\User::where('ra_shop_id', $id)->where('ra_role', 'owner')->where('ra_status', 'active')->whereNull('ra_support_grant_id')->get();
    $can = $owners->filter(fn ($u) => RaShutdown::for($u))->count(); $code = (bool) (RaShutdown::settings((int) $id)->passcode_hash ?? null);
    $n += $on; $o += $can > 0; $c += $code;
    echo "shop $id | button ".($on ? 'on' : 'off')." | owners who can use it $can | backup code ".($code ? 'yes' : 'not yet').' | shut now '.(DB::table('ra_shop_locks')->where('active_shop_id', $id)->exists() ? 'YES' : 'no')."\n";
}
echo "TOTAL: on in $n shops, $o have an owner who can use it, $c have a backup code\n";
foreach (glob(config('ra_trial.sales_site_dir').'/*.html') ?: [] as $f) if (str_contains((string) file_get_contents($f), 'data-close-pos')) $pages[] = basename($f);
echo 'close or reopen link on public pages: '.(isset($pages) ? implode(', ', $pages) : 'none')."\n";
foreach (DB::table('ra_shops')->where('status', 'approved')->pluck('id') as $id) if (EvaChats::on((int) $id)) {
    $s = EvaChats::state((int) $id);
    echo "chats kept: shop $id | last saved ".($s->saved_at ?? 'never').' | problem '.($s->problem ?? 'none').' | typed messages '.DB::table('ra_support_chat_messages as m')->join('ra_support_chat_threads as t', 't.id', '=', 'm.thread_id')->where('t.ra_shop_id', $id)->count().' | words waiting '.DB::table('ra_eva_words')->where('ra_shop_id', $id)->count()."\n";
}
