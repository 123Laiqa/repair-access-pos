{{-- One chart. $kind: line, bar, doughnut or pie. $title. Over time: $points = [label], $series = [name => [pence]]. Shares: $parts = [name => pence]. The table beside it has the same numbers. --}}
@php
$inks = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#8b98a5']; $mo = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p);
$time = in_array($kind, ['line', 'bar'], true); $id = 'ch'.substr(md5($title.$kind), 0, 6);
if ($time) {
    $n = count($points); $top = max(1, ...array_merge([1], ...array_map('array_values', array_values($series))));
    $step = 10 ** floor(log10($top)); foreach ([1, 2, 2.5, 5, 10] as $s) if ($s * $step >= $top) { $top = $s * $step; break; }
    $W = 640; $H = 230; $L = 66; $B = 26; $w = ($W - $L - 10) / max(1, $n); $x = fn ($i) => round($L + $w * ($i + .5), 1); $y = fn ($p) => round(12 + ($H - $B - 12) * (1 - max(0, $p) / $top), 1);
    $every = max(1, (int) ceil($n / 7)); $short = fn ($p) => '£'.($p >= 100000000 ? round($p / 100000000, 1).'m' : ($p >= 100000 ? round($p / 100000, 1).'k' : number_format($p / 100)));
} else {
    // Five shares at most, and the rest together, so every colour can be told apart.
    $parts = array_filter($parts, fn ($p) => $p > 0); arsort($parts); if (count($parts) > 6) $parts = array_slice($parts, 0, 5, true) + ['Everything else' => array_sum(array_slice($parts, 5))];
    $all = array_sum($parts); $at = 0; $R = 90; $r = $kind === 'pie' ? 0 : 56;
    $dot = fn ($a, $q) => round(100 + $q * sin($a * 2 * M_PI), 2).' '.round(100 - $q * cos($a * 2 * M_PI), 2);
}
@endphp
@once<style>.ch{position:relative;margin:4px 0 14px}.ch svg{display:block;width:100%;max-width:820px;height:auto;overflow:visible}.ch text{fill:#5b6b7b;font-size:12px}.ch-g{stroke:#e3ebf3}.ch-key{display:flex;gap:14px;flex-wrap:wrap;font-size:13px;margin:0 0 6px;padding:0;list-style:none}.ch-key i{display:inline-block;width:11px;height:11px;border-radius:3px;margin-right:6px}.ch-hit{fill:transparent;outline:none}.ch-hit:is(:hover,:focus){fill:rgba(37,125,224,.08)}.ch-tip{position:absolute;top:0;background:#13263c;color:#fff;border-radius:8px;padding:6px 10px;font-size:13px;pointer-events:none;z-index:2;transform:translate(-50%,-100%);white-space:pre}.ch-tip[hidden]{display:none}.ch-pie{max-width:640px;display:grid;grid-template-columns:200px minmax(0,1fr);gap:22px;align-items:center}.ch-pie .ch-key{flex-direction:column;gap:8px;font-size:14px}.ch-pie .ch-key li{display:flex;align-items:center}.ch-pie .ch-key b{margin-left:auto;padding-left:12px}@media(max-width:560px){.ch-t text{font-size:22px}.ch-t .ch-x{transform:translateY(12px)}.ch-t .ch-odd{display:none}.ch-t circle{r:7px}.ch-t polyline{stroke-width:4px}.ch-pie{grid-template-columns:1fr}.ch-pie svg{max-width:200px;margin:auto}}</style>@endonce
@if($time ? $n > 0 : $all > 0)<div class="ch" id="{{ $id }}">
@if($time)@if(count($series) > 1)<ul class="ch-key">@foreach(array_keys($series) as $i => $name)<li><i style="background:{{ $inks[$i] }}"></i>{{ $name }}</li>@endforeach</ul>@endif
<svg class="ch-t" viewBox="0 0 {{ $W }} {{ $H }}" role="group" aria-label="{{ $title }}">
@foreach([0, .5, 1] as $g)<line class="ch-g" x1="{{ $L }}" x2="{{ $W - 10 }}" y1="{{ $y($top * $g) }}" y2="{{ $y($top * $g) }}"/><text x="{{ $L - 8 }}" y="{{ $y($top * $g) + 4 }}" text-anchor="end">{{ $short($top * $g) }}</text>@endforeach
@foreach($points as $i => $p)@if($i % $every === 0)<text @class(['ch-x', 'ch-odd' => intdiv($i, $every) % 2]) x="{{ $x($i) }}" y="{{ $H - 6 }}" text-anchor="middle">{{ $p }}</text>@endif @endforeach
@foreach(array_values($series) as $k => $v)@php $v = array_values($v); @endphp
@if($kind === 'line')@if($n > 1)<polyline fill="none" stroke="{{ $inks[$k] }}" stroke-width="2" stroke-linejoin="round" points="{{ implode(' ', array_map(fn ($i) => $x($i).','.$y($v[$i]), array_keys($v))) }}"/>@endif
@if($n <= 24)@foreach($v as $i => $p)<circle cx="{{ $x($i) }}" cy="{{ $y($p) }}" r="4" fill="{{ $inks[$k] }}" stroke="#fff" stroke-width="2"/>@endforeach @endif
@else @php $bw = min(26, max(2, ($w - 6) / count($series) - 2)); @endphp
@foreach($v as $i => $p)@if($p > 0)<rect x="{{ round($x($i) - (count($series) * ($bw + 2) - 2) / 2 + $k * ($bw + 2), 1) }}" y="{{ $y($p) }}" width="{{ round($bw, 1) }}" height="{{ round($y(0) - $y($p), 1) }}" rx="{{ min(4, $bw / 3) }}" fill="{{ $inks[$k] }}"/>@endif @endforeach @endif @endforeach
@foreach($points as $i => $p)<rect class="ch-hit" tabindex="0" x="{{ round($L + $w * $i, 1) }}" y="6" width="{{ round($w, 1) }}" height="{{ $H - $B - 6 }}" data-t="{{ $p.implode('', array_map(fn ($name) => "\n".(count($series) > 1 ? $name.': ' : '').$mo(array_values($series[$name])[$i]), array_keys($series))) }}" aria-label="{{ $p.' '.implode(', ', array_map(fn ($name) => $name.' '.$mo(array_values($series[$name])[$i]), array_keys($series))) }}"/>@endforeach</svg>
@else<div class="ch-pie"><svg viewBox="0 0 200 200" role="group" aria-label="{{ $title }}">
@foreach($parts as $name => $p)@php $a = $at; $at = $b = $a + $p / $all; $big = $b - $a > .5 ? 1 : 0; $ink = $name === 'Everything else' ? $inks[5] : $inks[$loop->index % 6]; $say = "$name: ".$mo($p).', '.round($p / $all * 100, 1).'%'; @endphp
@if(count($parts) === 1)<circle cx="100" cy="100" r="{{ ($R + $r) / 2 }}" fill="none" stroke="{{ $ink }}" stroke-width="{{ $R - $r }}" tabindex="0" data-t="{{ $say }}" aria-label="{{ $say }}"/>
@else<path d="M{{ $dot($a, $R) }}A{{ $R }} {{ $R }} 0 {{ $big }} 1 {{ $dot($b, $R) }}L{{ $r ? $dot($b, $r)."A$r $r 0 $big 0 ".$dot($a, $r) : '100 100' }}Z" fill="{{ $ink }}" stroke="#fff" stroke-width="2" tabindex="0" data-t="{{ $say }}" aria-label="{{ $say }}"/>@endif @endforeach
@if($r)<text x="100" y="105" text-anchor="middle" style="font-size:16px;font-weight:700;fill:#13263c">{{ $mo($all) }}</text>@endif</svg>
<ul class="ch-key">@foreach($parts as $name => $p)<li><i style="background:{{ $name === 'Everything else' ? $inks[5] : $inks[$loop->index % 6] }}"></i>{{ $name }}<b>{{ $mo($p) }}</b></li>@endforeach</ul></div>@endif
<span class="ch-tip" hidden></span></div>
<script>(function(){var b=document.getElementById('{{ $id }}'),t=b.querySelector('.ch-tip');function s(e){var i=e.target.closest('[data-t]');if(!i){t.hidden=true;return}t.textContent=i.dataset.t;t.hidden=false;var r=i.getBoundingClientRect(),o=b.getBoundingClientRect(),w=t.offsetWidth/2;t.style.left=Math.max(w,Math.min(o.width-w,r.left-o.left+r.width/2))+'px';t.style.top=Math.max(t.offsetHeight,r.top-o.top+({{ $time ? 34 : 'r.height/2' }}))+'px'}['mouseover','focusin','click'].forEach(function(n){b.addEventListener(n,s)});['mouseleave','focusout'].forEach(function(n){b.addEventListener(n,function(){t.hidden=true})})})()</script>@endif
