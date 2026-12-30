@extends('ra.layout')
@section('title', 'Dashboard')
@section('topbar', 'Dashboard')
@section('content')
@php
$m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); $max = max(1, ...array_column($over, 1)); $all = array_sum(array_column($over, 1)); $n = array_sum(array_column($over, 2)); $most = max(1, (int) $top->max('n')); $every = max(1, (int) ceil(count($over) / 7));
$steps = ['unprocessed' => 'Unprocessed', 'technician' => 'Repair', 'qc' => 'QC', 'in_stock' => 'Stock'];
@endphp
<div class="pagehead"><div><h1>Dashboard</h1></div><form method="get" class="ph-row ph-hide"><div class="field"><label for="h-f">From</label><input id="h-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="h-t">To</label><input id="h-t" type="date" name="to" value="{{ $to }}"></div><button class="btn soft">Show</button></form></div>
@include('ra.phones._nav')
<style>
.hm{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}.hm>.card{margin:0}.hm h2{margin:0 0 4px}
.hm-bars{position:relative;display:flex;align-items:flex-end;gap:2px;height:210px;border-bottom:1px solid #b9cbdc;margin-top:14px}.hm-bars i{flex:1 1 0;height:100%;display:flex;align-items:flex-end;justify-content:center;outline-offset:-2px}.hm-bars i:after{content:'';width:100%;max-width:34px;height:var(--h);background:#1f7ae0;border-radius:4px 4px 0 0}.hm-bars i:is(:hover,:focus):after{background:#145aa9}
.hm-tip{position:absolute;top:-6px;transform:translateX(-50%);background:#13263c;color:#fff;border-radius:8px;padding:6px 10px;font-size:13px;white-space:nowrap;pointer-events:none;z-index:2}
.hm-x{display:flex;gap:2px;font-size:12px;color:var(--muted);margin-top:6px}.hm-x span{flex:1 1 0;min-width:0;overflow:visible;white-space:nowrap}
.hm-top{display:grid;gap:9px;margin-top:14px}.hm-top div{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) 44px;gap:10px;align-items:center;font-size:14px}.hm-top b{height:12px;border-radius:0 4px 4px 0;background:#1f7ae0;min-width:3px}.hm-top em{font-style:normal;font-weight:700;text-align:right}
.hm-3{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:12px}.hm-3 a,.hm-3 div,.hm-s a{display:block;border:1px solid var(--stroke);border-radius:12px;padding:13px;color:var(--ink);text-decoration:none;min-width:0}.hm-3 a:hover,.hm-s a:hover{border-color:var(--brand);background:#f3f8fd}.hm strong{display:block;font-size:23px;line-height:1.2;overflow-wrap:anywhere}
.hm-s{display:grid;gap:10px;margin-top:12px}.hm-s a{display:flex;justify-content:space-between;align-items:center;font-weight:600}
@media(max-width:900px){.hm{grid-template-columns:1fr}}@media(max-width:480px){.hm-3{grid-template-columns:1fr 1fr}}
</style>
<div class="hm">
<div class="card"><h2>Sales</h2><div>{{ $m($all) }} from {{ number_format($n) }} {{ $n === 1 ? 'sale' : 'sales' }}, before returns</div>
<div class="hm-bars" role="group" aria-label="Sales {{ $months ? 'each month' : 'each day' }}">@foreach($over as $x)<i tabindex="0" style="--h:{{ $x[1] ? max(1, round($x[1] / $max * 100, 1)) : 0 }}%" aria-label="{{ $x[0] }}: {{ $m($x[1]) }}, {{ $x[2] }} sales" data-t="{{ $x[0] }}: {{ $m($x[1]) }}, {{ $x[2] }} {{ $x[2] === 1 ? 'sale' : 'sales' }}"></i>@endforeach<span class="hm-tip" hidden></span></div>
<div class="hm-x" aria-hidden="true">@foreach($over as $i => $x)<span>{{ $i % $every === 0 ? ($months ? $x[0] : substr($x[0], 4)) : '' }}</span>@endforeach</div>
<details class="ph-hide" style="margin-top:12px"><summary>Show as a table</summary><div class="table-wrap" style="max-height:260px;overflow:auto"><table class="ph-list"><thead><tr><th>{{ $months ? 'Month' : 'Day' }}</th><th class="ph-num">Sales</th><th class="ph-num">Total</th></tr></thead><tbody>@foreach($over as $x)<tr><td>{{ $x[0] }}</td><td class="ph-num">{{ $x[2] }}</td><td class="ph-num">{{ $m($x[1]) }}</td></tr>@endforeach</tbody></table></div></details></div>
<div class="card"><h2>Top selling</h2><div>How many sold</div>@if($top->isEmpty())<p>Nothing sold in these dates.</p>@else<div class="hm-top">@foreach($top as $t)<div><span>{{ $t->name }}</span><b style="width:{{ round($t->n / $most * 100, 1) }}%"></b><em>{{ number_format($t->n) }}</em></div>@endforeach</div>@endif</div>
<div class="card"><h2>Repairs today</h2><div class="hm-3">@foreach($repairs as [$w, $v, $p])<a href="{{ route('ra.repairs', $p) }}"><strong>{{ $v }}</strong>{{ $w }}</a>@endforeach</div></div>
<div class="card"><h2>Phones by place</h2><div class="hm-s">@foreach($steps as $k => $w)<a href="{{ route('ra.phones', ['place' => $k]) }}">{{ $w }}<strong>{{ number_format($place[$k] ?? 0) }}</strong></a>@endforeach @if($place['held'] ?? 0)<a href="{{ route('ra.phones', ['place' => 'held']) }}">On hold<strong>{{ number_format($place['held']) }}</strong></a>@endif
@if($low)<a href="{{ route('ra.phones.levels', ['show' => 'low']) }}" style="background:#fdecec;border-color:#f0b9b9">Low models<strong>{{ number_format($low) }}</strong></a>@endif
<a href="{{ route('ra.phones.returns', ['kind' => 'customer']) }}">Returned in these dates<strong>{{ number_format($returned) }}</strong></a><a href="{{ route('ra.inventory') }}">Other items in stock<strong>{{ number_format($other) }}</strong></a></div></div>
</div>
<script>(function(){var b=document.querySelector('.hm-bars'),t=b.querySelector('.hm-tip');function show(e){var i=e.target.closest('i');if(!i){t.hidden=true;return}t.textContent=i.dataset.t;t.hidden=false;var w=t.offsetWidth/2;t.style.left=Math.max(w,Math.min(b.clientWidth-w,i.offsetLeft+i.offsetWidth/2))+'px'}b.addEventListener('mouseover',show);b.addEventListener('focusin',show);b.addEventListener('click',show);b.addEventListener('mouseleave',function(){t.hidden=true});b.addEventListener('focusout',function(){t.hidden=true})})()</script>
@endsection
