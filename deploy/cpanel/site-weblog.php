<?php
// Read-only: one website's own web log and error log for a few minutes. No visitor addresses, no query strings. Usage: php site-weblog.php /app <account domain> <website> <from UTC> <to UTC>
[, $dir, $domain, $site, $from, $to] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $f = $cp->findDomain($domain); if (count($f) !== 1) exit("FAIL: account\n"); $u = $f[0]['user'];
$uapi = new ReflectionMethod($cp, 'uapi'); $t = fn ($x) => strtotime($x.' UTC'); $why = fn ($e) => mb_substr(preg_replace('/token[^ ]*/i', '', $e->getMessage()), 0, 300)."\n";
$hide = fn ($l) => preg_replace(['/[\w.+-]+@[\w.-]+/', '/\b\d{1,3}(\.\d{1,3}){3}\b(:\d+)?/', '/\b[0-9a-f]{1,4}(:[0-9a-f]{0,4}){3,}\b/i', '/\?[^ "]*/'], ['(email)', '(address)', '(address)', ''], $l);
foreach (["$site-ssl_log", $site] as $n) try {
    $d = $uapi->invoke($cp, $u, 'Fileman', 'get_file_content', ['dir' => "/home/$u/access-logs", 'file' => $n, 'update_html_document_encoding' => 0]); $c = (string) ($d['content'] ?? ''); $ls = explode("\n", $c); echo "== $n ".count($ls)." lines\n"; $k = 0;
    foreach ($ls as $l) if (preg_match('/\[(\d\d)\/(\w{3})\/(\d{4}):(\d\d:\d\d:\d\d) ([+-]\d{4})\] "(\w+) ([^ ?"]*)[^"]*" (\d{3}) (\S+)/', $l, $m) && ($w = strtotime("$m[1] $m[2] $m[3] $m[4] $m[5]")) >= $t($from) && $w <= $t($to) && $k++ < 150) echo ' '.gmdate('H:i:s', $w)." $m[6] ".mb_substr($m[7], 0, 80)." $m[8] $m[9]\n";
} catch (Throwable $e) { echo "== $n not read: ".$why($e); }
foreach (['error', 'suexec'] as $log) try {
    $r = (array) $uapi->invoke($cp, $u, 'Stats', 'get_site_errors', ['domain' => $site, 'log' => $log, 'maxlines' => 300]); echo "== site errors ($log): ".count($r)." lines\n";
    foreach (array_slice($r, 0, 40) as $x) echo ' '.(isset($x['date']) ? gmdate('d H:i:s', (int) $x['date']).' ' : '').mb_substr($hide((string) ($x['entry'] ?? json_encode($x))), 0, 300)."\n";
} catch (Throwable $e) { echo "== site errors ($log) not read: ".$why($e); }
$api2 = new ReflectionMethod($cp, 'api2');
foreach ([['Stats', 'lastvisitors'], ['LastVisitors', 'lastvisitors']] as [$mod, $fn]) try { $r = $api2->invoke($cp, $u, $mod, $fn, ['domain' => $site, 'ssl' => 1]); echo "== $mod::$fn ".count($r)." rows\n"; foreach (array_slice($r, 0, 5) as $x) echo ' '.mb_substr($hide(json_encode($x)), 0, 300)."\n"; } catch (Throwable $e) { echo "== $mod::$fn not read: ".$why($e); }
// What reached the POS from every shop website through its forwarding file (the POS's own web log, on our side).
$by = []; $h = @fopen('/home/phonelabs/access-logs/pos-origin.phonelabsburnley.co.uk-ssl_log', 'r'); while ($h && ($l = fgets($h)) !== false)
    if (preg_match('/^(\S+) .*?\[(\d\d)\/(\w{3})\/(\d{4}):(\d\d:\d\d:\d\d) ([+-]\d{4})\] "(\w+) ([^ ?"]*)[^"]*" (\d{3}) (\S+) "[^"]*" "([^"]*)"/', $l, $m) && ($w = strtotime("$m[2] $m[3] $m[4] $m[5] $m[6]")) >= $t($from) && $w <= $t($to) && !(preg_match('/curl/i', $m[11]) || ($m[9] < 400 && preg_match('/\.(css|js|png|jpe?g|webp|svg|woff2?|ico)$/', $m[8]))))
        echo ' '.gmdate('H:i:s', $w)." from ".substr(md5($m[1]), 0, 4)." $m[7] ".mb_substr($m[8], 0, 60)." $m[9] $m[10] ".(preg_match('/HeadlessChrome|curl|bot|iPhone|Android|Windows|Macintosh|Linux/i', $m[11], $b) ? $b[0] : 'other')."\n";
echo "WEBLOG=done\n";
