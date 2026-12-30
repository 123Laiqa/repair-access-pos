<?php
// Read-only: rows by table in the newest two database backups, only where they differ. Numbers only. Usage: php backup-compare.php <folder>
$f = glob($argv[1].'/pos-db-*.sql.gz'); usort($f, fn ($a, $b) => filemtime($a) <=> filemtime($b)); $f = array_slice($f, -2); $c = [];
foreach ($f as $i => $p) { echo basename($p).' '.filesize($p)." bytes\n"; $h = gzopen($p, 'r'); $t = ''; $new = true;
    while (($l = gzgets($h, 1 << 20)) !== false) { if ($new && preg_match('/^INSERT INTO `(\w+)`/', $l, $m)) $t = $m[1]; elseif ($new && !str_starts_with($l, '(')) $t = ''; if ($t !== '') $c[$t][$i] = ($c[$t][$i] ?? 0) + strlen($l); $new = str_ends_with($l, "\n"); } gzclose($h); }
foreach ($c as $t => $n) if (abs(($n[0] ?? 0) - ($n[1] ?? 0)) > 3000 || !isset($n[0], $n[1])) echo "  $t ".($n[0] ?? 0).' -> '.($n[1] ?? 0)." characters\n";
echo "COMPARE=done\n";
