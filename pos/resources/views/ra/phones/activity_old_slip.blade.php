{{-- The Simple Activity Report on a receipt printer ("Print Receipt"). One short line for each line of a card. --}}
@php $T = \App\Services\Phones\PhoneTrade::class; $cell = fn ($c) => is_int($c) ? $T::money($c) : (string) $c; $said = fn ($c) => $c !== null && $c !== '' && $c !== '-'; @endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>{{ $title }}</title>
<style>@page{size:80mm auto;margin:3mm}*{box-sizing:border-box}body{margin:0 auto;width:74mm;max-width:100%;font:12px/1.35 Arial,sans-serif;color:#000;background:#fff}h1{font-size:15px;margin:0}h2{font-size:13px;margin:0 0 3px}p{margin:0}.c{text-align:center;margin-bottom:8px}.x{border-top:1px dashed #000;padding:5px 0;overflow-wrap:anywhere}.l{display:flex;justify-content:space-between;gap:8px}.l b{white-space:nowrap}.g{font-weight:700;margin-top:3px}@media screen{body{padding:12px 0}}</style></head><body>
<div class="c"><h1>{{ $shop }}</h1><p>{{ $title }}</p><p>{{ $dates }}</p></div>
@if($cards['short'])<p class="x">There are too many sales in these dates to add up in one go. Choose fewer days.</p>@endif
@foreach([...$cards['left'], ...$cards['right'], ...$cards['wide']] as $card)<div class="x"><h2>{{ $card['title'] }}</h2>
@foreach($card['tables'] as $t)@foreach($t['rows'] as $r)@php $rest = array_filter(array_slice($r['c'], 1, null, true), $said); @endphp
@if(count($rest) < 2)<p @class(['l', 'g' => $r['k'] !== ''])><span>{{ $r['c'][0] }}</span><b>{{ $rest ? $cell(reset($rest)) : '' }}</b></p>
@else<p @class(['g' => $r['k'] !== ''])>{{ $r['c'][0] }}</p>@foreach($rest as $i => $c)<p class="l"><span>{{ $t['heads'][$i] }}</span><b>{{ $cell($c) }}</b></p>@endforeach @endif
@endforeach @endforeach</div>@endforeach
<p style="margin-top:8px">Printed {{ now('Europe/London')->format('d M Y H:i') }}</p>
<script>addEventListener('load',function(){print()})</script></body></html>
