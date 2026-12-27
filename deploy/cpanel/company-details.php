<?php
// Fills the company details the Terms and Privacy pages name, from a private file on the server (never in the repo).
// Shows which fields changed, not their contents, and keeps the old values. Usage: php company-details.php /path/to/app file.json backup-folder
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaCompanyDetails as C;
use Illuminate\Support\Facades\DB;
$d = json_decode((string) @file_get_contents($argv[2]), true);
$ok = ['legal_name', 'registered_address', 'company_number', 'contact_email'];
if (!is_array($d) || array_diff(array_keys($d), $ok) || array_diff($ok, array_keys($d)) || !filter_var($d['contact_email'], FILTER_VALIDATE_EMAIL) || !preg_match('/^[A-Za-z0-9]{8}$/', $d['company_number'])) { echo "The file is not right. Nothing changed.\n"; exit(1); }
$was = C::all();
$copy = $argv[3].'/company-details-before-'.gmdate('Ymd-His').'.json';
if (file_put_contents($copy, json_encode($was)) === false) { echo "Could not keep the old values. Nothing changed.\n"; exit(1); }
chmod($copy, 0600);
$by = (int) DB::table('ra_company_details')->orderBy('id')->value('updated_by') ?: (int) DB::table('users')->where('ra_role', 'super_admin')->where('ra_status', 'active')->orderBy('id')->value('id');
C::save($d + $was, $by); // the other fields keep what they had
foreach (C::all() as $k => $v) echo "$k: ".($v === '' ? 'empty' : 'filled').($v === $was[$k] ? '' : ' (changed)')."\n";
echo 'complete='.(C::complete() ? 'yes' : 'NO')." kept=$copy\n";
