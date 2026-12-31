<?php
// Is Eva's saved Google key on paid use, and what would each shop get if the typed trial were on for all? Usage: typed-rollout-check.php <app> [key]
// Reads only: no shop's trial starts. With "key" it also sends 24 one-word questions of our own to Google (free use refuses after 15 a minute). Never prints the key.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User; use App\Services\AgentChat\{RaAgentChat as Chat, RaAgentShares as Shares, RaAgentTrial as Trial, RaAgentTyped as Typed}; use App\Services\AgentPro\{AgentProSettings, EvaVoice}; use Illuminate\Support\Facades\{DB, Http, Schema};
$since = '2026-12-30 16:35:00'; $hit = []; $lines = 0;
foreach (glob($argv[1].'/storage/logs/*.log') as $f) { $h = fopen($f, 'r'); while (($l = fgets($h)) !== false) if (preg_match('/^\[(\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d)/', $l, $m)) { $at = str_replace('T', ' ', $m[1]); if ($at < $since) continue; $lines++;
    if (preg_match('/(Typed Repair Agent: Google gave no answer|Eva voice: Google gave no pass).*?"status":(\d+)/', $l, $x)) $hit[$x[1].' '.$x[2]][] = $at; } fclose($h); }
echo "log lines since $since: $lines\n"; foreach ($hit as $k => $v) echo "  $k: ".count($v).' times, '.$v[0].' to '.end($v)."\n"; if (!$hit) echo "  no refusal by Google\n";
$c = Schema::getColumnListing('ra_agent_pro_use'); $n = array_values(array_intersect(['cost_micropence', 'voice_seconds', 'ptt_seconds'], $c));
foreach (DB::table('ra_agent_pro_use')->where('day', '>=', '2026-12-30')->groupBy('day')->orderBy('day')->selectRaw('day, '.implode(', ', array_map(fn ($x) => "sum($x) as $x", $n)))->get() as $r) echo '  use '.json_encode($r)."\n";
if (($argv[2] ?? '') === 'key') {
    $key = (string) App\Services\RaPlatformAccounts::get('gemini', 'api_key'); $m = (string) config('ra_agent_typed.model'); $by = []; $why = []; $t0 = microtime(true);
    foreach (array_chunk(range(1, 24), 8) as $part) foreach (Http::pool(fn ($p) => array_map(fn ($i) => $p->withHeaders(['x-goog-api-key' => $key])->connectTimeout(8)->timeout(25)->post("https://generativelanguage.googleapis.com/v1beta/models/$m:generateContent", ['contents' => [['role' => 'user', 'parts' => [['text' => 'Say ok']]]], 'generationConfig' => ['maxOutputTokens' => 5]]), $part)) as $r) {
        $s = $r instanceof Illuminate\Http\Client\Response ? $r->status() : 'none'; $by[$s] = ($by[$s] ?? 0) + 1;
        if ($s === 429) foreach ((array) $r->json('error.details') as $d) foreach ((array) ($d['violations'] ?? []) as $v) $why[($v['quotaId'] ?? '?').' = '.($v['quotaValue'] ?? '?')] = 1;
    }
    echo "24 small questions in ".round(microtime(true) - $t0, 1)." s with $m: ".json_encode($by).($why ? ' limits named: '.implode('; ', array_keys($why)) : '')."\n";
}
$before = DB::table('ra_agent_shops')->whereNotNull('typed_from')->count(); $was = (string) config('ra_agent_typed.trial_shops'); config(['ra_agent_typed.trial_shops' => 'all']);
foreach (DB::table('ra_shops')->orderBy('id')->get(['id', 'name', 'status']) as $s) {
    $id = (int) $s->id; $o = User::where('ra_shop_id', $id)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first(); $t = Trial::of($id); $on = $o && Typed::on($o);
    $why = $s->status !== 'approved' ? 'shop is '.$s->status : (EvaVoice::named((string) config('ra_agent_typed.shops'), $id) ? 'full use already' : (AgentProSettings::tier($id) ? 'has a plan ('.AgentProSettings::tier($id).')' : (!$o ? 'no active owner login' : (!Chat::on($id) ? 'chat is off' : (!$on ? 'chat not open to the owner' : '')))));
    echo "$id | $s->name | ".($why === '' && $t ? 'TRIAL' : 'no: '.($why ?: 'no trial')).' | chat '.(Chat::on($id) ? 1 : 0).' eva '.(EvaVoice::on($id) ? 1 : 0).' typed '.($on ? 1 : 0).' own minutes '.(EvaVoice::ownMinutes($id) ? 1 : 0).' '.json_encode($t ? [$t['left'], $t['ends'], $t['eva']] : null).' live '.json_encode(Shares::plan($id)['live'])."\n";
}
echo "trials started: $before, after looking ".DB::table('ra_agent_shops')->whereNotNull('typed_from')->count()."; live trial switch [$was]\nROLLOUT=looked\n";
