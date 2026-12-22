<?php
// Adds the staff phone app's server part to a CRM folder: its own new files, plus one line at the end of routes/api.php.
// Safe to run again. Usage: php install.php /path/to/crm [--check]. Stops before changing anything if a file isn't as expected.
$crm = rtrim($argv[1] ?? '', '/'); $check = ($argv[2] ?? '') === '--check';
$from = __DIR__.'/files';
foreach (['artisan', 'routes/api.php', 'app/Services/Totp.php', 'app/Services/TicketService.php', 'app/Services/WorkTaskService.php'] as $f) if (!is_file("$crm/$f")) { echo "FAIL: $f missing\n"; exit(1); }
$api = file_get_contents("$crm/routes/api.php"); $in = str_contains($api, 'mobile_staff_api.php');
if (!$in && (str_contains($api, 'v1/staff') || str_ends_with(rtrim($api), '?>'))) { echo "FAIL: routes/api.php is not as expected\n"; exit(1); }
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $f) $files[] = substr($f->getPathname(), strlen($from) + 1);
if (!$in) foreach ($files as $f) if (is_file("$crm/$f")) { echo "FAIL: $f is already there\n"; exit(1); }
echo 'new files: '.count($files).'; '.($in ? 'route line already in' : 'one line to add to routes/api.php')."\n";
if ($check) { echo "CHECK=ok\n"; exit; }
foreach ($files as $f) { @mkdir(dirname("$crm/$f"), 0755, true); if (!copy("$from/$f", "$crm/$f")) { echo "FAIL: $f\n"; exit(1); } }
if (!$in && file_put_contents("$crm/routes/api.php", rtrim($api)."\n\nrequire __DIR__.'/mobile_staff_api.php';\n") === false) { echo "FAIL: routes/api.php\n"; exit(1); }
echo "INSTALLED=ok\n";
