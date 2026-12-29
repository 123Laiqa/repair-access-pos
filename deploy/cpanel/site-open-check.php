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
    if (in_array('--images', $argv, true) && $p === '/') foreach (array_unique(array_merge(...array_values(array_slice((function ($b) { preg_match_all('/<(?:img|script|link)[^>]+(?:src|href)="([^"]+)"/i', $b, $m); return $m; })($b), 1)))) as $u) {
        $u = html_entity_decode($u); if (str_starts_with($u, '/') && !str_starts_with($u, '//')) $u = "https://$d$u"; if (!str_starts_with($u, "https://$d/") && !str_starts_with($u, "http")) continue;
        if (!str_contains($u, $d)) { echo "   other site: ".substr($u, 0, 110)."\n"; continue; }
        $k = curl_init(str_replace(' ', '%20', $u)); curl_setopt_array($k, [CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 6, CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 (site owner check)', CURLOPT_RESOLVE => ["$d:443:68.66.200.207"]]); curl_exec($k); $s = curl_getinfo($k, CURLINFO_RESPONSE_CODE); $z = (int) curl_getinfo($k, CURLINFO_CONTENT_LENGTH_DOWNLOAD); if ($s !== 200 || $z > 400000) echo "   $s ".round($z / 1024)." KB $u\n";
    }
}
