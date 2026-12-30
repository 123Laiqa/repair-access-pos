<?php
// Puts a copy of our public website on another of our own domains. The website it copies, the POS, CRM and Super Admin stay as they are.
// The legal pages and company details are taken from the live POS pages, so they are never typed here. Stops if the domain already shows something we did not put there.
// Usage: public-site-copy.php build <site folder> <out folder> <new domain> <pos host> <admin host>   |   put <pos folder> <built folder> <new domain>
$mode = $argv[1] ?? '';
const PAGES = ['404.html', 'about.html', 'contact.html', 'demo.html', 'features.html', 'home.css', 'home.js', 'index.html', 'multi-branch.html', 'phone-stores.html', 'pricing.html', 'privacy.html', 'repair-shops.html', 'robots.txt',
    'sitemap.xml', 'switching.html', 'terms.html', 'trade-suppliers.html', 'websites.html', '.htaccess', 'assets/site.css', 'assets/icon.svg'];
const MARK = '# Copy of our public website, made by public-site-copy.php';
$stop = function (string $why) { echo "STOPPED: $why\n"; exit(1); };
if ($mode === 'build') {
    [, , $from, $out, $new, $pos, $admin] = $argv; $old = 'phonelabsburnley.co.uk';
    @mkdir("$out/assets", 0755, true);
    $get = function (string $u) use ($stop) { $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 20]); $b = (string) curl_exec($c); if (curl_getinfo($c, CURLINFO_HTTP_CODE) !== 200) $stop("$u did not open"); return $b; };
    $own = fn (string $s) => preg_replace(['~https://'.preg_quote($pos, '~').'/(privacy|terms)(?=["#])~', '~https://(?:www\.)?'.preg_quote($old, '~').'(?=[/"\'<\s])~'], ['/$1.html', 'https://'.$new], $s);
    $legal = []; $company = '';
    foreach (['privacy', 'terms'] as $p) {
        $h = $get("https://$pos/$p");
        if (!preg_match('~<div class="card legal">(.*?)</div></div></section>\s*</main>~s', $h, $m) || !preg_match('~<main>\s*(<style>.*?</style>)~s', $h, $st) || !preg_match('~<div class="eyebrow">(.*?)</div>\s*<h1>(.*?)</h1>\s*<p class="lead">(.*?)</p>~s', $h, $top)) $stop("$p page not recognised");
        if (!preg_match('~<div class="co" id="company-details">\s*<dl>.*?</dl>\s*</div>~s', $m[1], $co) || str_contains($co[0], 'class="ph"')) $stop('company details are not all filled in');
        $company = $co[0];
        $legal[$p] = ['<main id="main">'."\n".$st[1]."\n".'<style>.legal ul,.legal ol{list-style:revert}.legal li{padding:3px 0}.legal li:before{content:none}.legal ol.toc{columns:2}.legal p,.legal li{font-size:16px}</style>'
            ."\n<header class=\"hero small\"><div class=\"wrap\"><div class=\"hero-copy\"><div class=\"eyebrow\">$top[1]</div><h1>$top[2]</h1><p class=\"lead\">$top[3]</p></div></div></header>\n<section><div class=\"wrap\"><div class=\"card legal\">".$m[1]."</div></div></section>\n</main>"];
    }
    $email = preg_match('~mailto:([^"]+)"~', $company, $e) ? $e[1] : $stop('no contact email');
    preg_match('~<dt>Company</dt><dd>(.*?)</dd>~', $company, $cn); preg_match('~<dt>Registered address</dt><dd>(.*?)</dd>~', $company, $ca);
    foreach (PAGES as $f) {
        $s = @file_get_contents("$from/$f"); if ($s === false || $s === '') $stop("$f is missing");
        if (isset($legal[$k = basename($f, '.html')])) $s = preg_replace_callback('~<main.*?</main>~s', fn () => $legal[$k][0], $s, 1, $n) ?? $s;
        if (in_array($f, ['contact.html', 'demo.html'], true)) {
            $s = str_replace('<p>Our email and phone number will be listed here.</p>', "<p>Email <a href=\"mailto:$email\">$email</a></p><p>Repair Access is run by {$cn[1]}, {$ca[1]}.</p>", $s, $n);
            if ($n !== 1) $stop("$f: contact details not recognised");
        }
        if ($f === 'demo.html') $s = str_replace('Email or call us with a time that suits you.', 'Email us with a time that suits you.', $s);
        if ($f === '.htaccess') $s = str_replace("RewriteCond %{HTTPS} !=on\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]\n", "RewriteRule ^\\.well-known/ - [L]\nRewriteCond %{HTTPS} !=on [OR]\nRewriteCond %{HTTP_HOST} ^www\\. [NC]\nRewriteRule ^ https://$new%{REQUEST_URI} [L,R=301]\n"
            ."RewriteRule ^admin(/.*)?$ https://$admin/admin$1 [R=302,L]\nRewriteRule ^((login|logout|register|pending|welcome|forgot-password|reset-password|start-trial|close-or-reopen|pos|account)(/.*)?)$ https://$pos/$1 [R=302,L]\nRewriteRule ^(features|pricing|demo|contact|about|privacy|terms)/?$ /$1.html [R=301,L]\n", MARK."\n".$s, $n);
        if ($f === '.htaccess' && $n !== 1) $stop('.htaccess not recognised');
        $s = $own($s);
        if (preg_match('~\[Company legal name\]|\[Registered address\]|awaiting approval|will be listed here~', $s)) $stop("$f still has a gap in it");
        file_put_contents("$out/$f", $s);
    }
    $left = []; foreach (PAGES as $f) if (preg_match_all('~https?://[a-z0-9.-]*'.preg_quote($old, '~').'[^"\'\s<\\\\]*~', file_get_contents("$out/$f"), $m)) foreach ($m[0] as $u) $left[$u] = ($left[$u] ?? 0) + 1;
    echo 'pages built: '.count(PAGES)."\nold domain still used, for the systems that stay there: ".json_encode($left, JSON_UNESCAPED_SLASHES)."\nBUILD=ok\n"; exit;
}
if ($mode !== 'put') $stop('usage');
[, , $dir, $in, $new] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $f = $cp->findDomain($new);
if (count($f) !== 1 || $f[0]['suspended'] || $f[0]['main_domain'] !== $new || !str_ends_with($f[0]['docroot'], '/public_html')) $stop('the hosting account is not the one expected');
$u = $f[0]['user']; $there = array_diff($cp->listFiles($u, 'public_html') ?? [], ['.well-known', 'cgi-bin']);
if ($there && !str_contains((string) $cp->readFile($u, 'public_html', '.htaccess'), MARK)) $stop('something else is already on that website: '.implode(', ', array_slice($there, 0, 12)));
$cp->ensureDir($u, 'public_html/assets');
foreach ([...array_diff(PAGES, ['.htaccess', 'index.html']), '.htaccess', 'index.html'] as $p) {
    $sub = dirname($p) === '.' ? 'public_html' : 'public_html/'.dirname($p); $want = file_get_contents("$in/$p");
    $cp->writeFile($u, $sub, basename($p), $want);
    if (rtrim((string) $cp->readFile($u, $sub, basename($p))) !== rtrim($want)) $stop("$p did not save as sent");
}
echo 'saved and read back: '.count(PAGES)."\n";
$bad = 0;
foreach (['' => 200, 'contact.html' => 200, 'privacy.html' => 200, 'terms.html' => 200, 'pricing.html' => 200, 'demo.html' => 200, 'features.html' => 200, 'about.html' => 200, 'websites.html' => 200, 'home.js' => 200, 'home.css' => 200, 'assets/site.css' => 200, 'sitemap.xml' => 200, 'robots.txt' => 200,
    'login' => 302, 'start-trial' => 302, 'admin' => 302, 'privacy' => 301, 'no-such-page' => 404] as $p => $code) {
    $c = curl_init("https://$new/$p"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 12]); $b = (string) curl_exec($c); $got = curl_getinfo($c, CURLINFO_HTTP_CODE); if ($got !== $code) $bad++;
    echo str_pad("/$p", 18)." $got ".(curl_getinfo($c, CURLINFO_REDIRECT_URL) ?: strlen($b).' bytes').($got === $code ? '' : "  <<< expected $code")."\n";
}
foreach (["http://$new/", "https://www.$new/"] as $a) { $c = curl_init($a); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 12]); curl_exec($c); echo "$a ".curl_getinfo($c, CURLINFO_HTTP_CODE).' '.curl_getinfo($c, CURLINFO_REDIRECT_URL)."\n"; if (curl_getinfo($c, CURLINFO_REDIRECT_URL) !== "https://$new/") $bad++; }
echo 'mail records: '.json_encode(array_map(fn ($r) => $r['target'] ?? '', dns_get_record($new, DNS_MX) ?: [])).'; mailboxes there: '.count($cp->mailboxes($u, $new))."\n".($bad ? "PUBLICSITE=problem\n" : "PUBLICSITE=ok\n");
