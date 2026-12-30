<?php
// Adds the show/hide eye to the CRM's password boxes. Uses the POS's own js/ra-eye.js. Safe to run again. Usage: install.php <crm folder> [--check]
$crm = rtrim($argv[1] ?? '', '/'); $js = __DIR__.'/../../pos/public/js/ra-eye.js';
$fail = function (string $w) { echo "FAIL: $w\n"; exit(1); };
if (!is_file("$crm/artisan") || !is_file("$crm/app/Models/PosInstallation.php")) $fail('not the CRM folder');
if (!is_file($js)) $fail('ra-eye.js missing');
$tag = '<script src="{{ asset(\'js/ra-eye.js\') }}?v='.substr(md5_file($js), 0, 8).'" defer></script>'; $write = [];
foreach (['resources/views/layout.blade.php', 'resources/views/auth/guest.blade.php'] as $f) {
    $s = @file_get_contents("$crm/$f"); if ($s === false) $fail("$f missing");
    $n = preg_replace('~<script src="\{\{ asset\(\'js/ra-eye\.js\'\) \}\}[^>]*></script>\n?~', '', $s); // an older version of the line
    if (substr_count($n, '</body>') !== 1) $fail("$f is not as expected");
    $n = str_replace('</body>', "$tag\n</body>", $n); if ($n !== $s) $write[$f] = $n;
}
echo 'files to edit: '.(implode(', ', array_keys($write)) ?: 'none')."\n";
if (($argv[2] ?? '') === '--check') { echo "CHECK=ok\n"; exit; }
@mkdir("$crm/public/js", 0755, true); if (!copy($js, "$crm/public/js/ra-eye.js")) $fail('js');
chmod("$crm/public/js", 0755); chmod("$crm/public/js/ra-eye.js", 0644); // the web server must be able to read them
foreach ($write as $f => $s) if (file_put_contents("$crm/$f", $s) === false) $fail($f);
echo "INSTALLED=ok\n";
