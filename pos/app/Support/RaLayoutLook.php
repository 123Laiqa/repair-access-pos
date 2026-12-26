<?php

namespace App\Support;

/** Colours, font and icons for the second edition of the POS layouts. Text colours are worked out, so they always read clearly. */
final class RaLayoutLook
{
    /** Our own line icons, 24 x 24. */
    private const ICONS = [
        'overview' => 'M4 11.5 12 5l8 6.5V20h-5v-5H9v5H4z',
        'checkout' => 'M7 9V4h10v5M4 9h16v7H4zM4 16h16v4H4zM8 12.5h3',
        'repairs' => 'M8 3h8a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM10.5 18h3M10 7h4',
        'stock' => 'M4 7.5 12 3.5l8 4v9l-8 4-8-4zM4 7.5l8 4 8-4M12 11.5v9',
        'page-customers' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.5 20.5c.6-4 3.6-6 7.5-6s6.9 2 7.5 6',
        'page-invoices' => 'M6 3.5h9l3.5 3.5v13.5H6zM9 10h6M9 13.5h6M9 17h3',
        'page-returns' => 'M8 6 4 10l4 4M4 10h10a5 5 0 0 1 0 10h-3',
        'page-reports' => 'M5 20V11M10 20V5M15 20v-7M20 20V8',
        'page-purchase' => 'M3 6h11v10H3zM14 9.5h4l3 3.5v3h-7zM7 19a1.8 1.8 0 1 0 0-3.6A1.8 1.8 0 0 0 7 19zM17 19a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6z',
        'page-book' => 'M12 5v14M5 12h14',
        'page-board' => 'M4 4.5h4.5v15H4zM9.8 4.5h4.5v10H9.8zM15.5 4.5H20v12.5h-4.5z',
        'website' => 'M3.5 5h17v14h-17zM3.5 9h17M6 7h.5M8.5 7H9',
        'marketing' => 'M4 10v4l11 4.5v-13zM15 9.5a3 3 0 0 1 0 5M7 15l1 5h2.5l-1-4',
        'mailbox' => 'M3.5 6h17v12h-17zM3.5 7l8.5 6 8.5-6',
        'whatsapp' => 'M4 5h16v11H10l-5 4v-4H4zM8 9h8M8 12h5',
        'whatsapp-offers' => 'M4 12 12 4h7v7l-8 8zM15.5 8.5h.1',
        'trade' => 'M4 8h13l-3-3M20 16H7l3 3',
        'price-grid' => 'M4 4h16v16H4zM4 9.3h16M4 14.6h16M9.3 4v16M14.6 4v16',
        'app-dashboard' => 'M4 17a8 8 0 1 1 16 0M12 17l4-5',
        'features' => 'M5 5h5.5v5.5H5zM13.5 5H19v5.5h-5.5zM5 13.5h5.5V19H5zM16.2 13.5v5.5M13.5 16.2H19',
        'settings' => 'M4 7h9M17 7h3M4 17h3M11 17h9M15 9.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4zM9 19.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z',
        'find' => 'M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM15.5 15.5 20 20',
        'mic' => 'M12 14.5a3 3 0 0 0 3-3v-5a3 3 0 0 0-6 0v5a3 3 0 0 0 3 3zM6 11.5a6 6 0 0 0 12 0M12 17.5V21',
        'call' => 'M6.5 4h3l1.5 4-2 1.5a11 11 0 0 0 5.5 5.5l1.5-2 4 1.5v3a2 2 0 0 1-2 2A15.5 15.5 0 0 1 4.5 6a2 2 0 0 1 2-2z',
        'pages' => 'M4.5 4.5h6v6h-6zM13.5 4.5h6v6h-6zM4.5 13.5h6v6h-6zM13.5 13.5h6v6h-6z',
        'menu' => 'M4 7h16M4 12h10M4 17h16',
        'more' => 'M5.5 12h.1M12 12h.1M18.5 12h.1',
        'clear' => 'M5 7h14M10 7V4.5h4V7M7 7l1 13h8l1-13',
    ];

    public static function icon(string $key): string
    {
        return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="'.($key === 'more' ? 3 : 1.8).'" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.(self::ICONS[$key] ?? self::ICONS['features']).'"/></svg>';
    }

    /** @return array{bar: string, accent: string, link: string, page: string, font: string, radius: int} */
    public static function parts(string $look): array
    {
        [$bar, $accent, $link, $page, $font, $radius] = explode(' ', $look);
        return compact('bar', 'accent', 'link', 'page', 'font') + ['radius' => (int) $radius];
    }

    public static function css(array $l): string
    {
        $p = self::parts($l['look']);
        $dark = self::ink($p['bar']) === '#ffffff';
        $v = [
            'bar' => $p['bar'], 'bar-ink' => self::ink($p['bar']), 'bar-line' => $dark ? '#ffffff2e' : '#0000001f', 'bar-soft' => $dark ? '#ffffff1f' : '#0000000d',
            'on' => $on = self::contrast($p['bar'], $p['accent']) < 1.7 ? ($dark ? '#ffffff' : $p['link']) : $p['accent'], 'on-ink' => self::ink($on), 'on-text' => self::contrast($p['bar'], $on) >= 4.5 ? $on : self::ink($p['bar']),
            'accent' => $p['accent'], 'accent-ink' => self::ink($p['accent']), 'link' => $p['link'], 'soft' => self::mix($p['link'], '#ffffff', .88),
            'page' => $p['page'], 'line' => self::mix('#1c2733', $p['page'], .84), 'r' => $p['radius'].'px', 'cols' => (int) $l['cols'], 'w' => (int) $l['width'].'px',
        ];
        $css = '';
        foreach ($v as $k => $x) $css .= "--l-$k:$x;";
        return "@font-face{font-family:'L {$p['font']}';font-display:swap;font-weight:300 800;src:url(".route('ra.layouts.font', $p['font']).") format('woff2')}body.l2{{$css}--brand:{$p['link']};--stroke:{$v['line']};--sky:{$v['soft']};--radius:{$p['radius']}px;font-family:'L {$p['font']}',system-ui,-apple-system,Segoe UI,Arial,sans-serif;background:{$p['page']}}";
    }

    /** White or near-black, whichever reads better on this colour. */
    public static function ink(string $bg): string
    {
        return self::contrast($bg, '#ffffff') >= 4.5 ? '#ffffff' : '#14181d';
    }

    /** Dark tile colours for this look; white text reads on every one of them. */
    public static function tiles(string $look): array
    {
        $own = self::parts($look)['link'];
        return array_values(array_unique([$own, '#00695c', '#283593', '#8a4b00', '#6a1b9a', '#37474f', '#ad1457', '#2e6b1f']));
    }

    public static function mix(string $a, string $b, float $share): string
    {
        [$x, $y] = [self::rgb($a), self::rgb($b)];
        return '#'.implode('', array_map(fn ($i) => str_pad(dechex((int) round($x[$i] * (1 - $share) + $y[$i] * $share)), 2, '0', STR_PAD_LEFT), [0, 1, 2]));
    }

    public static function contrast(string $a, string $b): float
    {
        $l = function (string $c) {
            [$r, $g, $b] = array_map(fn ($v) => ($v /= 255) <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4, self::rgb($c));
            return .2126 * $r + .7152 * $g + .0722 * $b;
        };
        [$x, $y] = [$l($a), $l($b)];
        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }

    private static function rgb(string $c): array
    {
        return array_map('hexdec', str_split(ltrim($c, '#'), 2));
    }
}
