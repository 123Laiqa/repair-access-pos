{{-- One series of amounts in pence. $chart = [[label, pence]], $across = true for a list of bars. The table below it holds the same figures. --}}
@php($mx = max(1, max(array_map(fn ($c) => $c[1], $chart) ?: [1])))
@php($gbp = fn ($p) => \App\Services\Reports\RaShopReports::show((int) $p, 'money'))
<style>
.rc-cols{display:flex;align-items:flex-end;gap:2px;height:170px;border-bottom:1px solid #c9d8e8;margin-top:22px;position:relative}
.rc-col{flex:1 1 0;min-width:0;height:100%;display:flex;align-items:flex-end;justify-content:center;position:relative;outline-offset:-2px}.rc-col i{display:block;width:100%;max-width:24px;background:var(--brand);border-radius:4px 4px 0 0;min-height:1px}
.rc-col:hover,.rc-col:focus{background:#edf4fc}.rc-col span,.rc-bar span.t{display:none;position:absolute;bottom:100%;left:50%;transform:translateX(-50%);background:#122c49;color:#fff;font-size:12px;padding:5px 8px;border-radius:7px;white-space:nowrap;z-index:3}
.rc-col:hover span,.rc-col:focus span{display:block}.rc-col:first-child span,.rc-col:nth-child(2) span{left:0;transform:none}.rc-col:last-child span,.rc-col:nth-last-child(2) span{left:auto;right:0;transform:none}
.rc-ends{display:flex;justify-content:space-between;font-size:12px;color:#56697e;margin:5px 0 0}.rc-top{font-size:12px;color:#56697e;margin:0}
.rc-bar{display:grid;grid-template-columns:minmax(90px,28%) 1fr auto;gap:10px;align-items:center;margin:8px 0;font-size:13.5px}.rc-bar b{font-weight:650;overflow-wrap:anywhere;color:#213c59}.rc-bar i{display:block;height:14px;background:var(--brand);border-radius:0 4px 4px 0;min-width:1px}.rc-bar em{font-style:normal;font-variant-numeric:tabular-nums;color:#213c59}
</style>
@if(!empty($across))
<div role="img" aria-label="Bar chart. The figures are in the table.">@foreach(array_slice($chart, 0, 10) as [$l, $v])<div class="rc-bar"><b>{{ $l }}</b><div><i style="width:{{ round(max(0, $v) * 100 / $mx, 2) }}%"></i></div><em>{{ $gbp($v) }}</em></div>@endforeach</div>
@else
<p class="rc-top">Highest: {{ $gbp($mx) }}</p>
<div class="rc-cols" role="group" aria-label="{{ $title ?? 'Chart' }}. The figures are in the table.">@foreach($chart as [$l, $v])<div class="rc-col" tabindex="0" aria-label="{{ $l }}: {{ $gbp($v) }}"><i style="height:{{ round(max(0, $v) * 100 / $mx, 2) }}%"></i><span>{{ $l }}: {{ $gbp($v) }}</span></div>@endforeach</div>
<div class="rc-ends"><span>{{ $chart[0][0] }}</span><span>{{ end($chart)[0] }}</span></div>
@endif
