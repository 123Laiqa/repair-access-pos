<?php
// Read-only: what sits at one address that is not ours. File: "domain label". Prints names, sizes, dates, which kinds of settings the
// code uses, database names and last visits by day. Never prints file contents, settings values or visitor addresses.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!preg_match('/^([a-z0-9.-]+) ([a-z0-9-]+)$/', trim((string) file_get_contents($argv[2])), $m)) exit("FAIL: file\n");
$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $uapi = new ReflectionMethod($cp, 'uapi'); $f = $cp->findDomain($m[1])[0]; $u = $f['user'];
$dir = substr($cp->subdomains($u)["$m[2].$m[1]"], strlen("/home/$u/")); $total = 0;
$walk = function (string $d, int $deep) use (&$walk, $uapi, $cp, $u, &$total, $dir) {
    foreach ((array) $uapi->invoke($cp, $u, 'Fileman', 'list_files', ['dir' => $d, 'show_hidden' => 1, 'include_mime' => 0]) as $x) {
        $total += (int) ($x['size'] ?? 0); echo '  '.substr("$d/{$x['file']}", strlen($dir) + 1).' '.$x['type'].' '.(int) ($x['size'] ?? 0).' bytes, '.gmdate('Y-m-d H:i', (int) ($x['mtime'] ?? 0))."\n";
        if ($x['type'] === 'dir' && $deep < 1) $walk("$d/{$x['file']}", $deep + 1);
    }
};
echo "folder $dir of $u\n"; $walk($dir, 0); echo "size listed: $total bytes\n";
foreach (['index.php', '.htaccess'] as $n) {
    $b = (string) $cp->readFile($u, $dir, $n);
    echo "$n: ".strlen($b).' bytes; uses '.implode(', ', array_keys(array_filter(['mysql' => preg_match('/mysqli|new PDO|DB_HOST/i', $b), 'web calls to another server' => preg_match('/curl_init|proxy|https?:\/\//i', $b), 'sessions' => stripos($b, 'session_start') !== false, 'includes' => preg_match('/\b(require|include)(_once)?\b/', $b)])))."\n";
    preg_match_all('#https?://([a-z0-9.-]+)#i', $b, $h); echo '  hosts named: '.implode(', ', array_unique($h[1]))."\n";
    preg_match_all('#\b(?:require|include)(?:_once)?\b[^;]{0,120};#', $b, $h); foreach (array_slice($h[0], 0, 5) as $x) echo '  '.preg_replace('/\s+/', ' ', $x)."\n";
}
foreach (['Mysql' => 'list_databases'] as $mod => $fn) try { foreach ((array) $uapi->invoke($cp, $u, $mod, $fn) as $x) echo 'database '.($x['database'] ?? '?').', '.(int) ($x['disk_usage'] ?? 0)." bytes\n"; } catch (Throwable $e) { echo mb_substr($e->getMessage(), 0, 150)."\n"; }
try { $s = (array) $uapi->invoke($cp, $u, 'Stats', 'get_site_errors', ['domain' => "$m[2].$m[1]", 'maxlines' => 1]); echo 'error log lines: '.count($s)."\n"; } catch (Throwable $e) {}
foreach ((array) $uapi->invoke($cp, $u, 'Fileman', 'list_files', ['dir' => 'access-logs', 'show_hidden' => 0, 'include_mime' => 0]) as $x) if (str_contains($x['file'], "$m[2].$m[1]")) echo "visits log {$x['file']}: ".(int) $x['size'].' bytes, last written '.gmdate('Y-m-d H:i', (int) $x['mtime'])."\n";
