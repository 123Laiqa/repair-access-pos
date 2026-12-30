<?php

namespace App\Services\AgentChat;

use App\Services\Connections\RaDeviceChecks;

/**
 * One cell at a time: what it says, tidied, or null when only the person can say. Nothing here ever makes up a value.
 * Each returns [value or null, what was tidied or '', why it could not be read or ''].
 */
final class RaAgentFileClean
{
    private const NOTHING = ['', '-', '–', '—', 'n/a', 'na', 'none', 'nil', 'null', 'x', '.', '?'];

    public static function blank(string $v): bool
    {
        return in_array(mb_strtolower(trim($v)), self::NOTHING, true);
    }

    /** @return array{0: ?int, 1: string, 2: string} pence */
    public static function money(string $raw): array
    {
        $v = trim($raw); $short = mb_strimwidth($v, 0, 30, '…');
        if (self::blank($v)) return [null, '', 'there is no price'];
        if (preg_match('/[$€¥₹]|\b(usd|eur|euros?|dollars?|aed|pln|cny|rmb)\b/iu', $v)) return [null, '', "“{$short}” is not in pounds"];
        $x = trim(preg_replace(['/£|\bgbp\b/iu', '/\s+/u'], ['', ' '], $v) ?? '');
        $tidy = '';
        if (preg_match('/^(.+?)\s*(each|ea|per unit|inc\.? ?vat|incl\.? ?vat|\/-|pounds?)$/iu', $x, $m)) { $x = trim($m[1]); $tidy = "“{$short}”"; }
        if (preg_match('/\b(ex|exc|excl|plus|\+)\.? ?vat\b/i', $v)) return [null, '', "“{$short}” is before VAT"];
        $x = str_replace(' ', '', $x);
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/D', $x)) $x = str_replace(',', '', $x);
        elseif (preg_match('/^\d+,\d{2}$/D', $x)) { $x = str_replace(',', '.', $x); $tidy = "“{$short}”"; }
        if (!preg_match('/^\d{1,7}(\.\d+)?$/D', $x)) return [null, '', "“{$short}” is not one price"];
        $p = (int) round((float) $x * 100);
        if (preg_match('/\.\d{3,}/', $x) && abs((float) $x * 100 - $p) > 0.001) $tidy = "“{$short}”";
        if ($p === 0) return [null, '', 'the price is £0'];
        return [$p, $tidy === '' ? '' : "$tidy read as ".self::pounds($p), ''];
    }

    public static function pounds(int $p): string
    {
        return '£'.number_format($p / 100, $p % 100 ? 2 : 0);
    }

    /** @return array{0: ?int, 1: string, 2: string} */
    public static function count(string $raw): array
    {
        $v = trim($raw); $short = mb_strimwidth($v, 0, 30, '…');
        if (self::blank($v)) return [null, '', 'there is no quantity'];
        $x = preg_replace('/^\s*(x|qty:?)\s*|\s*(pcs?|pieces?|units?|items?|x|ea|in stock)\.?\s*$/iu', '', $v) ?? $v;
        $x = preg_match('/^\d{1,3}(,\d{3})+$/D', $x) ? str_replace(',', '', $x) : $x;
        if (!preg_match('/^(\d{1,7})(\.0+)?$/D', $x, $m)) return [null, '', str_starts_with($x, '-') ? "“{$short}” is below zero" : "“{$short}” is not a number"];
        return [(int) $m[1], $x !== $v && !str_contains($v, ',') ? "“{$short}” read as ".(int) $m[1] : '', ''];
    }

    /** A real IMEI has 15 digits that add up. A laptop's or watch's serial number has letters in it. @return array{0: ?string, 1: string, 2: string} */
    public static function imei(string $raw): array
    {
        $v = trim($raw); $x = preg_replace('/^(imei|s\/?n|serial)\s*[:#]?\s*/i', '', $v) ?? $v; $short = mb_strimwidth($v, 0, 30, '…');
        if (preg_match('/^\d(\.\d+)?e\+?\d+$/i', $x)) return [null, '', "Excel has cut this IMEI short (“{$short}”)"];
        if ($n = RaDeviceChecks::normalise($x)) return [$n, $n === $v ? '' : 'IMEI tidied to '.$n, ''];
        if (preg_match('/^[\d\s-]+$/D', $x)) { $d = preg_replace('/\D/', '', $x); return [null, '', strlen($d) === 15 ? "“{$short}” is not a real IMEI: one digit is wrong" : "“{$short}” is not an IMEI: it has ".strlen($d).' digits, not 15']; }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9\/ -]{3,59}$/D', $x)) return [null, '', "“{$short}” is not an IMEI or serial number"];
        return [strtoupper($x), '', ''];
    }

    /** "128GB", "128" or "1 TB" as gigabytes. */
    public static function size(string $raw): ?int
    {
        return preg_match('/^(\d{1,5})\s*(gb|tb|g)?$/i', trim($raw), $m) ? (int) $m[1] * (strtolower($m[2] ?? '') === 'tb' ? 1024 : 1) : null;
    }
}
