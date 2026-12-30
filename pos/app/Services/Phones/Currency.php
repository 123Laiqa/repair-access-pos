<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\{DB, Schema};

/**
 * Prices typed in another currency. The person types the rate; every price is turned into pounds before anything is saved, so the
 * accounts, VAT and reports stay in pounds. What was agreed in the other currency is kept beside it and printed on the invoice.
 */
final class Currency
{
    /** code => [name, sign] */
    public const LIST = ['USD' => ['US dollars', 'US$'], 'EUR' => ['Euros', '€'], 'INR' => ['Indian rupees', 'Rs '], 'AED' => ['UAE dirhams', 'AED '], 'PKR' => ['Pakistani rupees', 'PKR ']];
    public const FIELDS = ['currency' => 'nullable|in:USD,EUR,INR,AED,PKR', 'rate' => 'nullable|string|max:14'];

    public static function on(): bool
    {
        return Schema::hasTable('ra_trade_rates');
    }

    /** What was chosen on a form: null for pounds, or [code, rate in millionths]. The rate is kept for next time. */
    public static function chosen(int $shop, array $d): ?array
    {
        $code = (string) ($d['currency'] ?? '');
        if ($code === '' || !self::on()) return null;
        if (!isset(self::LIST[$code])) PhoneTrade::no('Choose a currency from the list.', 'currency');
        $rate = str_replace([',', ' '], '', (string) ($d['rate'] ?? ''));
        if (!preg_match('/^\d{1,5}(\.\d{1,6})?$/D', $rate) || ($micro = self::micro($rate)) < 1000) PhoneTrade::no('Type the rate: how many '.self::LIST[$code][0].' for £1.', 'rate');
        DB::table('ra_trade_rates')->updateOrInsert(['ra_shop_id' => $shop, 'code' => $code], ['rate_micro' => $micro, 'updated_at' => now()]);
        return [$code, $micro];
    }

    private static function micro(string $rate): int
    {
        [$a, $b] = array_pad(explode('.', $rate), 2, '');
        return (int) $a * 1000000 + (int) str_pad($b, 6, '0');
    }

    /** Cents to pence, to the nearest penny. */
    public static function pence(int $minor, ?array $cur): int
    {
        return $cur ? intdiv(2 * $minor * 1000000 + $cur[1], 2 * $cur[1]) : $minor;
    }

    /** A typed price in this currency as pounds, typed the same way. Something that isn't a price comes back as it was. */
    public static function typed(?string $s, ?array $cur): ?string
    {
        if (!$cur || trim((string) $s) === '' || ($m = self::minor($s)) === null) return $s;
        $p = self::pence($m, $cur);
        return sprintf('%d.%02d', intdiv($p, 100), $p % 100);
    }

    public static function minor(?string $s): ?int
    {
        $s = str_replace([',', ' '], '', trim((string) $s));
        return preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $s) ? PhoneTrade::pence($s) : null;
    }

    public static function money(?int $minor, ?string $code): string
    {
        if (!$code) return PhoneTrade::money($minor);
        return $minor === null ? '' : ($minor < 0 ? '-' : '').(self::LIST[$code][1] ?? $code.' ').number_format(abs($minor) / 100, 2);
    }

    public static function rate(?int $micro): string
    {
        return $micro ? rtrim(rtrim(sprintf('%d.%06d', intdiv($micro, 1000000), $micro % 1000000), '0'), '.') : '';
    }

    /** "US$1,270.00 at 1.27 to £1", or nothing for pounds. */
    public static function words(?object $x): ?string
    {
        return $x && !empty($x->currency) && $x->currency_minor !== null ? self::money((int) $x->currency_minor, $x->currency).' at '.self::rate((int) $x->rate_micro).' to £1' : null;
    }

    /** @return array<string, string> the last rate typed for each currency */
    public static function rates(int $shop): array
    {
        return self::on() ? DB::table('ra_trade_rates')->where('ra_shop_id', $shop)->pluck('rate_micro', 'code')->map(fn ($m) => self::rate((int) $m))->all() : [];
    }

    /** A bulk sale typed in another currency, as pounds. Returns the sale and what was agreed in that currency. */
    public static function sale(int $shop, array $d): array
    {
        if (!$cur = self::chosen($shop, $d)) return [$d, null];
        $goods = 0;
        foreach ($d['lines'] as &$l) {
            $goods += (self::minor($l['p'] ?? '') ?? 0) * (($l['s'] ?? '') !== '' && $l['s'] !== null ? 1 : max(1, (int) ($l['q'] ?? 1)));
            $l['p'] = self::typed($l['p'] ?? '', $cur);
        }
        unset($l);
        $off = trim((string) ($d['discount'] ?? ''));
        if (($d['discount_type'] ?? 'pounds') === 'percent') $less = preg_match('/^\d{1,2}(\.\d{1,2})?$/D', $off) ? intdiv($goods * (int) round((float) $off * 100) + 5000, 10000) : 0;
        else { $less = self::minor($off) ?? 0; $d['discount'] = self::typed($off, $cur); }
        $more = self::minor($d['charge'] ?? '') ?? 0;
        $d['charge'] = self::typed($d['charge'] ?? '', $cur);
        return [$d, ['currency' => $cur[0], 'rate_micro' => $cur[1], 'currency_minor' => max(0, $goods - $less + $more)]];
    }
}
