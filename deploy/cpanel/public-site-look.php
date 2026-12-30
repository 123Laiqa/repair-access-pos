<?php
// Read-only: is one of our own domains ready to show our public website, and what is there now? Usage: public-site-look.php <pos folder> <domain>
[$_, $dir, $d] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $f = $cp->findDomain($d); echo 'accounts holding it: '.count($f)."\n"; if (count($f) !== 1) exit;
$x = $f[0]; echo 'main domain '.$x['main_domain'].'; folder '.($x['docroot'] ?? $x['dir'] ?? '?').'; suspended '.($x['suspended'] ? 'yes' : 'no').'; keys '.implode(',', array_keys($x))."\n";
$root = 'public_html'; $files = $cp->listFiles($x['user'], $root); echo "in $root: ".json_encode($files, JSON_UNESCAPED_SLASHES)."\n";
foreach ($cp->subdomains($x['user']) as $s) echo 'sub '.json_encode($s, JSON_UNESCAPED_SLASHES)."\n";
$names = array_map(fn ($i) => is_array($i) ? ($i['file'] ?? $i['name'] ?? '') : (string) $i, $files ?? []);
foreach (['.htaccess', 'index.html', 'index.php', 'index.htm', 'default.html'] as $n) { $c = null; try { $c = $cp->readFile($x['user'], $root, $n); } catch (Throwable) {} if ($c !== null && $c !== '') echo "--- $n (".strlen($c)." bytes)\n".preg_replace('/\s+/', ' ', mb_substr($n === '.htaccess' ? $c : strip_tags($c), 0, 700))."\n"; }
$ip = gethostbynamel($d); $w = gethostbynamel("www.$d"); echo 'address '.implode(',', $ip ?: ['none']).'; www '.implode(',', $w ?: ['none'])."\n";
foreach (["http://$d/", "https://$d/", "https://www.$d/", 'https://phonelabsburnley.co.uk/', 'https://phonelabsburnley.co.uk/contact.html'] as $u) {
    $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 12, CURLOPT_HEADER => 1, CURLOPT_CERTINFO => 1]); $b = curl_exec($c);
    preg_match('~<title>(.*?)</title>~is', (string) $b, $t); preg_match('~^location: (.*)$~im', (string) $b, $l); echo "$u ".curl_getinfo($c, CURLINFO_HTTP_CODE).' '.trim($t[1] ?? '').' '.trim($l[1] ?? '').' '.curl_error($c).' cert until '.(curl_getinfo($c, CURLINFO_CERTINFO)[0]['Expire date'] ?? '-')."\n";
}
foreach (['RA_SALES_SITE_DIR', 'RA_PUBLIC_SITE_HOST'] as $k) {} echo 'POS says the public site is: '.json_encode([config('ra_portals.public_site_host'), config('ra_trial.sales_site_dir')], JSON_UNESCAPED_SLASHES)."\n";
