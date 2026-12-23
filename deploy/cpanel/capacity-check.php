<?php
// Read-only: how much room there is for moving the POS. Prints sizes and limits only, and only for our own two domains.
// Usage: capacity-check.php <app folder>. Changes nothing.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("usage: capacity-check.php <app folder>\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Http;

foreach (['phonelabsburnley.co.uk', 'repairagent.uk', 'whm.repairagent.uk', 'vps.repairagent.uk'] as $h) { $ip = gethostbyname($h); echo "address | $h | ".($ip === $h ? 'none' : $ip)."\n"; }
echo 'php | memory_limit '.ini_get('memory_limit').' | upload '.ini_get('upload_max_filesize').' | time '.ini_get('max_execution_time')."\n";
$c = config('ra_hosting_setup.whm');
$ask = fn (string $fn, array $p = []) => (array) Http::withHeaders(['Authorization' => 'whm '.$c['user'].':'.$c['token']])->acceptJson()->timeout(30)
    ->get('https://'.$c['host'].':'.$c['port'].'/json-api/'.$fn, ['api.version' => 1] + $p)->json();
try {
    $ip = gethostbyname($c['host']); echo "our WHM is at $ip\n";
    $all = $ask('listaccts')['data']['acct'] ?? [];
    $mb = fn ($v) => (float) $v * (str_ends_with((string) $v, 'G') ? 1024 : 1);
    echo 'accounts '.count($all).' | total used '.round(array_sum(array_map(fn ($a) => $mb($a['diskused'] ?? 0), $all)) / 1024, 1)." GB\n";
    foreach ($all as $a) if (in_array($a['domain'] ?? '', ['phonelabsburnley.co.uk', 'repairagent.uk'], true)) {
        echo 'account | '.$a['domain'];
        foreach (['ip', 'plan', 'disklimit', 'diskused', 'inodesused', 'inodeslimit', 'maxsql', 'maxsub', 'maxaddons', 'suspended'] as $k) echo " | $k ".json_encode($a[$k] ?? null);
        echo "\n";
        // The account's own limits, as cPanel shows them on its front page.
        $r = Http::withHeaders(['Authorization' => 'whm '.$c['user'].':'.$c['token']])->asForm()->timeout(30)->post('https://'.$c['host'].':'.$c['port'].'/json-api/cpanel',
            ['cpanel_jsonapi_user' => $a['user'], 'cpanel_jsonapi_apiversion' => 3, 'cpanel_jsonapi_module' => 'ResourceUsage', 'cpanel_jsonapi_func' => 'get_usages'])->json('result');
        foreach ((array) ($r['data'] ?? []) as $u) if (str_starts_with((string) $u['id'], 'lve')) echo "  limit | {$u['id']} | now {$u['usage']} | most ".json_encode($u['maximum'])."\n";
        if (empty($r['data'])) echo '  limit | not shown: '.mb_substr(json_encode($r['errors'] ?? 'no answer'), 0, 200)."\n";
    }
    foreach (['systemloadavg', 'getdiskusage'] as $fn) { $j = $ask($fn); echo "$fn | ".mb_substr(json_encode($j['data'] ?? ($j['metadata']['reason'] ?? 'no answer')), 0, 500)."\n"; }
} catch (Throwable $e) { echo 'FAIL: '.str_replace((string) $c['token'], '***', class_basename($e))."\n"; }
