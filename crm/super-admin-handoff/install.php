<?php
// Additive CRM overlay: preflight expected layout and routes; never replace other modules.
// Usage: php install.php /path/to/crm [--check]
$crm = rtrim($argv[1] ?? '', '/');
$check = ($argv[2] ?? '') === '--check';
if (!is_file("$crm/artisan") || !is_file("$crm/app/Models/PosInstallation.php")) { echo "FAIL: not the CRM folder\n"; exit(1); }
$from = __DIR__.'/files';
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $f) $files[] = substr($f->getPathname(), strlen($from) + 1);
$edits = [
    'routes/web.php' => ["require __DIR__.'/crm_super_admin.php';", null],
    'resources/views/layout.blade.php' => ["@include('super-admin-handoff._menu')", '<div class="nav-links">'],
];
$write = [];
foreach ($edits as $f => [$line, $anchor]) {
    $s = @file_get_contents("$crm/$f");
    if ($s === false) { echo "FAIL: $f missing\n"; exit(1); }
    if (substr_count($s, $line) === 1) continue;
    if (str_contains($s, $line)) { echo "FAIL: duplicate hook in $f\n"; exit(1); }
    if ($anchor === null) {
        if (str_ends_with(rtrim($s), '?>')) { echo "FAIL: closing tag in $f\n"; exit(1); }
        $write[$f] = rtrim($s)."\n".$line."\n";
    } else {
        if (substr_count($s, $anchor) !== 1) { echo "FAIL: unexpected layout in $f\n"; exit(1); }
        $write[$f] = str_replace($anchor, $anchor."\n    ".$line, $s);
    }
}
foreach ($files as $f) {
    if (file_exists("$crm/$f") && hash_file('sha256', "$crm/$f") !== hash_file('sha256', "$from/$f")) { echo "FAIL: conflicting $f\n"; exit(1); }
}
if ($check) { echo "CHECK=ok\n"; exit; }
foreach ($files as $f) { @mkdir(dirname("$crm/$f"), 0755, true); if (!copy("$from/$f", "$crm/$f")) { echo "FAIL: $f\n"; exit(1); } }
foreach ($write as $f => $s) if (file_put_contents("$crm/$f", $s) === false) { echo "FAIL: $f\n"; exit(1); }
echo "INSTALLED=ok\n";
