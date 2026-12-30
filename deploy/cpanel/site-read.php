<?php
// Read-only: folders, and named parts of files, of one shop's own website. Usage: php site-read.php /app /private/site-read.json
// {domain, ls:[folder], grep:[{file, find(regex), around, max}], log:[file]}. Paths are from the account's home. Never opens .env files; numbers and emails in logs are masked.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$q = json_decode((string) file_get_contents($argv[2]), true) ?: exit("FAIL: plan\n"); $cp = app(App\Services\RaHostingAutoSetup::class)->driver();
$f = $cp->findDomain($q['domain']); if (count($f) !== 1) exit("FAIL: account\n"); $u = $f[0]['user']; $end = time() + 80; echo "account folder of the site: {$f[0]['docroot']}\n";
$uapi = new ReflectionMethod($cp, 'uapi'); $safe = fn ($p) => !preg_match('~(^|/)\.env|\.\.|\.(sql|gz|zip|pem|key)$~i', $p);
$read = function (string $p) use ($cp, $u, $uapi) { $d = $uapi->invoke($cp, $u, 'Fileman', 'get_file_content', ['dir' => "/home/$u/".dirname($p), 'file' => basename($p), 'update_html_document_encoding' => 0]); return (string) ($d['content'] ?? ''); };
foreach ($q['ls'] ?? [] as $d) try { echo "[$d] ".implode(' ', array_slice($cp->listFiles($u, $d) ?? ['(none)'], 0, 200))."\n"; } catch (Throwable $e) { echo "[$d] not read\n"; }
foreach ($q['sizes'] ?? [] as $d) try { foreach ($uapi->invoke($cp, $u, 'Fileman', 'list_files', ['dir' => "/home/$u/$d", 'include_mime' => 1, 'include_permissions' => 1, 'show_hidden' => 1]) as $x) echo "  $d/{$x['file']} | {$x['type']} | {$x['size']} bytes | ".gmdate('Y-m-d H:i', (int) $x['mtime']).' | '.($x['nicemode'] ?? '')."\n"; } catch (Throwable $e) { echo "[$d] not read\n"; }
foreach ($q['log'] ?? [] as $p) try {
    if (!$safe($p)) continue; $t = $read($p); echo "== $p ".strlen($t)." bytes\n"; $n = [];
    foreach (explode("\n", $t) as $l) if (preg_match('/^\[?(\d{4}-\d\d-\d\d|\d\d-\w{3}-\d{4})[ T][\d:]+/', $l, $m) && preg_match('/error|fatal|exception/i', $l)) { $k = preg_replace(['/^\[[^\]]*\]\s*/', '/[\w.+-]+@[\w.-]+/', '/\+?\d{7,}/'], ['', '(email)', '(number)'], mb_substr($l, 0, 420)); $n[$k] = [($n[$k][0] ?? 0) + 1, substr($l, 0, 28)]; }
    foreach (array_slice($n, -($q['last'] ?? 14), null, true) as $k => [$c, $w]) echo " x$c last $w: ".$k."\n";
} catch (Throwable $e) { echo "== $p not read: ".mb_substr(preg_replace('/token[^ ]*/i', '', $e->getMessage()), 0, 420)."\n"; }
foreach ($q['grep'] ?? [] as $g) { if (time() > $end) exit("(out of time)\n"); foreach ((array) $g['file'] as $p) try {
    if (!$safe($p)) { echo "== $p refused\n"; continue; } $t = $read($p); $ls = explode("\n", $t); $done = -1; $c = 0; echo "== $p ".strlen($t).' bytes, '.count($ls)." lines\n";
    foreach ($ls as $i => $l) if (preg_match($g['find'], $l) && $c++ < ($g['max'] ?? 12)) for ($j = max($done + 1, $i - ($g['around'] ?? 0)); $j <= min(count($ls) - 1, $i + ($g['around'] ?? 0)); $j++) { echo ' '.($j + 1).': '.mb_substr($ls[$j], 0, 260)."\n"; $done = $j; }
} catch (Throwable $e) { echo "== $p not read\n"; } }
foreach ($q['tree'] ?? [] as $t) { $todo = [$t['dir']]; $seen = 0; while ($todo && time() < $end) { $d = array_shift($todo); if (preg_match('~/(node_modules|vendor|storage|admin|\.git)$~', $d)) continue;
    try { $l = $uapi->invoke($cp, $u, 'Fileman', 'list_files', ['dir' => "/home/$u/$d", 'show_hidden' => 0]); } catch (Throwable) { continue; }
    foreach ($l as $x) { if ($x['type'] === 'dir') { $todo[] = "$d/{$x['file']}"; continue; } if (!str_ends_with($x['file'], '.php') || (int) $x['size'] > 900000) continue; if (time() > $end) break; $seen++;
        try { $c = $read("$d/{$x['file']}"); } catch (Throwable) { continue; } foreach (explode("\n", $c) as $i => $ln) if (preg_match($t['find'], $ln, $m, PREG_OFFSET_CAPTURE)) echo "$d/{$x['file']}:".($i + 1).': '.trim(mb_strcut($ln, max(0, $m[0][1] - 110), 260))."\n"; } }
    echo "$seen files searched".($todo ? ', OUT OF TIME, left: '.implode(' ', array_slice($todo, 0, 12)) : '')."\n"; }
echo "READ=done\n";
