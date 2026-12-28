<?php

// Puts the Windows till app where the POS hands it out, only if it is exactly the file the code names (size and SHA-256).
// Uploaded by hand to ra-release-control first. `link` prints a link that works for ten minutes, to test the real download.
[, $app, $upload, $what] = $argv + [3 => 'put'];
require $app.'/vendor/autoload.php';
(require $app.'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\RaWindowsTill;
use Illuminate\Support\Facades\DB;

// "next" (action windowsappnext) handles the newer version tried by the shops in RA_COMPUTER_SHOPS, and leaves every other shop's file alone.
$next = (array) config('ra_desktop_till.next'); $now = (array) config('ra_desktop_till');
if ($what === 'next' && !$next) { echo "no newer version is named in the code\n"; exit; }
$c = $what === 'next' ? $next : $now; $to = RaWindowsTill::path($c); $sha = (string) $c['sha256'];
if ($what === 'nextlink') { echo $next && RaWindowsTill::build((int) config('ra_computer.shops')) ? RaWindowsTill::link(0, (int) config('ra_computer.shops'))."\n" : "no newer file on offer\n"; exit; }
if ($what === 'link') { echo RaWindowsTill::build() ? RaWindowsTill::link(0)."\n" : "no file on offer\n"; exit; }
if ($what === 'off') { echo is_file($to) && rename($to, $to.'.off') ? "taken off every shop's page\n" : "nothing on offer\n"; exit; }
$from = $upload.'/'.basename($to);
if (is_file($from)) {
    if (hash_file('sha256', $from) !== $sha) { echo "FAIL: the uploaded file is not the checked one\n"; exit(1); }
    if (!is_dir(dirname($to))) mkdir(dirname($to), 0750, true);
    rename($from, $to); chmod($to, 0640);
    if (is_file($to.'.off')) unlink($to.'.off'); // an earlier copy taken off the page
}
echo 'file: ', is_file($to) ? filesize($to).' bytes, SHA-256 '.(hash_file('sha256', $to) === $sha ? 'correct' : 'WRONG') : 'missing', "\n";
echo 'offered on Desktop tills: ', RaWindowsTill::build() ? 'yes' : 'no', "\naddress to type: ", RaWindowsTill::posAddress(), "\n";
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->get(['id', 'name']) as $s) {
    echo "  $s->id $s->name: offered version ", RaWindowsTill::build((int) $s->id)['version'] ?? 'none', ", owners and managers who can download it: ", DB::table('users')->where('ra_shop_id', $s->id)->whereIn('ra_role', ['owner', 'manager'])->where('ra_status', 'active')->count(), "\n";
}
echo 'downloads so far: ', DB::table('ra_audit_logs')->where('action', 'windows_app_downloaded')->count(), "\n";
