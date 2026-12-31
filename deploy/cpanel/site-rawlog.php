<?php
// Read-only: a website's own visit log through WHM's cPanel icon (one short session, signed out at the end). Prints only the lines asked for, without addresses. Stops at the first refusal.
// Usage: php site-rawlog.php /app <account domain> <website> <path> <from UTC> <to UTC>
[, $dir, $domain, $site, $path, $from, $to] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Http;
$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $f = $cp->findDomain($domain); if (count($f) !== 1) exit("STOP: account not found\n"); $u = $f[0]['user'];
$clean = fn ($x) => mb_substr(preg_replace(['~https?://\S+~', '~cpsess\w+~', '~\b\d{1,3}(\.\d{1,3}){3}\b~', '~session=\S+~'], ['(link)', '(session)', '(address)', '(session)'], (string) $x), 0, 250);
try { $d = (new ReflectionMethod($cp, 'whm'))->invoke($cp, 'create_user_session', ['api.version' => 1, 'user' => $u, 'service' => 'cpaneld']); } catch (Throwable $e) { exit('STOP: WHM refused the cPanel sign-in: '.$clean($e->getMessage())."\n"); }
$url = $d['data']['url'] ?? $d['url'] ?? null; if (!$url) exit('STOP: WHM gave no cPanel link; answer has: '.implode(',', array_keys($d))."\n");
echo "WHM opened the cPanel: yes\n";
$jar = new GuzzleHttp\Cookie\CookieJar(); $web = fn () => Http::withOptions(['cookies' => $jar, 'allow_redirects' => ['max' => 5]])->withUserAgent('Mozilla/5.0')->connectTimeout(8)->timeout(40);
$p = parse_url($url); $base = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : ''); $sess = preg_match('~/cpsess\w+~', $url, $m) ? $m[0] : '';
try {
    $r = $web()->get($url); echo 'signed in: '.$r->status()."\n"; if ($r->status() !== 200) throw new RuntimeException('cPanel did not let the session in');
    $r = $web()->get("$base$sess/frontend/jupiter/raw/index.html"); echo 'Raw Access page: '.$r->status()."\n"; if ($r->status() !== 200) throw new RuntimeException('Raw Access page refused');
    $links = []; foreach (preg_split('~</tr>~i', $r->body()) as $row) if (str_contains($row, $site) && preg_match_all('~href\s*=\s*["\']([^"\']+)["\']~i', $row, $m)) foreach ($m[1] as $h) $links[] = html_entity_decode($h);
    $links = array_values(array_unique($links)); foreach ($links as $l) echo '  link: '.preg_replace('~cpsess\w+~', '(session)', $l)."\n"; echo 'log links for the site: '.count($links)."\n";
    $t = preg_replace('~<(script|style).*?</\\1>~is', '', $r->body()); foreach (preg_split('~</tr>~i', $t) as $row) if (str_contains($row, $site)) echo '  page row: '.$clean(trim(preg_replace('~\s+~', ' ', strip_tags($row))))."\n";
    echo '  archived logs on the page: '.preg_match_all('~href="[^"]*\.gz~i', $t).'; words: '.$clean(implode(' | ', array_slice(preg_grep('~archiv|hours|process|current~i', array_map(fn ($x) => trim(preg_replace('~\s+~', ' ', $x)), preg_split('~\n~', strip_tags($t)))), 0, 8)))."\n";
    foreach ($links as $l) {
        $full = str_starts_with($l, 'http') ? $l : (str_starts_with($l, '/') ? $base.(str_contains($l, '/cpsess') ? '' : $sess).$l : "$base$sess/frontend/jupiter/raw/$l");
        $r = $web()->get($full); $b = $r->body(); if (str_starts_with($b, "\x1f\x8b")) $b = (string) gzdecode($b);
        $ls = explode("\n", $b); $n = 0; $first = $last = null; $out = []; $near = [];
        foreach ($ls as $x) if (preg_match('~\[(\d\d)/(\w{3})/(\d{4}):(\d\d:\d\d:\d\d) ([+-]\d{4})\] "(\w+) ([^ ?"]*)[^"]*" (\d{3}) (\S+)(?: "[^"]*" "([^"]*)")?~', $x, $m)) {
            $w = strtotime("$m[1] $m[2] $m[3] $m[4] $m[5]"); $first ??= $w; $last = $w; $n++;
            if ($w < strtotime("$from UTC") || $w > strtotime("$to UTC") || $m[7] !== $path) continue;
            $out[] = gmdate('H:i:s', $w)." $m[6] $m[7] status $m[8] size $m[9] ".(preg_match('/iPhone|Android|Windows|Macintosh|Linux/i', $m[10] ?? '', $k) ? $k[0] : '');
        }
        $days = []; $odd = 0; foreach ($ls as $x) { if (preg_match('~\[(\d\d/\w{3})/\d{4}:~', $x, $m)) $days[$m[1]] = ($days[$m[1]] ?? 0) + 1; elseif (trim($x) !== '') $odd++; } $k = array_slice($days, -4, null, true);
        echo '  file '.strlen($b).' bytes, '.count($ls)." lines, $odd without a date; last days ".json_encode($k).'; ends with a whole line: '.(str_ends_with($b, "\n") ? 'yes' : 'NO').'; last-modified '.($r->header('Last-Modified') ?: 'not given')."\n";
        foreach ($ls as $x) if (str_contains($x, ltrim($path, '/')) && preg_match('~\[30/Dec/2026:(\d\d):(\d\d):~', $x, $q) && preg_match('~\] "([^"]*)" (\d{3}|-)~', $x, $m) && preg_match('~:(\d\d:\d\d:\d\d ([+-]\d{4}))\]~', $x, $z) && ($w = strtotime('30 Dec 2026 '.$z[1])) >= strtotime('2026-12-30 06:05 UTC') && $w <= strtotime('2026-12-30 06:30 UTC')) echo '  any form '.gmdate('H:i:s', $w).' '.(preg_match('~shop-request~', $m[1]) ? 'the page itself' : 'only named as the page before')." status $m[2]\n";
        echo (str_contains($l, 'ssl') ? 'SSL' : 'plain').' log: '.$r->status().", $n visits".($first ? ', '.gmdate('d M H:i', $first).' to '.gmdate('d M H:i', $last).' UTC' : '')."; lines for $path in the window: ".count($out)."\n"; foreach (array_slice($out, 0, 60) as $o) echo "  $o\n";
    }
    foreach (['errors' => 'Errors page', 'visitors' => 'Visitors page'] as $pg => $name) { $r = $web()->get("$base$sess/frontend/jupiter/stats/$pg.html"); echo "$name: ".$r->status()."\n"; }
} catch (Throwable $e) { echo 'STOP: '.$clean($e->getMessage())."\n"; }
finally { try { echo 'signed out: '.$web()->get("$base$sess/logout/")->status()."\n"; } catch (Throwable) { echo "sign-out not answered\n"; } }
echo "RAWLOG=done\n";
