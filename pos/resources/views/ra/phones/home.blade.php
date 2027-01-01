@extends('ra.layout')
@section('title', 'Dashboard')
@section('topbar', 'Dashboard')
@section('content')
@php
$m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); $max = max(1, ...array_column($over, 1)); $all = array_sum(array_column($over, 1)); $n = array_sum(array_column($over, 2)); $most = max(1, (int) $top->max('n')); $every = max(1, (int) ceil(count($over) / 7));
$showRefunds = array_sum(array_column($over, 3)) > 0;
if ($showRefunds) $max = max($max, ...array_column($over, 3));
$steps = ['unprocessed' => 'Unprocessed', 'technician' => 'Repair', 'qc' => 'QC', 'in_stock' => 'Stock'];
// A shop that is matched to its old POS sees that page's words and order (OldDashboard). Everybody else sees ours, as before.
$O = \App\Services\Phones\OldDashboard::class; $me = auth()->user(); $old = $O::on($me); $say = fn (string $ours, string $part = 'home') => $O::say($me, $ours, $part);
$sum = $m($all).' from '.number_format($n).' '.($n === 1 ? 'sale' : 'sales').', before returns'; $now = now('Europe/London')->format('Y-m-d');
// The two links go to reports, which a manager only has with the owner's tick.
$see = $old && \App\Services\Phones\PhoneRules::may($me, 'reports'); $fix = $see && \App\Services\Phones\PhoneRepairs::on();
$fold = fn (int $i) => '<button type="button" class="hm-c ph-hide" title="'.e($O::MORE['fold']).'" aria-label="'.e($O::MORE['fold']).'" aria-expanded="true" aria-controls="hm-b'.$i.'"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>';
@endphp
@if($old)<div class="pagehead"><div><h1>{{ $O::title($me, 'Dashboard') }}</h1><form method="get" class="ph-row ph-hide" style="margin-top:12px"><div class="field"><label class="sr-only" for="h-f">From</label><input id="h-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label class="sr-only" for="h-t">To</label><input id="h-t" type="date" name="to" value="{{ $to }}"></div><button class="btn soft">Show</button></form></div></div>
@else<div class="pagehead"><div><h1>Dashboard</h1></div><form method="get" class="ph-row ph-hide"><div class="field"><label for="h-f">From</label><input id="h-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="h-t">To</label><input id="h-t" type="date" name="to" value="{{ $to }}"></div><button class="btn soft">Show</button></form></div>
@endif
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
@if($showRefunds)
.hm-bars i:before{content:'';width:100%;max-width:34px;height:var(--refund);background:#b64b23;border-radius:4px 4px 0 0}
@endif
@if($old).hm-h{display:flex;align-items:center;gap:12px}.hm-h h2{margin:0 auto 0 0;min-width:0}.hm-h a{font-weight:600;text-align:right}.hm-c{flex:none;display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;padding:0;border:1px solid var(--stroke);border-radius:9px;background:#fff;color:var(--ink);cursor:pointer}.hm-c:hover{border-color:var(--brand);background:#f3f8fd}.hm-c[aria-expanded=false] svg{transform:rotate(-90deg)}.hm-b[hidden]{display:none}
.hm-y{font-size:12px;color:var(--muted);margin-top:12px}.hm-y+.hm-bars{margin-top:4px}.hm-key{display:flex;justify-content:center;gap:16px;flex-wrap:wrap;list-style:none;margin:10px 0;padding:0;font-size:13px}.hm-key i{display:inline-block;width:11px;height:11px;border-radius:3px;background:#1f7ae0;margin-right:6px}
.hm-top .hm-ax{font-size:12px;font-weight:700;color:var(--muted)}.hm-3 span,.hm-4 span{display:block}
.hm-t{margin:26px 0 0;font-size:15px;letter-spacing:.04em;color:var(--muted)}.hm-4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:12px}.hm-4 a{display:block;border:1px solid var(--stroke);border-radius:12px;padding:13px;background:#fff;color:var(--ink);text-decoration:none;min-width:0}.hm-4 a:hover{border-color:var(--brand);background:#f3f8fd}.hm-4 strong{display:block;font-size:23px;line-height:1.2;overflow-wrap:anywhere}
@media(max-width:900px){.hm-4{grid-template-columns:1fr 1fr}}@media(max-width:700px){.hm-c{width:44px;height:44px}}
@endif
</style>
@if($see)
<div class="actions ph-hide">
@foreach(['sales' => 'Sales', 'items' => 'Top items'] as $chart => $label)
<a class="btn soft" href="{{ route('ra.phones.home', compact('from', 'to', 'chart')) }}">{{ $label }} CSV</a>
@endforeach
</div>
@endif
<div class="hm">
<div class="card">@if($old)<div class="hm-h"><h2>{{ $say('Sales') }}</h2>@if($see)<a class="ph-hide" href="{{ route('ra.phones.activity', ['from' => $now, 'to' => $now]) }}" title="{{ $O::MORE['today_title'] }}">{{ $O::MORE['today'] }}</a>@endif {!! $fold(1) !!}</div><div class="hm-b" id="hm-b1"><div class="hm-y">{{ $O::MORE['amount'] }}</div>@else<h2>Sales</h2><div>{{ $sum }}</div>
@endif
<div class="hm-bars" role="group" aria-label="Sales {{ $months ? 'each month' : 'each day' }}">@foreach($over as $x)@php $detail = $showRefunds ? ' · Repair refunds '.$m($x[3]) : ''; @endphp<i tabindex="0" style="@if($showRefunds)--refund:{{ $x[3] ? max(1, round($x[3] / $max * 100, 1)) : 0 }}%;@endif--h:{{ $x[1] ? max(1, round($x[1] / $max * 100, 1)) : 0 }}%" aria-label="{{ $x[0] }}: {{ $m($x[1]) }}, {{ $x[2] }} sales{{ $detail }}" data-t="{{ $x[0] }}: {{ $m($x[1]) }}, {{ $x[2] }} {{ $x[2] === 1 ? 'sale' : 'sales' }}{{ $detail }}"></i>@endforeach<span class="hm-tip" hidden></span></div>
<div class="hm-x" aria-hidden="true">@foreach($over as $i => $x)<span>{{ $i % $every === 0 ? ($months ? $x[0] : substr($x[0], 4)) : '' }}</span>@endforeach</div>
@if($old)<ul class="hm-key">@if($showRefunds)<li><i style="background:#b64b23"></i>Repair refunds</li>@endif<li><i></i>{{ $O::MORE['sales'] }}</li></ul><div>{{ $sum }}</div>@if($showRefunds)<p class="tiny">Completed refunds on repair-only returns, by refund date. Mixed returns are excluded.</p>@endif @endif
<details class="ph-hide" style="margin-top:12px"><summary>Show as a table</summary><div class="table-wrap" style="max-height:260px;overflow:auto"><table class="ph-list"><thead><tr><th>{{ $months ? 'Month' : 'Day' }}</th><th class="ph-num">Sales</th><th class="ph-num">Total</th>@if($showRefunds)<th class="ph-num">Repair refunds</th>@endif</tr></thead><tbody>@foreach($over as $x)<tr><td>{{ $x[0] }}</td><td class="ph-num">{{ $x[2] }}</td><td class="ph-num">{{ $m($x[1]) }}</td>@if($showRefunds)<td class="ph-num">{{ $m($x[3]) }}</td>@endif</tr>@endforeach</tbody></table></div></details>@if($old)</div>@endif</div>
<div class="card">@if($old)<div class="hm-h"><h2>{{ $say('Top selling') }}</h2>{!! $fold(2) !!}</div><div class="hm-b" id="hm-b2">@else<h2>Top selling</h2><div>How many sold</div>@endif
@if($top->isEmpty())<p>Nothing sold in these dates.</p>@else<div class="hm-top">@if($old)<div class="hm-ax"><span>{{ $O::MORE['item'] }}</span><span>{{ $say('How many sold') }}</span></div>@endif
@foreach($top as $t)<div><span>{{ $t->name }}</span><b style="width:{{ round($t->n / $most * 100, 1) }}%"></b><em>{{ number_format($t->n) }}</em></div>@endforeach</div>@endif
@if($old)</div>@endif</div>
<div class="card">@if($old)<div class="hm-h"><h2>{{ $say('Repairs today') }}</h2>@if($fix)<a class="ph-hide" href="{{ route('ra.phones.repairs.report', 'days') }}">{{ $O::MORE['report'] }}</a>@endif {!! $fold(3) !!}</div><div class="hm-b" id="hm-b3"><div class="hm-3">@foreach($repairs as [$w, $v, $p])<a href="{{ route('ra.repairs', $p) }}"><span>{{ $say($w, 'repairs') }}</span><strong>{{ $v }}</strong></a>@endforeach</div></div>
@else<h2>Repairs today</h2><div class="hm-3">@foreach($repairs as [$w, $v, $p])<a href="{{ route('ra.repairs', $p) }}"><strong>{{ $v }}</strong>{{ $w }}</a>@endforeach</div>@endif</div>
<div class="card">@if($old)<div class="hm-h"><h2>{{ $say('Phones by place') }}</h2>{!! $fold(4) !!}</div><div class="hm-b" id="hm-b4">@else<h2>Phones by place</h2>@endif
<div class="hm-s">@foreach($steps as $k => $w)<a href="{{ route('ra.phones', ['place' => $k]) }}">{{ $say($w, 'places') }}<strong>{{ number_format($place[$k] ?? 0) }}</strong></a>@endforeach @if($place['held'] ?? 0)<a href="{{ route('ra.phones', ['place' => 'held']) }}">On hold<strong>{{ number_format($place['held']) }}</strong></a>@endif
@if($low)<a href="{{ route('ra.phones.levels', ['show' => 'low']) }}" style="background:#fdecec;border-color:#f0b9b9">Low models<strong>{{ number_format($low) }}</strong></a>@endif
<a href="{{ route('ra.phones.returns', ['kind' => 'customer']) }}">Returned in these dates<strong>{{ number_format($returned) }}</strong></a>@if(!$old)<a href="{{ route('ra.inventory') }}">Other items in stock<strong>{{ number_format($other) }}</strong></a>@endif</div>@if($old)</div>@endif</div>
</div>
@if($old)<h2 class="hm-t">{{ $O::MORE['imei'] }}</h2><div class="hm-4">@foreach($steps as $k => $w)<a href="{{ route('ra.phones', ['place' => $k]) }}"><span>{{ $say($w, 'boxes') }}</span><strong>{{ number_format($place[$k] ?? 0) }}</strong></a>@endforeach</div>
<h2 class="hm-t">{{ $O::MORE['other'] }}</h2><div class="hm-4"><a href="{{ route('ra.inventory') }}"><span>Other items in stock</span><strong>{{ number_format($other) }}</strong></a></div>
<script>document.querySelectorAll('.hm-c').forEach(function(b){b.addEventListener('click',function(){var x=document.getElementById(b.getAttribute('aria-controls'));x.hidden=!x.hidden;b.setAttribute('aria-expanded',String(!x.hidden))})})</script>
@endif
<script>(function(){var b=document.querySelector('.hm-bars'),t=b.querySelector('.hm-tip');function show(e){var i=e.target.closest('i');if(!i){t.hidden=true;return}t.textContent=i.dataset.t;t.hidden=false;var w=t.offsetWidth/2;t.style.left=Math.max(w,Math.min(b.clientWidth-w,i.offsetLeft+i.offsetWidth/2))+'px'}b.addEventListener('mouseover',show);b.addEventListener('focusin',show);b.addEventListener('click',show);b.addEventListener('mouseleave',function(){t.hidden=true});b.addEventListener('focusout',function(){t.hidden=true})})()</script>
@endsection
