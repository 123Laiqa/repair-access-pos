<?php

namespace App\Services;

/**
 * The public sales website is plain HTML files in the web folder, so it cannot read the POS. When free mode or the website
 * price changes, the POS rewrites just the shop website price in those files (owner, 23 Dec 2026).
 */
final class RaSalesSite
{
    public const FILES = ['pricing.html', 'websites.html'];

    /** @return array<string, string> file => updated | same | missing | not recognised | not writable */
    public static function sync(): array
    {
        $dir = (string) config('ra_trial.sales_site_dir');
        if (!config('ra_trial.sales_site_price') || !is_dir($dir)) return [];
        $out = [];
        foreach (self::FILES as $f) {
            $path = $dir.'/'.$f;
            if (!is_file($path)) { $out[$f] = 'missing'; continue; }
            $was = (string) file_get_contents($path);
            $new = self::apply($was, RaFreeLicences::freeMode(), (int) RaCommercialSettings::get('website_price_pence'), $n);
            if ($n === 0) { $out[$f] = 'not recognised'; continue; }
            if ($new === $was) { $out[$f] = 'same'; continue; }
            $out[$f] = self::put($path, $new) ? 'updated' : 'not writable';
        }
        return self::closeLinks($dir) + $out;
    }

    /**
     * "Close or reopen my POS" under Company at the foot of every page. Shown only once Shutdown is on for every shop,
     * and taken away again when it is not.
     *
     * @return array<string, string> only the pages that changed or could not be changed
     */
    private static function closeLinks(string $dir): array
    {
        $host = \App\Support\RaPortalHosts::host(\App\Support\RaPortalHosts::STAFF);
        $on = $host && trim((string) config('ra_privacy_lock.shutdown_shops')) === 'all' && RaShutdown::anywhere();
        $out = [];
        foreach (glob($dir.'/*.html') ?: [] as $path) {
            $was = (string) file_get_contents($path);
            $new = self::closeLink($was, $on ? 'https://'.$host.'/close-or-reopen' : null);
            if ($new !== $was) $out[basename($path).' close link'] = self::put($path, $new) ? 'updated' : 'not writable';
        }
        return $out;
    }

    public static function closeLink(string $html, ?string $url): string
    {
        $html = preg_replace('~<a data-close-pos href="[^"]*">[^<]*</a>~', '', $html) ?? $html;
        $foot = strrpos($html, '<footer');
        $after = '<a href="/contact.html">Contact</a>';
        if (!$url || $foot === false || ($at = strpos($html, $after, $foot)) === false) return $html;
        return substr_replace($html, '<a data-close-pos href="'.e($url).'">Close or reopen my POS</a>', $at + strlen($after), 0);
    }

    /** Written next to it and swapped in one step, so a visitor never gets half a page. */
    private static function put(string $path, string $new): bool
    {
        $tmp = $path.'.new';
        if (@file_put_contents($tmp, $new) === strlen($new) && @chmod($tmp, fileperms($path) & 0777) && @rename($tmp, $path)) return true;
        @unlink($tmp);
        return false;
    }

    /** Swaps the known price phrases, whichever way they are now. $n: how many were found. */
    public static function apply(string $html, bool $free, int $pence, ?int &$n = null): string
    {
        $p = self::price($pence);
        $any = '£[\d,]+(?:\.\d{2})?';
        $pairs = [
            ["Optional shop website (?:$any one-off|free if you join now)\\.", "Optional shop website $p one-off.", 'Optional shop website free if you join now.'],
            ["Shop website: (?:$any one-off|free if you join now)", "Shop website: $p one-off", 'Shop website: free if you join now'],
            ["<div class=\"amt\">(?:$any <small>one-off</small></div>|Free <small>if you join now, normally $any</small></div><p class=\"fine\">Includes one standard design\\. Premium designs cost extra\\.</p>)",
                "<div class=\"amt\">$p <small>one-off</small></div>",
                "<div class=\"amt\">Free <small>if you join now, normally $p</small></div><p class=\"fine\">Includes one standard design. Premium designs cost extra.</p>"],
        ];
        $n = 0;
        foreach ($pairs as [$re, $paid, $now]) {
            $html = preg_replace_callback('~'.$re.'~u', fn () => $free ? $now : $paid, $html, -1, $c) ?? $html;
            $n += (int) $c;
        }
        return $html;
    }

    public static function price(int $pence): string
    {
        return '£'.($pence % 100 ? number_format($pence / 100, 2) : number_format($pence / 100));
    }
}
