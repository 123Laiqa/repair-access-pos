<?php

namespace App\Services\SiteCopy;

use App\Services\Platform\RaWebhooks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Opens the shop's own old website a few seconds at a time and keeps what it finds. Only that one address is ever opened, and nothing is sent to it. */
final class SiteReader
{
    private const MAX_BYTES = 4_000_000;

    public static function begin(): array
    {
        return ['stage' => 'home', 'page' => 1, 'opened' => 0, 'queue' => [], 'seen' => [], 'items' => [], 'details' => [], 'how' => 'pages'];
    }

    public static function step(object $copy): string
    {
        $s = json_decode($copy->state, true); $end = microtime(true) + (int) config('ra_site_copy.step_seconds'); $status = 'reading';
        do {
            self::one($copy->host, $s);
            if ($s['stage'] === 'end') $status = $s['opened'] ? 'read' : 'failed';
        } while ($status === 'reading' && microtime(true) < $end);
        if ($status !== 'reading') { $s['queue'] = []; $s['seen'] = []; $s['items'] = array_values($s['items']); }
        // Only the newest reading is written, so a second tab can't bring back an older one.
        DB::table('ra_site_copies')->where('id', $copy->id)->where('status', 'reading')->where('updated_at', $copy->updated_at)->update(['state' => json_encode($s, JSON_INVALID_UTF8_SUBSTITUTE), 'status' => $status, 'updated_at' => now()]);
        return $status;
    }

    /** Reads a whole website into memory and saves nothing. For support's own check. */
    public static function all(string $host, int $seconds, ?array $rules = null): array
    {
        $s = self::begin(); if ($rules !== null) { $s['rules'] = $rules; $s['slow'] = !app()->runningUnitTests(); } $end = microtime(true) + $seconds;
        while ($s['stage'] !== 'end' && microtime(true) < $end) self::one($host, $s);
        $s['items'] = array_values($s['items']);
        return $s;
    }

    private static function one(string $host, array &$s): void
    {
        $full = fn () => $s['opened'] >= (int) config('ra_site_copy.max_pages') || count($s['items']) >= (int) config('ra_site_copy.max_items');
        if ($full()) { $s['stage'] = 'end'; $s['cut'] = true; return; }
        switch ($s['stage']) {
            case 'home':
                $b = self::get($host, '/', $s); $s['stage'] = $b === null ? 'end' : 'woo'; if ($b !== null) self::take($host, $b, $s); return;
            case 'woo': case 'woo_kinds':
                $r = json_decode((string) self::get($host, '/wp-json/wc/store/v1/products?per_page=100&page='.$s['page'].($s['stage'] === 'woo_kinds' ? '&type=variation' : ''), $s), true);
                $good = is_array($r) && array_is_list($r) && $r; if ($good) { self::add($s, PageReader::woo($r)); $s['how'] = 'shop'; }
                if ($good && count($r) === 100) $s['page']++; else { $s['stage'] = $s['stage'] === 'woo' ? ($s['how'] === 'shop' ? 'woo_kinds' : 'shopify') : 'map'; $s['page'] = 1; } return;
            case 'shopify':
                $r = json_decode((string) self::get($host, '/products.json?limit=250&page='.$s['page'], $s), true)['products'] ?? null;
                if (is_array($r) && $r) { self::add($s, PageReader::shopify($r)); $s['how'] = 'shop'; }
                if (is_array($r) && count($r) === 250) $s['page']++; else { $s['stage'] = 'map'; $s['page'] = 1; } return;
            case 'map':
                foreach (['/sitemap.xml', '/wp-sitemap.xml'] as $m) if ($x = self::get($host, $m, $s)) { self::map($host, $x, $s); break; }
                $s['stage'] = 'pages'; return;
            case 'pages':
                usort($s['queue'], fn ($a, $b) => self::worth($b) <=> self::worth($a));
                $u = array_shift($s['queue']); if ($u === null) { $s['stage'] = 'end'; return; }
                $b = self::get($host, $u, $s); if ($b !== null) str_contains(substr($b, 0, 400), '<sitemapindex') || str_contains(substr($b, 0, 400), '<urlset') ? self::map($host, $b, $s) : self::take($host, $b, $s);
                return;
        }
        $s['stage'] = 'end';
    }

    /** Price pages first. When the shop part gave its list already, only pages about repairs, selling, delivery and contact are worth opening. */
    private static function worth(string $u): int
    {
        return (preg_match('/sitemap/i', $u) ? 9 : 0) + (preg_match('/contact|deliver|shipping|payment|price/i', $u) ? 6 : 0) + (preg_match('/repair|sell|trade-?in|buy-?back|screen|battery/i', $u) ? 4 : 0) + (preg_match('/iphone|ipad|samsung|galaxy|pixel|product/i', $u) ? 2 : 0) - (preg_match('/blog|news|tag|author|privacy|terms/i', $u) ? 5 : 0);
    }

    private static function take(string $host, string $html, array &$s): void
    {
        $p = PageReader::page($html); self::add($s, $p['items']);
        foreach ($p['details'] as $k => $v) $s['details'][$k] = is_array($v) && isset($s['details'][$k]) && $k !== 'hours' ? $s['details'][$k] + $v : ($s['details'][$k] ?? $v);
        foreach ($p['links'] as $l) self::queue($host, $l, $s);
    }

    private static function map(string $host, string $xml, array &$s): void
    {
        preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]\s]+)#i', $xml, $m);
        foreach (array_slice($m[1], 0, 2000) as $u) self::queue($host, html_entity_decode($u, ENT_XML1), $s);
    }

    private static function queue(string $host, string $url, array &$s): void
    {
        $p = parse_url($url); if (!is_array($p) || count($s['queue']) > 1500) return;
        if (isset($p['scheme']) && !in_array(strtolower($p['scheme']), ['http', 'https'], true) || isset($p['host']) && self::bare($p['host']) !== self::bare($host)) return;
        $path = '/'.ltrim($p['path'] ?? '', '/'); if (!isset($p['host']) && !str_starts_with($url, '/')) return;
        // Never a link that could do something: baskets, accounts, sign-out, or anything with a query.
        if (isset($p['query']) || preg_match('#/(cart|basket|checkout|my-account|account|log(in|out)|wp-admin|wp-login|feed|add-to-cart)#i', $path) || preg_match('/\.(jpe?g|png|gif|webp|svg|pdf|zip|css|js|mp4|ico)$/i', $path) || strlen($path) > 300) return;
        if ($s['how'] === 'shop' && preg_match('#/products?/#i', $path)) return;
        $path = rtrim($path, '/') ?: '/'; if ($path === '/' || isset($s['seen'][$path])) return;
        $s['seen'][$path] = 1; $s['queue'][] = $path;
    }

    private static function add(array &$s, array $items): void
    {
        foreach ($items as $i) $s['items'][md5(mb_strtolower($i['name'])."\0".$i['price'])] ??= $i;
        $s['items'] = array_slice($s['items'], 0, (int) config('ra_site_copy.max_items'), true);
    }

    private static function bare(string $h): string
    {
        return preg_replace('/^www\./', '', strtolower($h));
    }

    /** One page, by the same safe way in. $s['code'] is what the website answered, 0 for nothing. */
    public static function open(string $host, string $path, array &$s): ?string
    {
        return self::get($host, $path, $s);
    }

    /** A page of this website, or null. Follows it to and from www. only, and only while the address is a public one. */
    private static function get(string $host, string $path, array &$s): ?string
    {
        $url = 'https://'.($s['www'] ?? $host).$path; $s['opened'] ??= 0; $s['code'] = 0;
        // Somebody else's website: only what its robots.txt lets us read, and one page a second.
        if (isset($s['rules']) && !SiteRules::allowed($s['rules'], $path)) return null;
        if (!empty($s['slow'])) sleep(1);
        for ($i = 0; $i < 4; $i++) {
            $h = strtolower((string) parse_url($url, PHP_URL_HOST)); if (self::bare($h) !== self::bare($host) || parse_url($url, PHP_URL_PORT)) return null;
            $ips = RaWebhooks::publicIps($h); if (!$ips) { if ($h === $host && in_array($path, ['/', '/robots.txt'], true) && $i === 0) { $url = "https://www.$host$path"; continue; } return null; }
            try {
                $r = Http::timeout(12)->connectTimeout(5)->withHeaders(['User-Agent' => 'RepairAccess-SiteCopy/1'])->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["$h:443:{$ips[0]}"]],
                    'progress' => function ($total, $got) { if ($got > self::MAX_BYTES) throw new \RuntimeException('Page too large.'); }])->get($url);
            } catch (\Throwable) { return null; }
            $s['code'] = $r->status();
            if ($r->redirect() && ($to = $r->header('Location'))) {
                $url = str_starts_with($to, '/') && !str_starts_with($to, '//') ? "https://$h$to" : preg_replace('#^http://#i', 'https://', $to);
                if (isset($s['rules']) && !SiteRules::allowed($s['rules'], parse_url($url, PHP_URL_PATH) ?: '/')) return null;
                continue;
            }
            if (!$r->successful() || strlen($r->body()) > self::MAX_BYTES) return null;
            $s['opened']++; if ($h !== $host) $s['www'] = $h;
            return $r->body();
        }
        return null;
    }
}
