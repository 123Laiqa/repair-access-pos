<?php

namespace App\Services\SiteCopy;

/** Turns one page or product list of an old website into prices and shop details. Reads only what customers can see. */
final class PageReader
{
    public const SOCIALS = ['facebook' => 'facebook.com', 'instagram' => 'instagram.com', 'tiktok' => 'tiktok.com', 'youtube' => 'youtube.com'];
    private const DELIVERY = ['Royal Mail', 'DPD', 'Evri', 'DHL', 'Parcelforce', 'Yodel', 'Click and collect', 'Click & Collect', 'Free delivery', 'Next day delivery', 'Same day delivery'];
    private const PAYMENT = ['PayPal', 'Klarna', 'Clearpay', 'Apple Pay', 'Google Pay', 'Stripe', 'SumUp', 'Worldpay', 'Visa', 'Mastercard', 'American Express', 'Cash on collection'];

    public static function pence(mixed $v): ?int
    {
        $s = str_replace([',', '£', ' ', "\u{a0}"], '', trim((string) $v));
        if (!preg_match('/^\d{1,7}(\.\d{1,4})?$/D', $s)) return null;
        $p = (int) round((float) $s * 100);
        return $p > 0 && $p <= 100_000_000 ? $p : null;
    }

    public static function clean(mixed $v, int $max = 200): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $v), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''), 0, $max);
    }

    /** WooCommerce's public product list. A product with several prices is read from its variations instead. */
    public static function woo(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $p = $r['prices'] ?? null; if (!is_array($p) || ($p['currency_code'] ?? '') !== 'GBP' || !ctype_digit((string) ($p['price'] ?? ''))) continue;
            if (($r['type'] ?? '') === 'variable' && !empty($p['price_range'])) continue;
            $minor = min(4, max(0, (int) ($p['currency_minor_unit'] ?? 2)));
            $extra = ($r['type'] ?? '') === 'variation' ? ' '.trim(preg_replace('/(^|,)\s*[^:,]+:/', ' ', self::clean($r['variation'] ?? ''))) : '';
            $out[] = ['name' => self::clean(($r['name'] ?? '').$extra), 'price' => self::pence(number_format((int) $p['price'] / 10 ** $minor, 2, '.', '')), 'sku' => self::clean($r['sku'] ?? '', 100),
                'group' => self::clean(implode(' ', array_map(fn ($c) => is_array($c) ? (string) ($c['name'] ?? '') : '', (array) ($r['categories'] ?? []))))];
        }
        return self::keep($out);
    }

    /** Shopify's public product list. */
    public static function shopify(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) foreach ((array) ($r['variants'] ?? []) as $v) {
            if (!is_array($v)) continue;
            $title = (string) ($v['title'] ?? ''); $out[] = ['name' => self::clean(($r['title'] ?? '').(in_array($title, ['', 'Default Title'], true) ? '' : ' '.$title)), 'price' => self::pence($v['price'] ?? ''), 'sku' => self::clean($v['sku'] ?? '', 100), 'group' => self::clean($r['product_type'] ?? '')];
        }
        return self::keep($out);
    }

    /** One ordinary page. @return array{items:list<array>, details:array, links:list<string>} */
    public static function page(string $html): array
    {
        $d = new \DOMDocument; $was = libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT); libxml_clear_errors(); libxml_use_internal_errors($was);
        $x = new \DOMXPath($d); $items = []; $details = []; $links = [];
        foreach ($x->query('//script[@type="application/ld+json"]') as $s) {
            $j = json_decode(trim($s->textContent), true, 40); if (is_array($j)) self::ld($j, $items, $details);
        }
        foreach ($x->query('//table') as $t) foreach (self::table($x, $t) as $i) $items[] = $i;
        foreach ($x->query('//a[@href]') as $a) {
            $h = trim($a->getAttribute('href'));
            if (str_starts_with($h, 'tel:')) $details['phone'] ??= self::clean(rawurldecode(substr($h, 4)), 40);
            elseif (str_starts_with($h, 'mailto:')) { $e = strtolower(explode('?', rawurldecode(substr($h, 7)))[0]); if (filter_var($e, FILTER_VALIDATE_EMAIL)) $details['email'] ??= $e; }
            else self::social($h, $details);
            if (count($links) < 500) $links[] = $h;
        }
        foreach ($x->query('//script|//style|//noscript') as $n) $n->parentNode?->removeChild($n);
        foreach (self::cards($x) as $i) $items[] = $i;
        $text = self::clean($d->textContent, 200000);
        foreach (['delivery' => self::DELIVERY, 'payment' => self::PAYMENT] as $k => $words) foreach ($words as $w) if (preg_match('/(?<![\pL\d])'.preg_quote($w, '/').'(?![\pL\d])/iu', $text)) $details[$k][str_replace('&', 'and', ucfirst(strtolower($w))) === 'Click and collect' ? 'Click and collect' : $w] = true;
        return ['items' => self::keep($items), 'details' => $details, 'links' => $links];
    }

    private static function social(string $url, array &$details): void
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST)); $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path === '' || preg_match('#^(sharer|share|intent|dialog|plugins|p/|watch|embed)#i', $path)) return;
        foreach (self::SOCIALS as $k => $h) if ($host === $h || str_ends_with($host, '.'.$h)) $details['social_'.$k] ??= 'https://'.$host.'/'.mb_substr($path, 0, 200);
    }

    /** The structured data a page gives to search engines: prices, address, phone and opening hours. */
    private static function ld(array $n, array &$items, array &$details, int $depth = 0): void
    {
        if ($depth > 12) return;
        $name = is_string($n['name'] ?? null) ? self::clean($n['name']) : ''; $sku = is_scalar($n['sku'] ?? null) ? self::clean($n['sku'], 100) : '';
        $offers = $n['offers'] ?? null;
        if ($name !== '' && is_array($offers)) {
            $list = array_is_list($offers) ? $offers : [$offers];
            foreach ($list as $o) if (is_array($o) && ($o['@type'] ?? '') !== 'AggregateOffer' && in_array($o['priceCurrency'] ?? 'GBP', ['GBP', ''], true)) {
                $own = count($list) > 1 && is_string($o['name'] ?? null) ? ' '.self::clean($o['name']) : '';
                if (count($list) > 1 && $own === '') continue; // several prices and nothing to tell them apart
                $items[] = ['name' => $name.$own, 'price' => self::pence($o['price'] ?? ($o['priceSpecification']['price'] ?? '')), 'sku' => is_scalar($o['sku'] ?? null) ? self::clean($o['sku'], 100) : $sku, 'group' => is_string($n['category'] ?? null) ? self::clean($n['category']) : ''];
            }
        } elseif (is_array($n['itemOffered'] ?? null) && isset($n['price']) && in_array($n['priceCurrency'] ?? 'GBP', ['GBP', ''], true)) {
            $items[] = ['name' => self::clean($n['itemOffered']['name'] ?? $name), 'price' => self::pence($n['price']), 'sku' => '', 'group' => ''];
        }
        $a = $n['address'] ?? null; if (is_array($a) && array_is_list($a)) $a = $a[0] ?? null;
        if (is_array($a) && !empty($a['streetAddress'])) {
            $details['address'] ??= self::clean($a['streetAddress'], 255); $details['city'] ??= self::clean($a['addressLocality'] ?? '', 100); $details['postcode'] ??= self::clean($a['postalCode'] ?? '', 20);
            if (is_string($n['telephone'] ?? null)) $details['phone'] = self::clean($n['telephone'], 40);
            if (is_string($n['email'] ?? null) && filter_var($n['email'], FILTER_VALIDATE_EMAIL)) $details['email'] = strtolower($n['email']);
            if (is_array($n['openingHoursSpecification'] ?? null) && ($h = self::hours($n['openingHoursSpecification']))) $details['hours'] ??= $h;
        }
        foreach ((array) ($n['sameAs'] ?? []) as $u) if (is_string($u)) self::social($u, $details);
        foreach ($n as $k => $v) if (is_array($v) && $k !== 'offers' || $k === 'offers' && $name === '' && is_array($v)) self::ld($v, $items, $details, $depth + 1);
    }

    /** Whole weeks only: a day that is not mentioned would be a guess, so then nothing is returned unless at least one day is open and the rest are closed by omission. */
    private static function hours(array $spec): ?array
    {
        $days = ['monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7]; $out = [];
        foreach (array_is_list($spec) ? $spec : [$spec] as $s) {
            if (!is_array($s) || isset($s['validFrom'])) continue;
            foreach ((array) ($s['dayOfWeek'] ?? []) as $d) {
                $n = is_string($d) ? $days[strtolower(basename($d))] ?? null : null; if (!$n) continue;
                $o = substr((string) ($s['opens'] ?? ''), 0, 5); $c = substr((string) ($s['closes'] ?? ''), 0, 5);
                if (isset($out[$n])) return null; // split hours can't be kept as one opening time
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $o) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $c)) return null;
                $out[$n] = $c > $o ? ['closed' => false, 'opens' => $o, 'closes' => $c] : ['closed' => true, 'opens' => null, 'closes' => null];
            }
        }
        if (count(array_filter($out, fn ($h) => !$h['closed'])) < 1) return null;
        foreach (range(1, 7) as $d) $out[$d] ??= ['closed' => true, 'opens' => null, 'closes' => null];
        ksort($out);
        return $out;
    }

    /** A price table: models down the side and repairs across the top, or simply a name and a price. */
    private static function table(\DOMXPath $x, \DOMNode $t): array
    {
        $rows = []; foreach ($x->query('.//tr', $t) as $tr) { $r = []; foreach ($x->query('./th|./td', $tr) as $c) $r[] = self::clean($c->textContent, 120); if (count($r) > 1) $rows[] = $r; }
        if (count($rows) < 2) return [];
        $money = fn ($s) => preg_match('/^£\s?[\d,]+(\.\d{1,2})?$/u', $s) ? self::pence($s) : null; $head = array_filter(array_slice($rows[0], 1), $money) ? null : $rows[0]; $out = [];
        $title = ''; for ($p = $t->previousSibling, $i = 0; $p && $i < 6; $p = $p->previousSibling, $i++) if (preg_match('/^h[1-4]$/i', $p->nodeName)) { $title = self::clean($p->textContent, 100); break; }
        foreach ($rows as $r) {
            $prices = array_filter(array_map($money, array_slice($r, 1, null, true))); if (!$prices || $r[0] === '' || $money($r[0]) || preg_match('/^(sub ?)?total\b/i', $r[0])) continue;
            foreach ($prices as $i => $p) {
                $col = $head[$i] ?? ''; $plain = $col === '' || preg_match('/^(price|cost|our price|from|total|£)$/i', $col);
                if ($plain && count($prices) > 1) continue; // can't tell which price is which
                $text = implode(' ', array_filter(array_slice($r, 0, count($prices) === 1 && $plain ? $i : 1), fn ($c) => !$money($c)));
                $out[] = ['name' => trim($text.($plain ? '' : ' '.$col)), 'price' => $p, 'sku' => '', 'group' => $title];
            }
        }
        return $out;
    }

    /**
     * Price cards: one heading and one price in the same box, on a page whose own steps name the device (Device Type, Brand, Model). Without
     * them a price could be anything, such as a price slider. A box with two headings or two prices is left out, and so is "3x £25" or "From £25".
     */
    private static function cards(\DOMXPath $x): array
    {
        $step = []; foreach ($x->query('//*[contains(concat(" ", normalize-space(@class), " "), " pl-step ")]') as $n) {
            $v = fn ($c) => self::clean($x->query('.//*[contains(@class, "'.$c.'")]', $n)->item(0)?->textContent, 100); $step[mb_strtolower($v('__label'))] = $v('__meta');
        }
        $model = $step['model'] ?? ''; if ($model === '') return []; $brand = preg_replace('/\s+(\w|note)\s+series$/i', '', $step['brand'] ?? ''); $kind = $step['device type'] ?? '';
        $device = str_contains(mb_strtolower($model), mb_strtolower($brand)) ? $model : trim("$brand $model"); $out = [];
        foreach ($x->query('//h2|//h3|//h4|//h5') as $h) {
            $title = self::clean($h->textContent, 120); if ($title === '' || str_contains($title, '£') || preg_match('/^total|summary|basket/i', $title)) continue;
            for ($box = $h->parentNode, $up = 0; $box instanceof \DOMElement && $up < 5; $box = $box->parentNode, $up++) {
                if ($x->query('.//h2|.//h3|.//h4|.//h5', $box)->length > 1) break;
                $prices = []; foreach ($x->query('.//text()[contains(., "£")][not(ancestor::del or ancestor::s)]', $box) as $t) if (preg_match('/^£\s?[\d,]+(\.\d{1,2})?$/u', self::clean($t->textContent))) $prices[self::pence(self::clean($t->textContent))] = true;
                if (!$prices) continue;
                if (count($prices) === 1 && ($p = array_key_first($prices))) $out[] = ['name' => trim("$device $title"), 'price' => $p, 'sku' => '', 'group' => $kind];
                break;
            }
        }
        return $out;
    }

    private static function keep(array $items): array
    {
        return array_values(array_filter($items, fn ($i) => $i['name'] !== '' && $i['price'] !== null));
    }
}
