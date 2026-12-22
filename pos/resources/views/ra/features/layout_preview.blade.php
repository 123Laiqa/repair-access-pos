{{-- A small drawing of the checkout in this layout, worked out from its places. --}}
@php
    $x = 0; $y = 0; $w = 240; $h = 140; $o = '';
    $box = function ($bx, $by, $bw, $bh, $fill, $r = 3) use (&$o) { $o .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="%s" fill="%s"/>', $bx, $by, max(0, $bw), max(0, $bh), $r, $fill); };
    $ink = '#234a78'; $soft = '#c9dcf0'; $pay = '#2583eb'; $act = '#8fb4dc';
    if ($l['nav'] === 'side') { $box(0, 0, 34, 140, $ink, 0); for ($i = 0; $i < 6; $i++) $box(6, 10 + $i * 13, 22, 5, '#7f9fc4', 2); $x = 34; $w = 206; }
    if ($l['nav'] === 'top' || $l['nav'] === 'bottom') { $by = $l['nav'] === 'top' ? 0 : 124; $box(0, $by, 240, 16, $ink, 0); for ($i = 0; $i < 6; $i++) $box(12 + $i * 38, $by + 5, 26, 6, '#7f9fc4', 2); $y = $by ? 0 : 16; $h = 124; }
    if ($l['nav'] === 'home') { $box(8, 6, 26, 9, $ink); $y = 14; $h = 126; }
    $x += 8; $y += 8; $w -= 16; $h -= 16;
    if ($l['work_tabs']) { for ($i = 0; $i < 3; $i++) $box($x + $i * 30, $y, 26, 8, $act); $y += 13; $h -= 13; }
    if ($l['actions'] === 'bottom' || $l['pay_step'] === 'bar') { if ($l['actions'] === 'bottom') for ($i = 0; $i < 4; $i++) $box($x + $i * 26, $y + $h - 11, 22, 11, $act); if ($l['pay_step'] === 'bar') $box($x + $w - 66, $y + $h - 11, 66, 11, $pay); $h -= 16; }
    if ($l['actions'] === 'side') { $sx = $l['basket_left'] ? $x + $w - 22 : $x; for ($i = 0; $i < 5; $i++) $box($sx, $y + $i * 15, 22, 11, $act); $w -= 27; if (!$l['basket_left']) $x += 27; }
    $bw = $w * .38; $pw = $w - $bw - 7; $bx = $l['basket_left'] ? $x : $x + $pw + 7; $px = $l['basket_left'] ? $x + $bw + 7 : $x;
    $o .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="4" fill="#fff" stroke="#b9cbe0"/>', $bx, $y, $bw, $h);
    $cy = $y + 6; if ($l['search'] === 'basket') { $box($bx + 5, $cy, $bw - 10, 8, '#e3ecf6'); $cy += 12; }
    for ($i = 0; $i < 3; $i++) $box($bx + 5, $cy + $i * 8, $bw - 10 - $i * 8, 4, $soft, 2);
    $foot = $y + $h - 5;
    if ($l['pay_step'] === 'save') { $box($bx + 5, $foot - 11, ($bw - 13) / 2, 11, $act); $box($bx + 8 + ($bw - 13) / 2, $foot - 11, ($bw - 13) / 2, 11, $pay); $foot -= 15; }
    elseif ($l['pay_step'] === true) { $box($bx + 5, $foot - 11, $bw - 10, 11, $pay); $foot -= 15; }
    elseif ($l['pay_step'] === false) { for ($i = 0; $i < 3; $i++) $box($bx + 5 + $i * ($bw - 8) / 3, $foot - 11, ($bw - 8) / 3 - 2, 11, $pay); $foot -= 15; }
    if ($l['actions'] === 'basket') { for ($i = 0; $i < 3; $i++) $box($bx + 5 + $i * ($bw - 8) / 3, $foot - 8, ($bw - 8) / 3 - 2, 8, $act); $foot -= 12; }
    if ($l['keypad'] === 'basket') for ($i = 0; $i < 9; $i++) $box($bx + 5 + ($i % 3) * ($bw - 8) / 3, $foot - 24 + intdiv($i, 3) * 8, ($bw - 8) / 3 - 2, 6, $soft, 2);
    $py = $y; $ph = $h;
    if ($l['search'] === 'products') { $box($px, $py, $pw, 9, '#e3ecf6'); $py += 13; $ph -= 13; }
    if ($l['categories'] === 'top' || $l['categories'] === 'bottom') { for ($i = 0; $i < 4; $i++) $box($px + $i * $pw / 4, $l['categories'] === 'top' ? $py : $py + $ph - 8, $pw / 4 - 4, 8, $act); $ph -= 12; if ($l['categories'] === 'top') $py += 12; }
    if ($l['categories'] === 'left') { for ($i = 0; $i < 5; $i++) $box($px, $py + $i * 12, 24, 8, $act); $px += 29; $pw -= 29; }
    if ($l['products'] === 'list') { for ($i = 0; $i < floor($ph / 11); $i++) $box($px, $py + $i * 11, $pw, 7, $soft, 2); }
    elseif ($l['products'] === 'tiles') { $n = $l['big_tiles'] ? 3 : 4; $t = $l['big_tiles'] ? 25 : 18; for ($k = 0; $k < floor(($ph + 4) / ($t + 4)); $k++) for ($i = 0; $i < $n; $i++) $box($px + $i * $pw / $n, $py + $k * ($t + 4), $pw / $n - 4, $t, $soft); }
@endphp
<svg class="ly-pic" viewBox="0 0 240 140" aria-hidden="true"><rect width="240" height="140" fill="#eef4fb"/>{!! $o !!}</svg>
