<?php
// Owner's yes, 29 Dec 2026: back up the older pages at one address and put ours there. File: "domain label". Deletes nothing.
// backup: full account backup (files and databases) into the account's own home. state: how that is going. move: puts the old pages into a
// dated folder in the same account. back: ours aside, the old pages back. Databases and the old program's private folder are never touched.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if (!preg_match('/^([a-z0-9.-]+) ([a-z0-9-]+)$/', trim((string) file_get_contents($argv[2])), $m)) exit("FAIL: file\n");
$host = "$m[2].$m[1]"; $cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $uapi = new ReflectionMethod($cp, 'uapi'); $api2 = new ReflectionMethod($cp, 'api2');
$f = $cp->findDomain($m[1]); if (count($f) !== 1) exit("FAIL: account\n"); $u = $f[0]['user'];
$dir = substr((string) ($cp->subdomains($u)[$host] ?? ''), strlen("/home/$u/")); if ($dir === '' || $dir === false) exit("FAIL: folder\n");
$ls = fn (string $d) => array_values(array_filter((array) $uapi->invoke($cp, $u, 'Fileman', 'list_files', ['dir' => $d, 'show_hidden' => 1, 'include_mime' => 0]), 'is_array'));
$tars = fn () => array_values(array_filter($ls(''), fn ($x) => preg_match('/^backup-.*\.tar\.gz$/', $x['file'])));
$keep = "$dir-old-20261229"; $stay = ['.well-known', 'cgi-bin'];
$mv = function (string $from, string $to) use ($cp, $u, $ls, $api2, $stay) {
    $cp->ensureDir($u, $to);
    foreach ($ls($from) as $x) if (!in_array($x['file'], $stay, true)) $api2->invoke($cp, $u, 'Fileman', 'fileop', ['op' => 'move', 'sourcefiles' => "/home/$u/$from/{$x['file']}", 'destfiles' => "/home/$u/$to", 'doubledecode' => 0]);
};
$show = function (string $d) use ($ls) { $l = $ls($d); echo "$d: ".count($l).' items, '.array_sum(array_map(fn ($x) => $x['type'] === 'file' ? (int) $x['size'] : 0, $l)).' bytes at the top: '.implode(' ', array_map(fn ($x) => $x['file'], $l))."\n"; };
try {
    $q = (array) $uapi->invoke($cp, $u, 'Quota', 'get_quota_info'); echo 'space used '.($q['megabytes_used'] ?? '?').' MB, left '.($q['megabytes_remain'] ?? '?')." (0 with no limit means unlimited, limit ".($q['megabyte_limit'] ?? '?').")\n";
    $today = array_filter($tars(), fn ($x) => (int) $x['mtime'] > strtotime('2026-12-29 09:00 UTC'));
    if ($argv[3] === 'backup') { if ($today) echo "a backup from today is there already\n"; else { $uapi->invoke($cp, $u, 'Backup', 'fullbackup_to_homedir', []); echo "full backup started\n"; } }
    foreach ($tars() as $x) echo "backup file {$x['file']}: ".round($x['size'] / 1048576, 1).' MB, written '.gmdate('Y-m-d H:i:s', (int) $x['mtime'])." UTC\n";
    if ($argv[3] === 'move') {
        if (!array_filter($today, fn ($x) => $x['size'] > 1048576 && (int) $x['mtime'] < time() - 60)) exit("FAIL: no finished backup from today; nothing moved\n");
        if (DB::table(App\Support\RaFrontendSites::TABLE)->where('host', $host)->where('status', 'active')->exists()) exit("ours is there already\n");
        if (in_array('ra-config.php', array_column($ls($dir), 'file'), true)) exit("ours is there already\n");
        $mv($dir, $keep);
    }
    if ($argv[3] === 'back') { DB::table(App\Support\RaFrontendSites::TABLE)->where('host', $host)->update(['status' => 'disabled', 'updated_at' => now()]); $mv($dir, "$dir-ours-".date('YmdHis')); $mv($keep, $dir); }
    $show($dir); if (in_array($argv[3], ['move', 'back', 'state'], true)) { try { $show($keep); } catch (Throwable) { echo "$keep: not there\n"; } }
    foreach ($ls('') as $x) if ($x['file'] === 'fiveg_pos_private') echo "the old program's private folder is in place\n";
} catch (Throwable $e) { echo 'FAIL: '.mb_substr(str_replace((string) config('ra_hosting_setup.whm.token'), '***', $e->getMessage()), 0, 250)."\n"; }
