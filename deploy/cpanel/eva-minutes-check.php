<?php
// Read-only: Eva's minutes a day and what is left, for each shop with a different number, and for each person of the shop named. No names.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AgentPro\{AgentProSettings, EvaVoice}; use App\Services\AgentChat\RaAgentShares as Shares; use Illuminate\Support\Facades\DB;
$by = [];
foreach (DB::table('ra_shops')->pluck('id') as $id) $by[EvaVoice::dayMinutes((int) $id, 'live').' live, '.EvaVoice::dayMinutes((int) $id, 'ptt').' push to talk'][] = $id;
foreach ($by as $k => $ids) echo "$k: shops ".implode(',', $ids)."\n";
$shop = (int) ($argv[2] ?? 44); echo "shop $shop: calls on ".(EvaVoice::on($shop) && EvaVoice::hasKey() ? 'yes' : 'NO').', '.json_encode(EvaVoice::limits($shop))."\n";
foreach (App\Models\User::where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('ra_support_grant_id')->orderBy('id')->get() as $u) echo "  $u->ra_role #$u->id: may use the chat ".(Shares::allowed($u) ? 'yes' : 'no').', minutes left live '.intdiv(Shares::left($u, 'live'), 60).', push to talk '.intdiv(Shares::left($u, 'ptt'), 60).", messages ".Shares::left($u, 'messages')."\n";
echo 'one call at most '.config('ra_agent_pro.voice_call_seconds').'s, typed cost this month (pence) '.round(DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', '>=', now()->startOfMonth()->toDateString())->sum('cost_micropence') / 1e6, 2).' of '.AgentProSettings::all()['month_cap_pence']."\n";
