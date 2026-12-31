{{-- The Activity report on a receipt printer. A narrow roll has no room for columns, so each line is a few short lines. --}}
@php $T = \App\Services\Phones\PhoneTrade::class; $most = 300; $d = fn ($v) => \Carbon\Carbon::parse($v)->format('d M Y'); @endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>{{ $title ?? \App\Services\Phones\PhoneReports::FORMS[$form] }}</title>
<style>@page{size:80mm auto;margin:3mm}*{box-sizing:border-box}body{margin:0 auto;width:74mm;max-width:100%;font:12px/1.35 Arial,sans-serif;color:#000;background:#fff}h1{font-size:15px;margin:0}p{margin:0}.c{text-align:center;margin-bottom:8px}.x{border-top:1px dashed #000;padding:5px 0;break-inside:avoid;overflow-wrap:anywhere}.l{display:flex;justify-content:space-between;gap:8px}.l b{white-space:nowrap}.t{border-top:2px solid #000;padding-top:6px;font-weight:700}@media screen{body{padding:12px 0}}</style></head><body>
<div class="c"><h1>{{ $shop }}</h1><p>{{ $title ?? \App\Services\Phones\PhoneReports::FORMS[$form] }}</p><p>{{ $dates ?? $d($from).($to !== $from ? ' to '.$d($to) : '') }}</p></div>
@forelse($rows->take($most) as $r)<div class="x"><p>{{ implode(' · ', array_filter(array_map(fn ($c, $i) => is_int($c) || in_array($i, $sum) ? '' : trim((string) $c), $r, array_keys($r)), 'strlen')) }}</p>
@foreach($r as $i => $c)@if((is_int($c) || in_array($i, $sum)) && (string) $c !== '')<p class="l"><span>{{ $heads[$i] }}</span><b>{{ is_int($c) ? $T::money($c) : $c }}</b></p>@endif @endforeach</div>
@empty<p class="x">Nothing in these dates.</p>@endforelse
@if($rows->isNotEmpty())<div class="t"><p>Total</p>@foreach($sum as $i)@continue(isset($totalWord) && $rows->contains(fn ($r) => $r[$i] === null))<p class="l"><span>{{ $heads[$i] }}</span><b>{{ $rows->contains(fn ($r) => is_int($r[$i])) ? $T::money((int) $rows->sum(fn ($r) => (int) $r[$i])) : $rows->sum(fn ($r) => (int) $r[$i]) }}</b></p>@endforeach</div>@endif
@if($rows->count() > $most)<p>First {{ $most }} of {{ $rows->count() }} lines. The totals are for all of them.</p>@endif
<p style="margin-top:8px">Printed {{ now('Europe/London')->format('d M Y H:i') }}</p>
<script>addEventListener('load',function(){print()})</script></body></html>
