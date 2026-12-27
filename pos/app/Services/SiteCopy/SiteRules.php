<?php

namespace App\Services\SiteCopy;

/**
 * May this website's prices be read? The answer comes from the website's own words: its robots.txt and its terms. When either says no, or its
 * terms can't be found or opened, the answer is no and nothing else on it is read.
 */
final class SiteRules
{
    private const AGENT = 'repairaccess';
    private const PLACES = ['/terms-and-conditions', '/terms-conditions', '/terms', '/terms-of-service', '/terms-of-use', '/policies/terms-of-service', '/legal'];
    // Any word about robots or collecting data, and any rule against copying or business use, counts as a no.
    private const NO = '/\b(scrap(?:e|es|er|ers|ing)|crawl(?:er|ers|ing)?|spiders?|robots?|bots?|data[\s-]?mining|text and data mining|harvest(?:ing)?|automat(?:ed|ic) (?:means|systems?|tools?|software|process(?:es)?|access|collection|devices?|methods?)|price comparison|competitors?)\b'
        .'|\b(?:may|must|shall|should|can|do|agree) ?not\b[^.]{0,160}\b(?:copy|copied|reproduc|republish|extract|download|distribut|exploit|duplicat|re-?use)'
        .'|\b(?:no part|nothing|none of)\b[^.]{0,160}\b(?:copied|reproduced|republished|distributed|re-?used|used)'
        .'|\bwithout\b[^.]{0,80}\b(?:permission|consent|approval)\b[^.]{0,160}\b(?:copy|copied|copying|reproduc|republish|distribut|use)'
        .'|\b(?:copy|copied|copying|reproduc\w*|republish\w*|distribut\w*|re-?us\w*)\b[^.]{0,160}\b(?:prohibited|forbidden|not (?:be )?(?:allowed|permitted)|without|unless)'
        .'|\bpersonal,? (?:and |or )?non[\s-]?commercial\b|\bnon[\s-]?commercial use\b|\b(?:own )?personal use only\b|\bdatabase rights?\b/iu';

    /** "https://www.Shop.example/prices" => "shop.example", or null when it is no website address. */
    public static function host(string $typed): ?string
    {
        $h = mb_strtolower(trim($typed));
        $h = preg_replace('#^https?://#', '', $h); $h = preg_replace('/^www\./', '', explode('/', explode('?', explode('#', $h)[0])[0])[0]);
        return strlen($h) <= 190 && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/D', $h) ? $h : null;
    }

    /** @return array{answer: 'yes'|'no'|'unsure'|'closed', rules: list<array{bool, string}>} */
    public static function ask(string $host): array
    {
        $s = SiteReader::begin(); $say = function (string $a) use (&$s) { return ['answer' => $a, 'rules' => $s['rules'] ?? []]; };
        $robots = SiteReader::open($host, '/robots.txt', $s);
        // Only "there is none" means no rules. Any other trouble means they could not be read.
        if ($robots === null && !in_array($s['code'] ?? 0, [404, 410], true)) return $say(($s['code'] ?? 0) ? 'unsure' : 'closed');
        $s['rules'] = $robots !== null && !preg_match('/<html|<!doctype/i', substr($robots, 0, 500)) ? self::parse($robots) : [];
        if (!self::allowed($s['rules'], '/')) return $say('no');
        $home = SiteReader::open($host, '/', $s);
        if ($home === null) return $say('closed');
        $links = [];
        if (preg_match_all('#<a\b[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', $home, $m, PREG_SET_ORDER)) foreach ($m as $a) {
            if (!preg_match('/terms|conditions|legal/i', $a[1].' '.strip_tags($a[2])) || preg_match('/privacy|cookie/i', $a[1])) continue;
            $p = parse_url(html_entity_decode($a[1]));
            if (!is_array($p) || (isset($p['host']) && preg_replace('/^www\./', '', strtolower($p['host'])) !== $host)) continue;
            $links[] = '/'.ltrim($p['path'] ?? '', '/');
        }
        $read = false; $links = array_diff(array_unique($links), ['/']);
        foreach (array_slice($links ?: self::PLACES, 0, $links ? 4 : 7) as $path) {
            if (!self::allowed($s['rules'], $path) || ($html = SiteReader::open($host, $path, $s)) === null) continue;
            $text = PageReader::clean(preg_replace('#<(script|style|noscript)\b.*?</\1>#is', ' ', $html), 300000);
            if (preg_match(self::NO, $text)) return $say('no');
            // A page that is really about terms, not a "page not found" that opened well.
            if (mb_strlen($text) > 400 && preg_match('/terms/i', $text) && preg_match('/\b(agree|liabilit|law|refund|return|warrant)/i', $text)) $read = true;
        }
        return $say($read ? 'yes' : 'unsure');
    }

    /** The rules for us in a robots.txt: those naming us, or else those for everyone. @return list<array{bool, string}> [may read, path] */
    public static function parse(string $txt): array
    {
        $groups = []; $names = []; $open = false;
        foreach (preg_split('/\r\n|\r|\n/', mb_substr($txt, 0, 200000)) as $l) {
            if (!preg_match('/^\s*(user-agent|allow|disallow)\s*:\s*([^#]*)/i', $l, $m)) continue;
            $v = trim($m[2]);
            if (strtolower($m[1]) === 'user-agent') { if (!$open) $names = []; $open = true; $names[] = strtolower($v); $groups[strtolower($v)] ??= []; continue; }
            $open = false;
            if ($v !== '') foreach ($names as $n) $groups[$n][] = [strtolower($m[1]) === 'allow', $v];
        }
        foreach ($groups as $n => $r) if ($n !== '*' && $n !== '' && str_starts_with(self::AGENT, $n)) return $r;
        return $groups['*'] ?? [];
    }

    public static function allowed(array $rules, string $path): bool
    {
        $best = -1; $ok = true;
        foreach ($rules as [$allow, $p]) {
            $re = '~^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($p, '~')).'~';
            if (@preg_match($re, $path) !== 1) continue;
            $n = strlen($p);
            if ($n > $best || ($n === $best && $allow)) { $best = $n; $ok = $allow; }
        }
        return $ok;
    }
}
