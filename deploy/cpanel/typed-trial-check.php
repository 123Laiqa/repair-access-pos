<?php
// The typed chat trial, rehearsed as the test shop (24) with the settings changed in this process only. Everything is taken back. Real Google answers, a few messages.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User; use App\Services\AgentChat\{RaAgentChat as Chat, RaAgentShares as Shares, RaAgentTrial as Trial, RaAgentTyped as Typed}; use App\Services\AgentPro\{AgentProSettings, EvaVoice}; use Illuminate\Support\Facades\{Auth, DB};
echo 'live now: typed ['.config('ra_agent_typed.shops').'] trial ['.config('ra_agent_typed.trial_shops').'] long minutes ['.config('ra_agent_pro.voice_long_shops').'] own minutes ['.config('ra_agent_pro.voice_shop_minutes').'] test limits '.(config('ra_agent_pro.voice_testing') ? 'ON' : 'off').' paid AI '.(config('ra_agent_pro.paid_ai') ? 'ON' : 'off')."\n";
foreach ([24, 44, 3, 19, 23] as $x) echo "shop $x: plan ".(AgentProSettings::ready() && AgentProSettings::tier($x) ? 'yes' : 'no').', trial '.(Trial::of($x) ? 'YES' : 'no').', minutes '.json_encode(Shares::plan($x))."\n";
config(['cache.default' => 'array', 'ra_agent_typed.shops' => '44', 'ra_agent_typed.trial_shops' => '24', 'ra_agent_pro.voice_long_shops' => implode(',', array_diff(array_map('trim', explode(',', (string) config('ra_agent_pro.voice_long_shops'))), ['24']))]);
$us = User::where('ra_shop_id', 24)->where('ra_status', 'active')->orderByRaw("ra_role = 'owner' desc")->orderBy('id')->get()->filter(fn ($u) => Typed::on($u))->values(); $u = $us[0]; $b = $us->first(fn ($x) => $x->id !== $u->id);
$is = fn ($w) => print("  $w: ".json_encode(Trial::of(24), JSON_UNESCAPED_UNICODE)."\n");
$last = fn ($t) => DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->orderByDesc('id')->first();
$say = function ($u, $x) use ($last) { Auth::login($u); [$t, $go, $do] = Chat::send($u, null, $x, bin2hex(random_bytes(12))) + [2 => null]; $m = $last($t); echo "> ($u->ra_role) $x\n  opens: ".json_encode($go).' next: '.mb_substr(json_encode(array_map(fn ($c) => [$c['n'], $c['a']], $do['calls'] ?? [])), 0, 160)."\n  says: ".mb_substr((string) ($m->body ?? $m->message ?? ''), 0, 330)."\n"; };
DB::beginTransaction();
try {
    DB::table('ra_agent_shops')->where('ra_shop_id', 24)->update(['typed_from' => null, 'typed_day' => null, 'typed_used' => 0]);
    $is('start'); $say($u, 'open inventory'); $is('after one');
    if ($b) { $say($b, 'open repairs'); $is('after a second person'); } else echo "  no second person with the chat in this shop\n";
    DB::table('ra_agent_shops')->where('ra_shop_id', 24)->update(['typed_used' => 9]); $is('nine used'); $say($u, 'open customers'); $is('ten used'); $say($u, 'open inventory'); $is('after the limit'); $say($u, 'Upgrade');
    echo '  Eva before: '.json_encode(['shop' => EvaVoice::left(24, 'live'), 'talk' => Shares::left($u, 'live')])."\n";
    $day = now()->toDateString(); DB::table('ra_agent_pro_use')->where('ra_shop_id', 24)->where('day', $day)->update(['voice_seconds' => 0, 'ptt_seconds' => 0]); $is('no talk today');
    $q = DB::table('ra_agent_pro_use')->where('ra_shop_id', 24)->where('day', $day); if ($q->exists()) { (clone $q)->limit(1)->update(['voice_seconds' => 180, 'ptt_seconds' => 120]); $is('3 minutes of calls and 2 of push to talk'); (clone $q)->limit(1)->update(['voice_seconds' => 480, 'ptt_seconds' => 120]); $is('ten minutes used'); echo '  buttons: '.json_encode(Shares::buttons($u))."\n"; } else echo "  no talk row today, minutes not tried\n";
    DB::table('ra_agent_shops')->where('ra_shop_id', 24)->update(['typed_from' => now()->subDays(13)->toDateString(), 'typed_used' => 0]); $is('day 14'); DB::table('ra_agent_shops')->where('ra_shop_id', 24)->update(['typed_from' => now()->subDays(14)->toDateString()]); $is('day 15'); $say($u, 'open inventory');
    foreach ([44, 3, 23] as $x) echo "  shop $x while 24 is on trial: trial ".(Trial::of($x) ? 'YES' : 'no').', minutes '.json_encode(Shares::plan($x))."\n";
} catch (Throwable $e) { echo 'FAILED '.get_class($e).' '.mb_substr($e->getMessage(), 0, 250).' at '.basename($e->getFile()).':'.$e->getLine()."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
echo "taken back; row now: ".json_encode(DB::table('ra_agent_shops')->where('ra_shop_id', 24)->first(['typed_from', 'typed_day', 'typed_used']))."\nTRIAL=done\n";
