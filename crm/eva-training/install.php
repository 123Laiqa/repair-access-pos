<?php
// Adds the Train Eva page to a CRM folder: copies its own new files and adds one line to each of two existing files, and brings Eva's voice script from the POS. Safe to run again.
// Usage: php install.php /path/to/crm [--check]. Stops before changing anything if an existing file isn't as expected.
$crm = rtrim($argv[1] ?? '', '/'); $check = ($argv[2] ?? '') === '--check';
$from = __DIR__.'/files';
if (!is_file("$crm/artisan") || !is_file("$crm/app/Models/PosInstallation.php")) { echo "FAIL: not the CRM folder\n"; exit(1); }
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $f) $files[] = substr($f->getPathname(), strlen($from) + 1);
$voice = dirname(__DIR__, 2).'/pos/public/js/ra-eva.js'; // one copy of the voice code: the POS's
if (!is_file($voice)) { echo "FAIL: Eva's voice script is missing\n"; exit(1); }
$nav = "      @if(\$u->can_('admin.users'))<a href=\"{{ route('sounds.admin') }}\"";
$edits = [
    'routes/web.php' => ['eva_training.php', null, "\nrequire __DIR__.'/eva_training.php';\n"],
    'resources/views/layout.blade.php' => ["route('eva-training')", [
        [$nav, "      @if(\$u->can_('admin.users'))<a href=\"{{ route('eva-training') }}\" class=\"{{ request()->routeIs('eva-training') ? 'on' : '' }}\">Train Eva</a>@endif\n"],
    ], null],
];
$write = [];
foreach ($edits as $file => [$mark, $before, $append]) {
    $s = file_get_contents("$crm/$file");
    if ($s === false) { echo "FAIL: $file missing\n"; exit(1); }
    if (str_contains($s, $mark)) { echo "already in: $file\n"; continue; }
    if ($append !== null) { if (str_ends_with(rtrim($s), '?>')) { echo "FAIL: $file ends with a closing tag\n"; exit(1); } $s = rtrim($s)."\n".$append; }
    foreach ($before ?? [] as [$at, $add]) {
        if (substr_count($s, $at) !== 1) { echo "FAIL: $file is not as expected\n"; exit(1); }
        $s = str_replace($at, $add.$at, $s);
    }
    $write[$file] = $s;
}
echo 'new files: '.count($files).'; files to edit: '.(implode(', ', array_keys($write)) ?: 'none')."\n";
if ($check) { echo "CHECK=ok\n"; exit; }
foreach ($files as $f) { @mkdir(dirname("$crm/$f"), 0755, true); if (!copy("$from/$f", "$crm/$f")) { echo "FAIL: $f\n"; exit(1); } }
@mkdir("$crm/resources/eva", 0755, true); if (!copy($voice, "$crm/resources/eva/ra-eva.js")) { echo "FAIL: voice script\n"; exit(1); }
foreach ($write as $f => $s) if (file_put_contents("$crm/$f", $s) === false) { echo "FAIL: $f\n"; exit(1); }
echo "INSTALLED=ok\n";
