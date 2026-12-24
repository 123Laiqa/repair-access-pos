<?php
// Turns the listed new features on (or back off) for the one test shop only. Owner decision, 23 Dec 2026.
// Usage: test-shop-switches.php <app folder> [apply|undo]. Without a word nothing is saved.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("usage: test-shop-switches.php <app folder> [apply|undo]\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaShopLayouts;
use App\Support\RaShopFeatures as F;
use Illuminate\Support\Facades\DB;

const SHOP = [24, 'ZZ Test Shop Claude'];
const FEATURES = ['simpler-screens', 'till-care'];
$do = $argv[2] ?? '';
$row = DB::table('ra_shops')->where('id', SHOP[0])->first();
if (!$row || $row->name !== SHOP[1] || $row->status !== 'approved') exit("FAIL: the test shop was not found by both number and name; nothing changed\n");
foreach (FEATURES as $f) if (!isset(F::DEFINITIONS[$f])) exit("FAIL: $f is not in this release; nothing changed\n");
$others = fn () => DB::table('ra_feature_preferences')->whereIn('feature', FEATURES)->where('enabled', true)->where('ra_shop_id', '!=', SHOP[0])->count();
$before = $others();
if (in_array($do, ['apply', 'undo'], true)) DB::transaction(function () use ($do) {
    foreach (FEATURES as $f) DB::table('ra_feature_preferences')->upsert([['ra_shop_id' => SHOP[0], 'feature' => $f, 'enabled' => $do === 'apply']], ['ra_shop_id', 'feature'], ['enabled']);
    DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => SHOP[0], 'action' => 'features.test_shop', 'details' => json_encode(['features' => FEATURES, 'on' => $do === 'apply', 'note' => 'Owner decision, 23 Dec 2026.']), 'created_at' => now(), 'updated_at' => now()]);
});
$s = F::states(SHOP[0]);
foreach (FEATURES as $f) echo "$f | ".($s[$f]['enabled'] ? 'on' : 'off').' | plan includes it: '.($s[$f]['entitled'] ? 'yes' : 'no').($s[$f]['paused_by'] ? ' | paused by '.implode(', ', $s[$f]['paused_by']) : '')."\n";
$t = App\Services\AgentPro\AgentProSettings::ready() ? App\Services\AgentPro\AgentProSettings::tier(SHOP[0]) : null;
echo 'voice plan | '.($t['name'] ?? 'none').' | seconds left today: live '.App\Services\AgentPro\EvaVoice::secondsLeft(SHOP[0]).', push to talk '.App\Services\AgentPro\EvaVoice::secondsLeft(SHOP[0], 'ptt')."\n";
echo 'layout | '.RaShopLayouts::key(SHOP[0])."\n";
echo 'active branches | '.DB::table('ra_branches')->where('ra_shop_id', SHOP[0])->where('is_active', true)->whereNull('deleted_at')->count()."\n";
echo "other shops switched on | before $before, after ".$others()."\n";
echo $do === 'apply' ? "SAVED\n" : ($do === 'undo' ? "TURNED OFF\n" : "PREVIEW ONLY\n");
