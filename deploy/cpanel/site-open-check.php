<?php
// Read-only: what a stranger gets at some pages of one site. Prints status, size, title and head tags; never the page's text.
// File: "domain" then paths, one a line. Usage: php site-open-check.php file
$in = array_values(array_filter(array_map('trim', file($argv[1])))); $d = array_shift($in);
foreach ($in as $p) {
    if (preg_match('~^/(migrate|clear|work|linkstorage)~', $p)) { echo "$p: not asked, it would run something\n"; continue; }
    $c = curl_init("https://$d$p"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'Mozilla/5.0 (site owner check)', CURLOPT_RESOLVE => ["$d:443:68.66.200.207"]]);
    $b = (string) curl_exec($c); $i = curl_getinfo($c); $e = fn ($re) => preg_match($re, $b, $m) ? trim(preg_replace('/\s+/', ' ', html_entity_decode($m[1]))) : '-';
    echo "$p: {$i['http_code']} ".strlen($b).' bytes'.($i['redirect_url'] ? ' -> '.strtok($i['redirect_url'], '?') : '').' | title: '.$e('/<title[^>]*>(.*?)<\/title>/si').' ('.substr_count(strtolower($b), '<title').') | description: '.$e('/<meta[^>]+name=["\']description["\'][^>]*content="([^"]*)"/si')
        .' | og: '.substr_count($b, 'property="og:').' | canonical: '.$e('/<link[^>]+rel="canonical"[^>]*href="([^"]*)"/si').' | h1: '.substr_count(strtolower($b), '<h1').' | tables: '.substr_count($b, '<table').' rows '.substr_count($b, '<tr')." | images ".substr_count($b, '<img').', without alt '.preg_match_all('/<img(?![^>]*\salt=)[^>]*>/si', $b)."\n";
    // Every picture on the page (own or from another site): list only the ones that do not open or are very heavy.
    if (in_array('--images', $argv, true) && $i['http_code'] === 200) { static $seen = [];
        preg_match_all('/(?:<img[^>]+src=|url\()["\']?\s*([^"\')>]+)/i', $b, $m); $mh = curl_multi_init(); $h = [];
        foreach (array_unique($m[1]) as $u) { $u = trim(html_entity_decode($u)); if (str_starts_with($u, '/') && !str_starts_with($u, '//')) $u = "https://$d$u"; if (!str_starts_with($u, 'http') || str_contains($u, 'fonts.googleapis') || isset($seen[$u]) || count($h) >= 90) continue; $seen[$u] = 1;
            $k = curl_init(str_replace(' ', '%20', $u)); curl_setopt_array($k, [CURLOPT_TIMEOUT => 12, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'Mozilla/5.0 (site owner check)', CURLOPT_RESOLVE => ["$d:443:68.66.200.207"]]); curl_multi_add_handle($mh, $k); $h[$u] = $k; }
        do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.3); } while ($run);
        foreach ($h as $u => $k) { $s = curl_getinfo($k, CURLINFO_RESPONSE_CODE); $z = (int) curl_getinfo($k, CURLINFO_SIZE_DOWNLOAD); $t = (string) curl_getinfo($k, CURLINFO_CONTENT_TYPE); if ($s !== 200 || !str_starts_with($t, 'image') || $z > 300000) echo "   $s $t ".round($z / 1024)." KB $u\n"; }
        echo '   pictures looked at: '.count($h)."\n"; }
}
