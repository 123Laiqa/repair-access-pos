<?php
// Additive CRM overlay; review against the installed schema before copying.
$to = $argv[1] ?? '';
$check = in_array('--check', $argv, true);
if (!$to || !is_file("$to/artisan")) { fwrite(STDERR, "Choose a CRM application directory.\n"); exit(1); }
$files = [];
$src = __DIR__.'/files';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->isFile()) $files[] = substr($f->getPathname(), strlen($src)+1);
}
$routes = ['api.php' => 'sales_intake_api.php', 'web.php' => 'sales_intake.php'];
foreach ($routes as $route => $add) {
    $p = "$to/routes/$route";
    if (!is_file($p) || str_ends_with(rtrim(file_get_contents($p)), '?>')) { fwrite(STDERR, "Route layout unsupported.\n"); exit(1); }
}
foreach ($files as $f) {
    if (is_file("$to/$f") && hash_file('sha256', "$to/$f") !== hash_file('sha256', "$src/$f")) { fwrite(STDERR, "Existing file differs: $f\n"); exit(1); }
}
if ($check) { echo "CHECK=ok\n"; exit; }
foreach ($files as $f) { @mkdir(dirname("$to/$f"), 0755, true); if (!copy("$src/$f", "$to/$f")) exit(1); }
foreach ($routes as $route => $add) {
    $p = "$to/routes/$route"; $s = file_get_contents($p);
    if (!str_contains($s, "'/$add'")) file_put_contents($p, "\nrequire __DIR__.'/$add';\n", FILE_APPEND);
}
echo "INSTALLED=ok\n";
