<?php
// Owner-approved grants, one per line in a private control file: "licence=<shop id>" (free website licence) or
// "agentpro=<shop id>|<tier>", or "freemode=on|off". Usage: owner-grants.php <app folder> <file> [apply]. Without "apply" nothing is saved.
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage: owner-grants.php <app folder> <file> [apply]\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AgentPro\AgentProSettings as A;
use Illuminate\Support\Facades\DB;

$apply = ($argv[3] ?? '') === 'apply';
$lines = is_file($argv[2]) ? array_map('trim', file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
if (!$lines) exit("FAIL: nothing asked for\n");
$t = ['created_at' => now(), 'updated_at' => now()];
DB::beginTransaction();
try {
    foreach ($lines as $line) {
        if (preg_match('/^freemode=(on|off)$/', $line, $f)) {
            echo 'free mode '.$f[1].': '.(App\Services\RaFreeLicences::setFreeMode($f[1] === 'on', null) ? 'changed' : 'already '.$f[1])."\n";
            continue;
        }
        if (!preg_match('/^(licence|agentpro)=(\d+)(?:\|([a-z_]+))?$/', $line, $m)) throw new RuntimeException('a line was not understood');
        [$id, $tier] = [(int) $m[2], $m[3] ?? null];
        $name = DB::table('ra_shops')->where('id', $id)->where('status', 'approved')->value('name') ?? throw new RuntimeException("shop $id not found or not approved");
        if ($m[1] === 'licence') {
            $note = 'Free website licence. Owner decision, 23 Dec 2026.';
            $done = DB::table('ra_website_licences')->insertOrIgnore(['ra_shop_id' => $id, 'source' => 'grant', 'granted_by' => null, 'note' => $note, 'amount_pence' => 0] + $t);
            if ($done) DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $id, 'action' => 'themes.licence_granted', 'details' => json_encode(['note' => $note])] + $t);
            echo "$id | $name | ".($done ? 'free website licence given' : 'already has a licence')."\n";
        } else {
            if (!isset(A::TIERS[$tier])) throw new RuntimeException('unknown tier');
            DB::table('ra_agent_pro_shops')->updateOrInsert(['ra_shop_id' => $id], ['tier' => $tier] + $t);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $id, 'action' => 'agent_pro.tier', 'details' => json_encode(['tier' => $tier, 'note' => 'Owner decision, 23 Dec 2026.'])] + $t);
            echo "$id | $name | ".A::TIERS[$tier]."\n";
        }
    }
    echo 'licences: '.DB::table('ra_website_licences')->count().'; Repair Agent Pro shops: '.DB::table('ra_agent_pro_shops')->pluck('ra_shop_id')->implode(',')
        .'; paid AI: '.(config('ra_agent_pro.paid_ai') ? 'ON' : 'off')."\n";
    $apply ? DB::commit() : DB::rollBack();
    echo $apply ? "APPLIED=ok\n" : "PREVIEW only; nothing saved\n";
} catch (Throwable $e) {
    DB::rollBack();
    exit('FAIL: '.mb_substr($e->getMessage(), 0, 160)."; nothing changed\n");
}
