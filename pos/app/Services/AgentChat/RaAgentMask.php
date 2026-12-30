<?php

namespace App\Services\AgentChat;

use Illuminate\Support\Facades\DB;

/**
 * Customer details stay in the POS: phone numbers, emails, IMEIs, postcodes and customer names in a typed message become [phone 1] or [name 1]
 * before Google reads it, and are put back when the POS fills in the page. A name is recognised when it is one of the shop's customers, or
 * when the words before it say it is a name. The person's own message is never changed.
 */
final class RaAgentMask
{
    /** Words after "for" or "customer" that are never a name. */
    private const NOT_NAMES = ['a', 'an', 'the', 'my', 'our', 'his', 'her', 'their', 'this', 'that', 'these', 'those', 'me', 'us', 'him', 'them', 'you', 'it', 'all', 'any', 'every', 'each', 'one', 'some', 'new', 'old', 'walk', 'walkin', 'walking', 'in',
        'customer', 'customers', 'client', 'person', 'who', 'with', 'for', 'and', 'or', 'to', 'from', 'on', 'at', 'of', 'by', 'is', 'was', 'has', 'had', 'have', 'wants', 'want', 'needs', 'need', 'came', 'come', 'coming', 'paid', 'pay', 'paying', 'bought', 'brought', 'says', 'said', 'did', 'does', 'will', 'can',
        'repair', 'repairs', 'screen', 'lcd', 'display', 'battery', 'back', 'glass', 'camera', 'charging', 'port', 'stock', 'price', 'prices', 'phone', 'phones', 'mobile', 'tablet', 'laptop', 'number', 'email', 'details', 'list', 'page', 'today', 'tomorrow', 'now', 'later', 'please', 'pls', 'plz', 'free', 'sale', 'cash', 'card',
        'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'iphone', 'ipad', 'ipod', 'macbook', 'apple', 'samsung', 'galaxy', 'pixel', 'google', 'huawei', 'xiaomi', 'redmi', 'poco', 'oppo', 'vivo', 'realme', 'honor', 'nokia', 'motorola', 'moto', 'sony', 'tecno', 'infinix', 'itel', 'lg', 'htc',
        'oneplus', 'nothing', 'nintendo', 'playstation', 'xbox', 'switch', 'pro', 'max', 'plus', 'mini', 'ultra', 'note', 'fold', 'flip', 'called', 'named', 'name', 'history', 'complaint', 'refund', 'return', 'receipt', 'add', 'book', 'find', 'open', 'update', 'delete', 'change', 'save', 'yes', 'no', 'broken', 'cracked', 'ok', 'okay', 'yeah', 'yep', 'nah', 'nope', 'none', 'skip', 'thanks', 'sure', 'cancel', 'stop', 'without', 'imei', 'same', 'got', 'there', 'just', 'what', 'how', 'which', 'don', 'dont', 'ticket', 'order', 'text', 'call', 'ring', 'send', 'msg', 'message', 'whatsapp'];

    /** @param array<string, string> $map token => what it stands for */
    public function __construct(private int $shop, public array $map = []) {}

    private function token(string $kind, string $real): string
    {
        $same = fn ($x) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($x)));
        foreach ($this->map as $t => $r) if (str_starts_with($t, "[$kind ") && $same($r) === $same($real)) return $t;
        $n = count(array_filter(array_keys($this->map), fn ($t) => str_starts_with($t, "[$kind "))) + 1;
        $this->map["[$kind $n]"] = trim($real);
        return "[$kind $n]";
    }

    /** $said: words a person typed or was told. A page's own answer has no names in it (Eva's hands hold those back), so only numbers and known names are looked for. */
    public function hide(string $t, bool $said = true): string
    {
        foreach ($this->map as $token => $real) if (mb_strlen($real) > 2) $t = preg_replace('/(?<![\p{L}\p{N}\[])'.preg_quote($real, '/').'(?![\p{L}\p{N}])/iu', $token, $t) ?? $t;
        $put = fn (string $kind) => fn ($m) => $this->token($kind, $m[0]);
        $t = preg_replace_callback('/[^\s@,;<>()\[\]"]+@[^\s@,;<>()\[\]"]+\.[^\s@,;<>()\[\]"]+/u', $put('email'), $t) ?? $t;
        // Fourteen to seventeen numbers in a row is a device; ten to thirteen is a phone. Prices and models are shorter.
        $t = preg_replace_callback('/(?<![\d£.])(?:\+|00)?\d(?:[\s\-()]?\d){9,18}(?!\d)/', fn ($m) => $this->token(strlen(preg_replace('/\D/', '', $m[0])) > 13 ? 'imei' : 'phone', $m[0]), $t) ?? $t;
        $t = preg_replace_callback('/\b[A-Z]{1,2}\d[A-Z\d]? ?\d[ABD-HJLNP-UW-Z]{2}\b/i', $put('postcode'), $t) ?? $t;
        return $said ? $this->names($t) : $t;
    }

    /** The answer to "what name?": its first words are a name. */
    public function named(string $t): string
    {
        return preg_replace_callback("/^\s*((?:\p{L}[\p{L}'’\-]+)(?:\s+\p{L}[\p{L}'’\-]+){0,3})/u", fn ($m) => ($n = $this->upTo($m[1])) === '' ? $m[0] : $this->token('name', $n).mb_substr($m[1], mb_strlen($n)), $t) ?? $t;
    }

    /** The words up to the first one that can't be part of a name. */
    private function upTo(string $said): string
    {
        $out = [];
        foreach (preg_split('/\s+/u', trim($said)) as $w) { if (in_array(mb_strtolower($w), self::NOT_NAMES, true)) break; $out[] = $w; }
        return implode(' ', $out);
    }

    private function names(string $t): string
    {
        $word = "\p{L}[\p{L}'’\-]+";
        $no = array_flip(self::NOT_NAMES);
        $keep = fn (string $said) => $this->upTo($said);
        // "customer called sarah khan", "name is ali", "mrs ahmed", "add customer john smith"
        $cue = '/\b((?:called|named|names?(?: is|:)?|surname|mr|mrs|ms|miss|dr)\.?|(?:add|new|find|search|save|create|open|show)(?: me| for| up| a| an| the| new)*(?: customer| client))\s+('.$word.'(?:\s+'.$word.'){0,2})/iu';
        $t = preg_replace_callback($cue, fn ($m) => ($n = $keep($m[2])) === '' ? $m[0] : $m[1].' '.$this->token('name', $n).mb_substr($m[2], mb_strlen($n)), $t) ?? $t;
        // "bob smith 07700 900444": the words just before a phone number or an email.
        $t = preg_replace_callback('/((?:'.$word.'\s+){0,2}'.$word.')([\s,:\-]+)(?=\[(?:phone|email) \d+\])/u', function ($m) use ($no) {
            $all = preg_split('/\s+/u', trim($m[1])); $n = [];
            while ($all && !isset($no[mb_strtolower(end($all))])) array_unshift($n, array_pop($all));
            return $n ? implode(' ', [...$all, $this->token('name', implode(' ', $n))]).$m[2] : $m[0];
        }, $t) ?? $t;
        // The shop's own customers, by whole name, or one part of it after for, to, from, by or of.
        preg_match_all("/$word/u", preg_replace('/\[[a-z]+ \d+\]/', '|', $t) ?? '', $m);
        $words = array_values(array_filter(array_unique(array_map('mb_strtolower', $m[0])), fn ($w) => mb_strlen($w) > 1 && !isset($no[$w])));
        foreach ($words as $w) if (preg_match('/^(.{3,}?)[\'’]?s$/u', $w, $x) && !isset($no[$x[1]])) $words[] = $x[1]; // "sarahs"
        $words = array_values(array_unique($words));
        if (!$words || count($words) > 400) return $t;
        $found = collect();
        foreach (array_chunk($words, 40) as $some) $found = $found->concat(DB::table('ra_customers')->where('ra_shop_id', $this->shop)
            ->where(function ($q) use ($some) { foreach ($some as $w) { $l = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w); $q->orWhere('name', 'like', $l)->orWhere('name', 'like', "$l %")->orWhere('name', 'like', "% $l"); } })->limit(300)->pluck('name'));
        $names = $found->map(fn ($n) => trim(preg_replace('/\s+/u', ' ', (string) $n)))->filter(fn ($n) => mb_strlen($n) > 2)->unique()->sortByDesc(fn ($n) => mb_strlen($n));
        foreach ($names as $n) if (str_contains($n, ' ')) $t = preg_replace_callback('/(?<![\p{L}\[])'.str_replace(' ', '\s+', preg_quote($n, '/')).'(?!\p{L})/iu', fn ($x) => $this->token('name', $x[0]), $t) ?? $t;
        $parts = $names->flatMap(fn ($n) => explode(' ', $n))->filter(fn ($p) => mb_strlen($p) > 2 && !isset($no[mb_strtolower($p)]))->unique()->map(fn ($p) => preg_quote($p, '/'))->implode('|');
        if ($parts !== '') $t = preg_replace_callback('/\b(for|to|from|by|of|did|has|customer)\s+('.$parts.')(\s+'.$word.')?(?!\p{L})/iu', function ($m) use ($keep) {
            $n = $keep($m[2].($m[3] ?? ''));
            return $m[1].' '.$this->token('name', $n).mb_substr($m[2].($m[3] ?? ''), mb_strlen($n));
        }, $t) ?? $t;
        // "sarahs repair"
        if ($parts !== '') $t = preg_replace_callback('/(?<![\p{L}\[])('.$parts.')(?=[\'’]?s\s+(?:repair|phone|order|ticket|number|booking|details|refund|receipt|iphone|samsung)\b)/iu', fn ($m) => $this->token('name', $m[1]), $t) ?? $t;
        return $t;
    }

    /** Puts the real words back, in a text or in everything inside a tool's answer. */
    public function show(mixed $v): mixed
    {
        if (is_array($v)) return array_map(fn ($x) => $this->show($x), $v);
        return is_string($v) && $this->map ? strtr($v, $this->map) : $v;
    }
}
