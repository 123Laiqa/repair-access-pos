<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\{DB, Schema};

/**
 * The phone pages and customer papers in another language. The English on the page is looked up in resources/words/<language>.txt, one
 * "English = other" a line: # stands for a number and {} for anything else. Text that isn't in the list stays English, and nothing
 * saved is ever changed. public/js/ra-words.js does the same in the browser.
 */
final class Words
{
    public const LIST = ['es' => 'Español'];
    private const NUM = '#?£?\d[\d,]*(?:\.\d+)?%?';
    private const DAY = '(?:(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]* )?\d{1,2} (?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*(?: \d{2,4})?(?:,? \d{1,2}:\d{2})?';
    private const MONTHS = ['es' => ['Mon' => 'lun', 'Tue' => 'mar', 'Wed' => 'mié', 'Thu' => 'jue', 'Fri' => 'vie', 'Sat' => 'sáb', 'Sun' => 'dom', 'Jan' => 'ene', 'Feb' => 'feb', 'Mar' => 'mar', 'Apr' => 'abr', 'May' => 'may', 'Jun' => 'jun', 'Jul' => 'jul', 'Aug' => 'ago', 'Sep' => 'sep', 'Oct' => 'oct', 'Nov' => 'nov', 'Dec' => 'dic']];
    private static array $words = [];

    public static function on(): bool
    {
        return PhoneRules::on() && Schema::hasTable('ra_screen_languages');
    }

    /** The language this person chose, or null for English. */
    public static function mine(?object $u): ?string
    {
        if (!$u || !PhoneTrade::for($u) || !self::on()) return null;
        $l = DB::table('ra_screen_languages')->where('user_id', $u->id)->value('language');
        return isset(self::LIST[$l]) ? $l : null;
    }

    public static function choose(int $user, ?string $language): void
    {
        if (isset(self::LIST[$language])) DB::table('ra_screen_languages')->updateOrInsert(['user_id' => $user], ['language' => $language, 'created_at' => now(), 'updated_at' => now()]);
        else DB::table('ra_screen_languages')->where('user_id', $user)->delete();
    }

    /** The language of this customer's papers, or null for English. */
    public static function paper(int $shop, mixed $customer): ?string
    {
        if (!$customer || !PhoneTrade::shop($shop) || !self::on()) return null;
        $l = DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)->whereNull('merged_into')->value('language');
        return isset(self::LIST[$l]) ? $l : null;
    }

    /** What to translate on this page: [language, the parts of the page], or null. */
    public static function page(?object $u): ?array
    {
        $r = request();
        $phones = $r->routeIs('ra.phones*', 'ra.accounts*', 'ra.sales.show');
        if ($l = self::mine($u)) return [$l, $phones ? 'body' : '.pt-quick,.pt-g:not(.pt-rest),.pt-one,.pt-rest>summary'];
        if ($r->routeIs('ra.accounts.show') && isset(self::LIST[$r->query('in')]) && PhoneTrade::for($u) && self::on()) return [$r->query('in'), 'body'];
        if ($r->routeIs('ra.sales.show') && $u && ($l = self::paper((int) $u->ra_shop_id, DB::table('ra_sales')->where('ra_shop_id', $u->ra_shop_id)->where('id', (int) $r->route('id'))->value('ra_customer_id')))) return [$l, '.ra-sale-receipt'];
        return null;
    }

    /** @return array<string, string> */
    public static function words(string $l): array
    {
        if (isset(self::$words[$l])) return self::$words[$l];
        $out = [];
        foreach (isset(self::LIST[$l]) ? file(resource_path("words/$l.txt"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) { $p = explode(' = ', $line, 2); if (count($p) === 2) $out[$p[0]] = $p[1]; }
        return self::$words[$l] = $out;
    }

    public static function months(string $l): array
    {
        return self::MONTHS[$l] ?? [];
    }

    public static function say(?string $l, string $s, bool $deep = true): string
    {
        if (!isset(self::LIST[$l]) || !preg_match('/^(\s*)(.*?)(\s*)$/su', $s, $m) || !preg_match('/\p{L}{2}/u', $m[2])) return $s;
        $t = self::find($l, preg_replace('/\s+/u', ' ', $m[2]), $deep);
        return $t === null ? $s : $m[1].$t.$m[3];
    }

    private static function find(string $l, string $s, bool $deep): ?string
    {
        $w = self::words($l);
        if (isset($w[$s])) return $w[$s];
        if (preg_match('/^'.self::DAY.'(?: to '.self::DAY.')?$/', $s)) return strtr(preg_replace_callback('/([A-Z][a-z]{2})[a-z]*/', fn ($m) => self::MONTHS[$l][$m[1]] ?? $m[0], $s), [' to ' => ' a ']);
        if (preg_match_all('/'.self::NUM.'/u', $s, $n) && isset($w[$k = preg_replace('/'.self::NUM.'/u', '#', $s)])) return self::fill($w[$k], $n[0], []);
        if (!$deep) return null;
        foreach ($w as $k => $v) {
            if (!str_contains($k, '{}') || !preg_match('/^'.strtr(preg_quote($k, '/'), ['\{\}' => '(.*?)', '\#' => '('.self::NUM.')', '#' => '('.self::NUM.')']).'$/su', $s, $m)) continue;
            array_shift($m); $num = $any = [];
            preg_match_all('/\{\}|#/', $k, $order);
            foreach ($order[0] as $i => $o) if ($o === '#') $num[] = $m[$i]; else $any[] = self::say($l, $m[$i], false);
            return self::fill($v, $num, $any);
        }
        if (!str_contains($s, ' · ')) return null;
        return implode(' · ', array_map(fn ($p) => self::say($l, $p), explode(' · ', $s)));
    }

    private static function fill(string $v, array $num, array $any): string
    {
        return preg_replace_callback('/\{\}|#/', function ($m) use (&$num, &$any) { return (string) ($m[0] === '#' ? array_shift($num) : array_shift($any)); }, $v);
    }
}
