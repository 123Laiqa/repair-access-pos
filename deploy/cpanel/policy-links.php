<?php
// Terms and privacy page links for the website checkout. Usage: policy-links.php <app> <control file> [apply]
// Control file lines: <shop id>=<https terms page>|<https privacy page>. Only empty links are filled; one a shop typed itself is kept.
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$apply = ($argv[3] ?? '') === 'apply';
echo $apply ? "APPLY\n" : "CHECK only; nothing saved\n";
foreach (file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (!preg_match('~^(\d+)=(https://[^\s|"\'<>]{4,240})\|(https://[^\s|"\'<>]{4,240})$~', trim($line), $m)) { echo "skipped line\n"; continue; }
    $s = DB::table('ra_shops')->where('id', (int) $m[1])->first(['id', 'name', 'terms_url', 'privacy_url']);
    if (!$s) { echo "{$m[1]} no such shop\n"; continue; }
    $set = array_filter(['terms_url' => $s->terms_url ? null : $m[2], 'privacy_url' => $s->privacy_url ? null : $m[3]]);
    if ($apply && $set) DB::transaction(function () use ($s, $set) {
        DB::table('ra_shops')->where('id', $s->id)->update($set + ['updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $s->id, 'action' => 'website.policy_links', 'details' => json_encode($set), 'created_at' => now(), 'updated_at' => now()]);
    });
    echo "{$s->id} {$s->name}: ".($set ? ($apply ? 'saved ' : 'would save ').implode(' + ', array_keys($set)) : 'already has both')."\n";
}
