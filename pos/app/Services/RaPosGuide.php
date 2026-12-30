<?php

namespace App\Services;

use App\Models\User;
use App\Support\{RaRetailFeatureMap, RaShopFeatures};
use Illuminate\Support\Facades\Route;

/**
 * Finds any POS page, setting or connection from what a person types (owner, 29 Dec 2026: "take me to the repair booking
 * offers page" opened Repairs, and "Eva should know not only the pages but all the settings and connections").
 *  open()   "take me to ...": the page to go to, by its name;
 *  answer() "how do I ...": the closest pages, with what to do there from config/ra_pos_guide.php;
 *  spoken() the same list for Eva's calls: our own words only, nothing from the shop's records.
 * Everything comes from RaSearchIndex, so a person is only ever sent to a page their role and switches open.
 */
final class RaPosGuide
{
    private const SKIP = ['a', 'an', 'the', 'and', 'or', 'of', 'to', 'in', 'on', 'at', 'for', 'my', 'our', 'your', 'me', 'i', 'we', 'you', 'it', 'is', 'are', 'do', 'does', 'did', 'can', 'could', 'would', 'should', 'how', 'what', 'where',
        'why', 'when', 'who', 'which', 'with', 'this', 'that', 'these', 'from', 'into', 'have', 'has', 'please', 'thanks', 'help', 'need', 'want', 'hello', 'hi', 'eva', 'was', 'not', 'there', 'pos', 'page', 'screen', 'section', 'find', 'about', 'some', 'any', 'get',
        'make', 'go', 'take', 'show', 'see', 's', 't', 're', 'm', 'be', 'so', 'if', 'up', 'us', 'shop', 'am', 'im', 'just', 'now', 'here', 'tell', 'let', 'use', 'work', 'their', 'they', 'them', 'his', 'her', 'he', 'she', 'will', 'time', 'put', 'much', 'many', 'thank', 'as', 'by', 'but', 'only', 'more', 'new', 'then', 'by', 'don', 'doesn', 'isn', 'its'];

    private const PLEASE = '(?:please |hi |hey |hello |ok |okay |eva |can you |could you |will you |would you |i want to |i want you to |i need to |i would like to |i d like to |let s |just |now )*';
    /** Clear orders to go somewhere. */
    private const GO = 'take me (?:back )?(?:in |on )?to|bring me (?:back )?to|get me to|send me to|move me to|go (?:back )?(?:in )?to|goto|navigate (?:me )?to|open up|open|bring up|pull up|jump to|switch to';
    /** These also start ordinary questions, so only a page's own name counts. */
    private const LOOK = 'show me|show|where is|where s|where are|where can i find|where do i find|how do i get to|how do i open|how can i open|how do i find|find me|find|i can t find|i cannot find';

    /** The answer to "take me to ...", or null when this is not such a message. @return array{0: string, 1: ?string}|null text, address */
    public static function open(User $u, string $body): ?array
    {
        $t = self::flat($body);
        if (preg_match('/^'.self::PLEASE.'(?:take me|go|bring me|get me) (?:back )?home$/', $t)) return ['Opening Overview.', route('ra.pos', [], false)];
        if (!preg_match('/^'.self::PLEASE.'(?:('.self::GO.')|(?:'.self::LOOK.')) (.+)$/', $t, $m)) return null;
        $go = $m[1] !== '';
        $said = preg_replace('/ (?:for me|please|now|in the pos|on the pos|thanks|thank you)$/', '', $m[2]);
        $page = (bool) preg_match('/ (?:page|screen|section|tab|settings?)$/', $said);
        $want = self::name($said);
        if (!$want || count($want) > 9) return null;
        $all = self::pages($u);
        if (in_array($want, [['home'], ['start'], ['overview'], ['main']], true)) return ['Opening Overview.', route('ra.pos', [], false)];
        [$best, $rest] = self::closest($all, ...self::ways($said));
        $full = $best && $best[0] >= 0.99;
        // "Show me sales today" is a question about figures; "show me the gift cards page" is not.
        if (!$go && !$page && !($full && count($want) > 1)) return null;
        if (!$full && ($no = self::closed($u, $all, $want, max($best[0] ?? 0, 0.8)))) return [$no, null];
        $lead = $best ? $best[0] - ($rest[0][0] ?? 0) : 0;
        if ($best && ($full || ($best[0] >= 0.72 && $lead >= 0.12) || ($best[0] >= 0.62 && $lead >= 0.25))) return ['Opening '.$best[1]['label'].'.', $best[1]['path']];
        if ($no = self::closed($u, $all, $want, $best[0] ?? 0)) return [$no, null];
        $show = array_filter([$best, ...$rest], fn ($x) => $x && $x[0] >= 0.4);
        if ($show) return ["Which one do you mean?\n".implode("\n", array_map(fn ($x) => $x[1]['label'].': '.$x[1]['path'], array_slice($show, 0, 3))), null];
        return $go && $page ? ["I can't find a page called that. Type \"all pages\" to see every page you can open.", null] : null;
    }

    /** The closest one to three for any other question, each with what to do there. Null when nothing really fits. */
    public static function answer(User $u, string $body): ?string
    {
        $said = self::words($body);
        if (!$said) return null;
        if ($c = self::connection($u, $body)) return $c;
        $all = self::pages($u);
        $rare = [];
        foreach ($all as $p) foreach (array_unique([...$p['name'], ...$p['words']]) as $w) $rare[$w] = ($rare[$w] ?? 0) + 1;
        $weight = fn (string $w) => log(1 + count($all) / (1 + ($rare[$w] ?? 0)));
        $most = array_sum(array_map($weight, $said)) ?: 1;
        $found = [];
        foreach ($all as $p) {
            $score = $hit = 0;
            foreach ($said as $w) {
                $in = in_array($w, $p['name'], true) ? 1.5 : (in_array($w, $p['words'], true) ? 1 : 0);
                if ($in) { $score += $in * $weight($w); $hit += $weight($w); }
            }
            $score += 1.5 * 2 * count(array_intersect($said, $p['name'])) / (count($said) + max(1, count($p['name']))) - 0.004 * count($p['words']);
            // At least half of what they said, counted by how telling each word is, or it is a guess.
            if ($hit / $most >= 0.5) $found[] = [$score + ($p['how'] ? 0.4 : 0) - 0.02 * count($p['name']), $p];
        }
        if (!$found) return null;
        usort($found, fn ($a, $b) => $b[0] <=> $a[0]);
        $one = [];
        foreach ($found as $f) if ($f[0] >= $found[0][0] * 0.8) $one[$f[1]['path']] ??= $f; // Tax settings and VAT settings are one page
        $show = array_slice(array_values($one), 0, 3);
        $top = $show[0][1]['how'];
        return ($top ? $top."\n" : (count($show) > 1 ? "These pages should help:\n" : "This page should help:\n"))
            .implode("\n", array_map(fn ($f) => $f[1]['label'].': '.$f[1]['path'], $show));
    }

    /** What to do on the page whose other name is in the message, such as "collect and return". */
    public static function setting(User $u, string $body): ?string
    {
        $said = self::name($body);
        foreach (self::pages($u) as $p) foreach ($p['also'] as $n) if ($p['how'] && count($n) > 1 && !array_diff($n, $said)) return $p['how']."\n".$p['label'].': '.$p['path'];
        return null;
    }

    /** "Is Xero connected?", "connect Klaviyo": what the POS can link with today, and where. */
    private static function connection(User $u, string $body): ?string
    {
        $t = ' '.self::flat($body).' ';
        if (!in_array($u->ra_role, ['owner', 'manager'], true) || !preg_match('/ (connect\w*|link|linked|integrat\w*|hook|sync\w*|work with|works with|set ?up) /', $t)) return null;
        foreach (self::apps($u) as $a) {
            // "Meta and TikTok research" is asked for by its whole name; "Royal Mail Click & Drop" also as Royal Mail.
            $n = self::flat($a['name']);
            $short = preg_replace('/ (click drop|business|sms|and sheets|zapier make|terminal)$/', '', $n);
            if (!str_contains($t, " $n ") && !str_contains($t, " $short ")) continue;
            if ($a['state'] === 'hold') return $a['name'].' is on hold for now, so it can\'t be connected yet.';
            if ($a['state'] !== 'ready') return $a['name'].' is coming soon. It can\'t be connected yet.';
            $how = null;
            foreach (self::pages($u) as $p) if ($a['path'] && $p['path'] === $a['path']) $how = $p;
            if ($how) return trim(($how['how'] ?? $a['note']).' That page also shows whether it is connected now.')."\n".$how['label'].': '.$how['path'];
            return $u->ra_role === 'owner' && $a['path'] ? $a['note']."\n".$a['name'].': '.$a['path'] : $a['name'].' is available. The shop owner sets it up.';
        }
        return null;
    }

    /** Settings and connections for Eva's calls, page by page, for this person. */
    public static function spoken(User $u): string
    {
        $out = array_filter(array_map(fn ($p) => $p['how'] ? '- '.$p['label'].': '.$p['how'] : null, self::pages($u)));
        sort($out);
        $soon = $u->ra_role === 'owner' ? array_column(array_filter(self::apps($u), fn ($a) => $a['state'] !== 'ready'), 'name') : [];
        return ($out ? "\n\n# Settings and connections, and the page each one is on\nUse these to answer how to set something up, and to open the right page. Keys, passwords and sign-ins to other companies are always typed by the person.\n".implode("\n", $out) : '')
            .($soon ? "\n- Not ready to connect yet: ".implode(', ', $soon).'. Say it is not available yet and never promise a date.' : '');
    }

    /** Every page this person can open: name, address, words and what is there. The same address is kept once under each name. */
    public static function pages(User $u): array
    {
        $how = [];
        foreach ((array) config('ra_pos_guide') as $route => $g) if (Route::has($route) && !RaAppWeb::webOnly($g[1]) && !(RaAppWeb::noEva() && preg_match('/\bEva\b/', $g[1]))) $how[route($route, [], false)] = $g + [2 => []];
        $out = [];
        $add = function (string $label, string $url, string $words) use (&$out, $how) {
            $q = parse_url($url, PHP_URL_QUERY); $f = parse_url($url, PHP_URL_FRAGMENT);
            $bare = (string) parse_url($url, PHP_URL_PATH);
            $path = $bare.($q ? "?$q" : '').($f ? "#$f" : '');
            $key = implode(' ', self::name($label)).'|'.$path;
            $h = $q || $f ? null : ($how[$bare] ?? null);
            $out[$key] ??= ['label' => $label, 'path' => $path, 'name' => self::name($label), 'words' => [], 'how' => $h[1] ?? null, 'also' => array_map(self::name(...), $h[2] ?? [])];
            $out[$key]['words'] = array_values(array_unique([...$out[$key]['words'], ...self::words($words.' '.($h[0] ?? ''))]));
        };
        $features = route('ra.features.shop', [], false);
        foreach (RaSearchIndex::for($u) as $i) {
            $plugin = str_starts_with($i['where'], 'Plugin,') || str_starts_with($i['where'], 'App,');
            // A switch on the Plugins page is not a page of its own. An app that works has one.
            if ($i['where'] === 'Help guide' || ($plugin && parse_url($i['url'], PHP_URL_PATH) === $features)) continue;
            $add($i['label'], $i['url'], $i['words']);
        }
        foreach (RaSupportAnswers::pages($u) as [$route, $label, $words]) $add($label, route($route, [], false), $words);
        return array_values($out);
    }

    private static function apps(User $u): array
    {
        $out = [];
        foreach (\App\Support\RaIntegrationsDirectory::groups((int) $u->ra_shop_id) as $list) foreach ($list as $a)
            $out[] = ['name' => $a['name'], 'state' => $a['state'], 'note' => $a['note'], 'path' => $a['url'] ? parse_url($a['url'], PHP_URL_PATH) : null];
        return $out;
    }

    /** A real page this person can't open: say why instead of opening something else. */
    private static function closed(User $u, array $open, array $want, float $best): ?string
    {
        $have = array_flip(array_column($open, 'path'));
        $all = [];
        foreach (RaSearchIndex::named() as $route => [$label, $roles]) if (Route::has($route) && !isset($have[$p = route($route, [], false)])) $all[] = ['label' => $label, 'path' => $p, 'name' => self::name($label), 'roles' => $roles];
        [$x] = self::closest($all, $want);
        if (!$x || $x[0] < 0.8 || $x[0] <= $best) return null;
        // Switched off here, but a page much like it is open: that one is the better answer.
        if ($best >= 0.72 && in_array($u->ra_role, $x[1]['roles'], true)) return null;
        if (!in_array($u->ra_role, $x[1]['roles'], true)) return $x[1]['label'].' is only for '.(in_array('manager', $x[1]['roles'], true) ? 'the owner or a manager.' : 'the shop owner.');
        $f = RaRetailFeatureMap::key($x[1]['path']);
        return $x[1]['label'].' is not switched on for this shop.'.($f && !RaShopFeatures::allows((int) $u->ra_shop_id, $f) ? ' The owner can look for it in Plugins.' : '');
    }

    /**
     * What they said, and other ways shops say the same: "the till" is Checkout and "card machine" is Card terminals. The page
     * may also be meant without the word settings or list. @return list<list<string>>
     */
    private static function ways(string $said): array
    {
        $t = ' '.self::flat($said).' ';
        $out = [self::name($t)];
        foreach ((array) config('ra_search.terms', []) as $line) foreach ($line as $a) if (str_contains($t, " $a ")) foreach ($line as $b) if ($a !== $b) $out[] = self::name(str_replace(" $a ", " $b ", $t));
        foreach ($out as $w) if (count($w) > 1 && array_intersect($w, ['setting', 'list'])) $out[] = array_values(array_diff($w, ['setting', 'list']));
        return array_values(array_unique(array_filter($out), SORT_REGULAR));
    }

    /** @return array{0: ?array, 1: list<array>} the best match and the next ones, each [score 0 to 1, page]. The first way is what they really said. */
    private static function closest(array $pages, array $want, array ...$others): array
    {
        $by = [];
        foreach ([$want, ...$others] as $n => $said) foreach ($pages as $p) foreach ([$p['name'], ...($p['also'] ?? [])] as $name) {
            if (!$name) continue;
            $left = $name; $hit = 0;
            foreach ($said as $w) foreach ($left as $k => $x) if ($w === $x || self::near($w, $x)) { $hit += $w === $x ? 1 : 0.95; unset($left[$k]); break; }
            $s = 2 * $hit / (count($said) + count($name)) * ($n ? 0.9 : 1);
            if ($s > 0 && $s > ($by[$p['path']][0] ?? 0)) $by[$p['path']] = [$s, $p];
        }
        usort($by, fn ($a, $b) => $b[0] <=> $a[0]);
        return [$by[0] ?? null, array_slice($by, 1)];
    }

    /** One slip of the finger in a longer word. */
    private static function near(string $a, string $b): bool
    {
        return strlen($a) > 4 && strlen($b) > 4 && $a[0] === $b[0] && levenshtein($a, $b) <= (min(strlen($a), strlen($b)) > 7 ? 2 : 1);
    }

    private static function flat(string $t): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($t)) ?? '');
    }

    private static function one(string $w): string
    {
        if ($w === 'booking' || $w === 'bookings') return 'book';
        return strlen($w) > 3 && str_ends_with($w, 's') && !str_ends_with($w, 'ss') ? (str_ends_with($w, 'ies') && strlen($w) > 5 ? substr($w, 0, -3).'y' : substr($w, 0, -1)) : $w;
    }

    /** The words of a page's name: "Repair booking offers" and "the repair bookings offer page" are the same. */
    private static function name(string $t): array
    {
        $w = array_map(self::one(...), array_diff(explode(' ', self::flat($t)), ['the', 'a', 'an', 'my', 'our', 'your', 'and', 'of', 'for', 'page', 'screen', 'section', 'tab', 'to', 'in', 'on', 'eva', 'please', '']));
        return array_values(array_unique($w));
    }

    /** @return string[] the words of a question that say what it is about */
    private static function words(string $t): array
    {
        return array_values(array_unique(array_map(self::one(...), array_diff(explode(' ', self::flat($t)), self::SKIP, ['']))));
    }
}
