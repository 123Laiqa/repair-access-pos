<?php

// Puts the Windows till app where the POS hands it out, only if it is exactly the file the code names (size and SHA-256).
// Uploaded by hand to ra-release-control first. `link` prints a link that works for ten minutes, to test the real download.
[, $app, $upload, $what] = $argv + [3 => 'put'];
require $app.'/vendor/autoload.php';
(require $app.'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\RaWindowsTill;
use Illuminate\Support\Facades\DB;

$to = RaWindowsTill::path(); $sha = (string) config('ra_desktop_till.sha256');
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
    echo "  $s->id $s->name: owners and managers who can download it: ", DB::table('users')->where('ra_shop_id', $s->id)->whereIn('ra_role', ['owner', 'manager'])->where('ra_status', 'active')->count(), "\n";
}
echo 'downloads so far: ', DB::table('ra_audit_logs')->where('action', 'windows_app_downloaded')->count(), "\n";
