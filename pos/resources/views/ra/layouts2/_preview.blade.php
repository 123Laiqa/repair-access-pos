{{-- A small drawing of a second edition layout: the first page people land on beside the till, in the layout's own colours. --}}
@php
    $lk = \App\Support\RaLayoutLook::parts($l['look']); $o = '';
    $box = function ($x, $y, $w, $h, $fill, $r = 2, $line = null) use (&$o) { $o .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="%s" fill="%s"%s/>', $x, $y, max(0, $w), max(0, $h), $r, $fill, $line ? ' stroke="'.$line.'" stroke-width=".7"' : ''); };
    $soft = '#d9dee4'; $line = '#c3cbd3'; $ink = \App\Support\RaLayoutLook::ink($lk['bar']) === '#ffffff' ? '#ffffff88' : '#00000055'; $hue = \App\Support\RaLayoutLook::tiles($l['look']);
    $x = 0; $y = 0; $w = 240; $h = 140; $rad = min(4, $lk['radius'] / 4);
    $bar = $l['bar']; $n = $l['show'];
    if (in_array($bar, ['side', 'rail', 'right'], true)) { $sw = $bar === 'rail' ? 15 : 34; $sx = $bar === 'right' ? 240 - $sw : 0; $box($sx, 0, $sw, 140, $lk['bar'], 0, $line); for ($i = 0; $i < $n; $i++) $box($sx + 4, 9 + $i * 11, $sw - 8, $bar === 'rail' ? 6 : 4, $i ? $ink : $lk['accent'], 1); $x = $bar === 'right' ? 0 : $sw; $w -= $sw; $box($x, 0, $w, 9, '#ffffff', 0, $line); $y = 9; $h -= 9; }
    elseif ($bar === 'top') { $box(0, 0, 240, 11, $lk['bar'], 0, $line); for ($i = 0; $i < $n; $i++) $box(8 + $i * 24, 4, 17, 3.5, $i ? $ink : $lk['accent'], 1); $y = 11; $h -= 11; }
    else { $box(0, 0, 240, 11, $lk['bar'], 0, $line); $box(6, 4, 14, 3.5, $ink, 1); $fx = ['left' => 28, 'center' => 80, 'right' => 160][$l['find']]; $box($fx, 3, 70, 5.5, '#ffffff', 1, $line); $y = 11; $h -= 11;
        if ($bar === 'bottom') { $box(0, 127, 240, 13, $lk['bar'], 0, $line); for ($i = 0; $i < $n; $i++) $box(10 + $i * 232 / $n, 131, 20, 5, $i ? $ink : $lk['accent'], 1); $h -= 13; } }
    if ($l['pay'] === 'bar' || ($l['at'] === 'bottom' && $l['acts'])) { $box($x, $y + $h - 13, $w, 13, '#ffffff', 0, $line); if ($l['at'] === 'bottom') foreach ($l['acts'] as $i => $a) $box($x + 4 + $i * 22, $y + $h - 10, 19, 7, $soft); if ($l['pay'] === 'bar') $box($x + $w - 60, $y + $h - 11, 56, 9, $lk['accent'], $rad); $h -= 13; }
    if ($l['sale'] === 'form') { $box($x + 14, $y + 6, $w - 28, $h - 12, '#ffffff', 3, $line); $box($x + 20, $y + 12, 70, 7, $soft); $box($x + 20, $y + 23, $w - 40, 7, $soft); for ($i = 0; $i < 4; $i++) $box($x + 20, $y + 37 + $i * 11, $w - 40, 4, $soft, 1); $box($x + $w - 66, $y + $h - 22, 46, 10, $lk['accent'], $rad); }
    else {
        if ($l['at'] === 'side' && $l['acts']) { $sx = $l['basket_left'] ? $x + $w - 24 : $x; foreach ($l['acts'] as $i => $a) $box($sx + 3, $y + 5 + $i * 14, 18, 11, '#ffffff', 2, $line); $w -= 24; if (!$l['basket_left']) $x += 24; }
        $bw = $l['sale'] === 'desk' ? 62 : $w * min(.42, $l['width'] / 1100); $bx = $l['basket_left'] ? $x : $x + $w - $bw; $px = $l['basket_left'] ? $x + $bw : $x; $pw = $w - $bw;
        $box($bx, $y, $bw, $h, '#ffffff', 0, $line); $b = $y + $h - 5;
        if (!in_array($l['pay'], ['bar'], true)) { $k = match ($l['pay']) { 'save', 'methods' => 2, 'now' => 3, default => 1 }; for ($i = 0; $i < $k; $i++) $box($bx + 5 + $i * ($bw - 8) / $k, $b - 11, ($bw - 8) / $k - 2, 11, $l['pay'] === 'save' && !$i ? $soft : $lk['accent'], $rad); $b -= 14; }
        if ($l['pad'] === 'basket') { for ($i = 0; $i < 12; $i++) $box($bx + 5 + ($i % 3) * ($bw - 8) / 3, $b - 32 + intdiv($i, 3) * 8, ($bw - 8) / 3 - 2, 6.5, $soft, 1); $b -= 35; }
        if ($l['acts'] && in_array($l['at'], ['over', 'under'], true)) { foreach (array_slice($l['acts'], 0, 6) as $i => $a) $box($bx + 5 + ($i % 3) * ($bw - 8) / 3, $b - 14 + intdiv($i, 3) * 7, ($bw - 8) / 3 - 2, 5.5, $soft, 1); $b -= 17; }
        $c = $y + 5; if ($l['cust'] !== 'main') { $box($bx + 5, $c, $bw - 10, 7, '#ffffff', 1, $lk['link']); $c += 11; }
        if ($l['sale'] === 'tiles') for ($i = 0; $i < 3 && $c + $i * 7 < $b - 4; $i++) $box($bx + 5, $c + $i * 7, $bw - 10 - $i * 7, 3.5, $soft, 1);
        $p = 5; $px += $p; $pw -= 2 * $p; $py = $y + 5; $ph = $h - 10;
        if ($l['groups'] === 'rail' && $l['sale'] === 'tiles') { $box($px - $p, $y, 26, $h, $lk['bar'], 0, $line); for ($i = 0; $i < 7; $i++) $box($px - 2, $y + 5 + $i * 12, 20, 5, $i ? $ink : $lk['accent'], 1); $px += 26; $pw -= 26; }
        if ($l['tabs']) { foreach ($l['tabs'] as $i => $t) $box($px + $i * 26, $py, 21, 4, $i ? $soft : $lk['link'], 1); $py += 8; $ph -= 8; }
        if ($l['search'] !== 'basket') { $box($px, $py, $pw, 8, '#ffffff', 1, $line); $py += 12; $ph -= 12; }
        if ($l['sale'] === 'desk') for ($i = 0; $i < 7; $i++) $box($px, $py + $i * 13, $pw, 8, $i ? '#ffffff' : $soft, 1, $line);
        else {
            if (in_array($l['groups'], ['tabs', 'chips', 'select'], true)) { for ($i = 0; $i < ($l['groups'] === 'select' ? 1 : 4); $i++) $box($px + $i * $pw / 4, $py, $pw / 4 - 4, 6, $i ? $soft : $lk['link'], $l['groups'] === 'tabs' ? 0 : 2); $py += 10; $ph -= 10; }
            if ($l['groups'] === 'bottom') { for ($i = 0; $i < 4; $i++) $box($px + $i * $pw / 4, $py + $ph - 7, $pw / 4 - 4, 7, $i ? $soft : $lk['link']); $ph -= 11; }
            if (in_array($l['groups'], ['left', 'right'], true)) { $gx = $l['groups'] === 'left' ? $px : $px + $pw - 22; for ($i = 0; $i < 6; $i++) $box($gx, $py + $i * 11, 20, 8, $i ? $soft : $lk['link']); $pw -= 25; if ($l['groups'] === 'left') $px += 25; }
            if ($l['tile'] === 'list') for ($i = 0; $i < floor($ph / 9); $i++) $box($px, $py + $i * 9, $pw, 6.5, '#ffffff', 1, $line);
            else { $cn = $l['cols']; $t = $l['tile'] === 'compact' ? 13 : ($l['tile'] === 'plain' ? 19 : 23);
                for ($r = 0; $r < floor(($ph + 3) / ($t + 3)); $r++) for ($i = 0; $i < $cn; $i++) { $tx = $px + $i * $pw / $cn; $ty = $py + $r * ($t + 3); $tw = $pw / $cn - 3; $g = $hue[($r * $cn + $i) % count($hue)];
                    if ($l['tile'] === 'solid' || $l['groups'] === 'drill') $box($tx, $ty, $tw, $t, $g, $rad); else { $box($tx, $ty, $tw, $t, '#ffffff', $rad, $line); if ($l['tile'] === 'edge') $box($tx, $ty + $t - 2.5, $tw, 2.5, $lk['link'], 0); if ($l['tile'] === 'photo') $box($tx, $ty, $tw, $t * .55, $soft, $rad); if ($l['tile'] === 'round') $o .= sprintf('<circle cx="%.1f" cy="%.1f" r="5" fill="%s"/>', $tx + $tw / 2, $ty + $t * .42, $g); } } }
        }
    }
@endphp
<svg class="ly-pic" viewBox="0 0 240 140" aria-hidden="true" style="border:1px solid #d6e0ea"><rect width="240" height="140" fill="{{ $lk['page'] }}"/>{!! $o !!}</svg>
