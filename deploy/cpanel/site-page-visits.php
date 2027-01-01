<?php
// Read-only: who opened named pages of one website, from its own visit logs (current, archived and monthly totals), through WHM's cPanel icon; one short session, signed out at the end.
// Prints counts, dates and a letter for each visitor. Never an internet address, a query or a page's contents. Usage: <app> <private json {domain, site, pages(regex), signed(regex: pages only a signed-in person gets), months(regex for monthly totals)}>
[, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); use Illuminate\Support\Facades\Http;
ini_set('memory_limit', '1024M'); $q = json_decode((string) file_get_contents($json), true) ?: exit("FAIL: plan\n"); $cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $f = $cp->findDomain($q['domain']); if (count($f) !== 1) exit("STOP: account not found\n"); $u = $f[0]['user'];
$uapi = new ReflectionMethod($cp, 'uapi'); $clean = fn ($x) => mb_substr(preg_replace(['~https?://\S+~', '~cpsess\w+~', '~\b\d{1,3}(\.\d{1,3}){3}\b~', '~session=\S+~'], ['(link)', '(session)', '(address)', '(session)'], (string) $x), 0, 250);
foreach (['logs', 'tmp/awstats', 'tmp/awstats/ssl', 'tmp/webalizer', 'access-logs', '.cpanel/logs'] as $d) try { foreach ($uapi->invoke($cp, $u, 'Fileman', 'list_files', ['dir' => "/home/$u/$d", 'show_hidden' => 1]) as $x) if ($x['type'] !== 'dir') $seen[] = "$d/{$x['file']} {$x['size']} ".gmdate('Y-m-d', (int) $x['mtime']); } catch (Throwable) { $seen[] = "$d (none)"; }
echo 'log files: '.implode(' | ', array_slice($seen ?? [], 0, 60))."\n";
$jar = new GuzzleHttp\Cookie\CookieJar(); $web = fn () => Http::withOptions(['cookies' => $jar, 'allow_redirects' => ['max' => 5]])->withUserAgent('Mozilla/5.0')->connectTimeout(8)->timeout(90); $V = []; $all = []; $staff = [];
try {
    $d = (new ReflectionMethod($cp, 'whm'))->invoke($cp, 'create_user_session', ['api.version' => 1, 'user' => $u, 'service' => 'cpaneld']); $url = $d['data']['url'] ?? $d['url'] ?? throw new RuntimeException('no cPanel link');
    $p = parse_url($url); $base = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : ''); $sess = preg_match('~/cpsess\w+~', $url, $m) ? $m[0] : ''; if ($web()->get($url)->status() !== 200) throw new RuntimeException('cPanel did not let the session in');
    $r = $web()->get("$base$sess/frontend/jupiter/raw/index.html"); if ($r->status() !== 200) throw new RuntimeException('Raw Access page refused');
    preg_match_all('~href\s*=\s*["\']([^"\']+)["\']~i', $r->body(), $m); $links = array_values(array_unique(array_filter(array_map('html_entity_decode', $m[1]), fn ($l) => preg_match('~\.gz|getaccesslog|accesslog~i', $l) && str_contains($l, $q['site']) && !str_contains($l, 'testweb')))); echo 'logs offered: '.count($links)."\n";
    $t = preg_replace('~<(script|style).*?</\1>~is', '', $r->body()); echo '  the page says: '.$clean(implode(' | ', array_slice(array_values(preg_grep('~archive logs|remove the previous|no archived|configure~i', array_map(fn ($x) => trim(preg_replace('~\s+~', ' ', $x)), explode("\n", strip_tags($t))))), 0, 6)))."\n";
    preg_match_all('~<input[^>]*type=["\']?checkbox["\']?[^>]*>~i', $r->body(), $b); foreach ($b[0] as $x) echo '  box '.(preg_match('~name=["\']?([\w-]+)~', $x, $n) ? $n[1] : '?').': '.(stripos($x, 'checked') ? 'on' : 'off')."\n";
    $done = [];
    foreach ($links as $l) {
        $full = str_starts_with($l, 'http') ? $l : (str_starts_with($l, '/') ? $base.(str_contains($l, '/cpsess') ? '' : $sess).$l : "$base$sess/frontend/jupiter/raw/$l"); $r = $web()->get($full); $b = $r->body(); while (str_starts_with($b, "\x1f\x8b")) $b = (string) gzdecode($b);
        $n = 0; $first = $last = null; $tok = strtok($b, "\n");
        while ($tok !== false) { $x = $tok; $tok = strtok("\n");
            if (!preg_match('~^(\S+) \S+ \S+ \[(\d\d)/(\w{3})/(\d{4}):(\d\d:\d\d:\d\d) ([+-]\d{4})\] "(\w+) ([^ ?"]*)[^"]*" (\d{3}) (\S+)(?: "([^"]*)" "([^"]*)")?~', $x, $m)) continue;
            $w = strtotime("$m[2] $m[3] $m[4] $m[5] $m[6]"); $first = min($first ?? $w, $w); $last = max($last ?? 0, $w); $n++; $h = md5($x); $ip = $m[1];
            $hit = preg_match($q['pages'], rtrim($m[8], '/') ?: '/'); $in = preg_match($q['signed'], rtrim($m[8], '/') ?: '/');
            $all[$ip]['n'] = ($all[$ip]['n'] ?? 0) + 1; if ($in && $m[9] === '200') $staff[$ip][gmdate('m-d', $w)] = 1;
            if (preg_match('~^/livewire/message/(admin[\w.-]*|account\.login)~', $m[8], $lw) || ($m[7] === 'POST' && preg_match('~^/(admin-login|login)$~', $m[8], $lw))) { $k = $lw[1].' '.$m[9]; $tools[$k]['n'] = ($tools[$k]['n'] ?? 0) + 1; $tools[$k]['who'][$ip] = 1; $tools[$k]['days'][gmdate('m-d', $w)] = 1; $lwip[$ip][$k] = ($lwip[$ip][$k] ?? 0) + 1; }
            if ($m[9] === '200' && preg_match('~^/(admin(?!-login)|dashboard|customer-inquiries|orders|users|customers|contacts/)~', $m[8])) { $k = $m[7].' '.preg_replace('~\d+~', '#', $m[8]); $adm[$k]['n'] = ($adm[$k]['n'] ?? 0) + 1; $adm[$k]['who'][$ip] = 1; if (str_starts_with($m[8], '/contacts/')) $one[$m[8]] = 1; }
            if ($m[7] === 'POST' && $m[9] === '302' && preg_match('~^/(admin-login|login)$~', $m[8])) $post[$ip] = 1;
            if ($hit && !isset($done[$h.$n])) $V[$ip][] = [$w, $m[7], rtrim($m[8], '/'), (int) $m[9], (int) $m[10], $m[12] ?? '', str_contains($x, 'page=')];
        }
        echo '  '.(str_contains($l, '.gz') ? 'archived ' : 'current ').preg_replace('~.*[/=]~', '', preg_replace('~cpsess\w+~', '', $l)).' '.$r->status().' '.strlen($b)." bytes, $n visits".($first ? ', '.gmdate('Y-m-d H:i', $first).' to '.gmdate('Y-m-d H:i', $last) : '')."\n";
    }
} catch (Throwable $e) { echo 'STOP: '.$clean($e->getMessage())."\n"; } finally { try { if (isset($sess)) echo 'signed out: '.$web()->get("$base$sess/logout/")->status()."\n"; } catch (Throwable) { echo "sign-out not answered\n"; } }
$bot = '/bot|crawl|spider|slurp|facebookexternal|semrush|ahrefs|python|curl|wget|go-http|scan|headless|okhttp|axios|java|libwww|httpclient|monitor|preview|GPT|Claude|censys|zgrab|nuclei/i'; $me = array_unique(array_filter([gethostbyname($q['domain']), gethostbyname('phonelabsburnley.co.uk'), '127.0.0.1']));
echo 'single messages opened: '.count($one ?? [])." different\n"; foreach ($adm ?? [] as $k => $o) echo "opened $k: $o[n] times, ".count($o['who']).' visitors, of whom sent a sign-in form: '.count(array_intersect_key($o['who'], $post ?? []))."\n";
foreach ($tools ?? [] as $k => $o) echo "staff tool $k: $o[n] times, ".count($o['who']).' visitors, days '.implode(',', array_keys($o['days']))."\n";
uasort($V, fn ($a, $b) => min(array_column($a, 0)) <=> min(array_column($b, 0))); $i = 0;
foreach ($V as $ip => $hs) { $i++; $ok = array_filter($hs, fn ($h) => $h[3] === 200); $ua = (string) end($hs)[5]; $pg = []; foreach ($hs as $h) { $k = preg_replace('~\d+~', '#', $h[2]); $pg["$h[1] $k $h[3]"] = ($pg["$h[1] $k $h[3]"] ?? 0) + 1; }
    $days = []; foreach ($ok as $h) $days[gmdate('m-d', $h[0])] = ($days[gmdate('m-d', $h[0])] ?? 0) + 1;
    $name = (string) @gethostbyaddr($ip); $who = preg_match('~\.(googlebot|google)\.com$~', $name) ? 'proved Google' : ($name === $ip || $name === '' ? 'no name' : preg_replace('~[\d-]+~', '#', implode('.', array_slice(explode('.', $name), -3)))); $sz = []; foreach ($ok as $h) $sz[] = preg_replace('~\d+~', '#', basename($h[2])).'='.round($h[4] / 1024).'KB'.($h[6] ? ' later page' : '');
    echo "visitor $i | $who | sizes ".implode(' ', array_slice($sz, 0, 8)).' | staff tools '.json_encode($lwip[$ip] ?? []).' | '.(in_array($ip, $me, true) ? 'OUR SERVER' : (isset($staff[$ip]) ? 'SIGNED-IN STAFF on '.implode(',', array_keys($staff[$ip])) : (preg_match($bot, $ua) ? 'PROGRAM' : 'not signed in')))." | ".$all[$ip]['n'].' visits in all | opened (200): '.count($ok).' on '.json_encode($days).' | '.gmdate('m-d H:i', min(array_column($hs, 0))).' to '.gmdate('m-d H:i', max(array_column($hs, 0))).' | '.mb_substr(preg_replace('~\S+@\S+|https?://\S+~', '', $ua), 0, 130).' | '.json_encode(array_slice($pg, 0, 14), JSON_UNESCAPED_SLASHES)."\n"; }
echo "pages visitors: $i\n";
foreach ($seen ?? [] as $s) if (preg_match('~^(tmp/awstats(?:/ssl)?/awstats\d{6}[^ ]*\.txt) ~', $s, $m) && str_contains($m[1], $q['site']) && !str_contains($m[1], 'testweb')) try {
    $c = (string) ($uapi->invoke($cp, $u, 'Fileman', 'get_file_content', ['dir' => "/home/$u/".dirname($m[1]), 'file' => basename($m[1])])['content'] ?? ''); if (!preg_match('~BEGIN_SIDER \d+(.*?)END_SIDER~s', $c, $z)) { echo "$m[1]: no page list\n"; continue; } $o = [];
    foreach (explode("\n", trim($z[1])) as $x) { $w = explode(' ', $x); if (preg_match($q['pages'], rtrim(preg_replace('~^https?://[^/]+~', '', $w[0]), '/'))) { $k = preg_replace('~\d+~', '#', $w[0]); $o[$k] = ($o[$k] ?? 0) + (int) ($w[1] ?? 0); } } echo "monthly $m[1]: ".json_encode($o, JSON_UNESCAPED_SLASHES)."\n"; } catch (Throwable $e) { echo "$m[1]: not read\n"; }
echo "VISITS=done\n";
