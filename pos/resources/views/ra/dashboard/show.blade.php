@extends('ra.layout')
@section('title','Dashboard')
@section('topbar','Shop overview')
@section('content')
@include('ra.dashboard._style')
@php
    $W = \App\Services\Reports\RaShopDashboard::WIDGETS;
    $gbp = fn ($p) => \App\Services\Reports\RaShopReports::show((int) $p, 'money');
    $day = fn ($d) => \Carbon\Carbon::parse($d)->format('j M Y');
    $when = $day($from).($from === $to ? '' : ' to '.$day($to));
    $link = fn ($k) => $reports ? route('ra.reports.view', array_filter(['report' => $k, 'from' => $from, 'to' => $to, 'branch' => $branch])) : null;
    $of = ['types' => 'types', 'payments' => 'payments', 'days' => 'revenue'];
@endphp
<style>
.db-w{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:start}.db-c{border:1px solid var(--stroke);border-radius:16px;background:#fff;padding:14px 18px 18px;min-width:0}.db-c.wide{grid-column:1/-1}.db-c.drag{opacity:.45}.db-c.over{border-color:var(--brand);box-shadow:0 0 0 2px var(--brand)}
.db-hd{display:flex;align-items:center;gap:4px}.db-hd h2{flex:1;font-size:16.5px;margin:0;min-width:0}.db-hd button{border:0;background:none;color:#4a6078;min-width:36px;min-height:36px;border-radius:8px;font-size:15px;cursor:pointer}.db-hd button:hover{background:#edf4fc}.db-hd button:focus-visible{outline:3px solid #1668c0}.db-hd .grip{cursor:grab;touch-action:none}
.db-c.shut{padding-bottom:14px}.db-c.shut .db-bd{display:none}.db-bd{padding-top:6px}.db-l{list-style:none;margin:0;padding:0}.db-l li{display:flex;justify-content:space-between;gap:12px;padding:9px 0;border-top:1px solid var(--stroke);font-size:14px}.db-l li:first-child{border:0}.db-l span{color:#4a6078;font-size:13px}.db-l b{display:block;overflow-wrap:anywhere}
.d2{display:flex;align-items:flex-end;gap:4px;height:180px;border-bottom:1px solid #c9d8e8;margin-top:22px}.d2 div{flex:1 1 0;min-width:0;height:100%;display:flex;align-items:flex-end;justify-content:center;gap:2px;position:relative}.d2 i{flex:0 1 14px;border-radius:4px 4px 0 0;min-height:1px}.d2 div:hover,.d2 div:focus{background:#edf4fc}.d2 span{display:none;position:absolute;bottom:100%;left:50%;transform:translateX(-50%);background:#122c49;color:#fff;font-size:12px;line-height:1.5;padding:5px 9px;border-radius:7px;white-space:nowrap;z-index:3}.d2 div:hover span,.d2 div:focus span{display:block}.d2 div:nth-child(-n+3) span{left:0;transform:none}.d2 div:nth-last-child(-n+3) span{left:auto;right:0;transform:none}
.d2-k{display:flex;gap:16px;font-size:13px;color:#33516f;margin:8px 0 0}.d2-k i{display:inline-block;width:11px;height:11px;border-radius:3px;margin-right:6px}
.db-hide{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:18px;font-size:14px}@media(max-width:820px){.db-w{grid-template-columns:minmax(0,1fr)}}
</style>
@include('ra.dashboard._tabs')
<div class="pagehead"><div><h1>Dashboard</h1><p class="sub">{{ $when }}{{ $branch ? ', '.$branches[$branch] : '' }}{{ $staff ? ', sales by '.$people[$staff] : '' }}</p></div></div>
@include('ra.dashboard._filter', ['route' => 'ra.dashboard'])
<section class="db-tiles" aria-label="Figures">@foreach($tiles as $k => [$l, $v, $hint])@php($was = $k === 'owed_all' ? null : ($before[$k][1] ?? null))<div class="db-tile"><span class="l">{{ $l }}</span><strong>{{ $gbp($v) }}</strong><small>{{ $hint }}</small>@if($was !== null)<small>{{ $gbp($was) }} {{ $from === $to ? 'the day before' : 'the time before' }}</small>@endif</div>@endforeach</section>
@if($staff)<p class="tiny" style="margin:-6px 0 18px">Expenses, repair invoices, net profit and money owed belong to the whole shop, so they are left out for one person.</p>@endif
@if($progress)<section class="card" aria-labelledby="db-t"><div style="display:flex;justify-content:space-between;gap:12px;align-items:baseline"><h2 id="db-t">Targets for {{ now('Europe/London')->format('F') }}</h2><a href="{{ route('ra.dashboard.targets') }}">All targets</a></div><div class="tg-g">@foreach($goals as $k => $goal)@if($k !== 'customers' || !$branch)@include('ra.dashboard._goal', ['done' => $progress[$k]])@endif @endforeach</div></section>@endif
<div class="db-w" id="db-w">
@foreach($widgets as $k => $w)
<section class="db-c {{ $W[$k][1] ? 'wide' : '' }} {{ in_array($k, $layout['closed'], true) ? 'shut' : '' }}" data-w="{{ $k }}" aria-labelledby="w-{{ $k }}"><div class="db-hd"><button type="button" class="grip" data-grip title="Drag to move. Arrow keys also work" aria-label="Move {{ $W[$k][0] }}. Use the arrow keys">⠿</button><h2 id="w-{{ $k }}">{{ $W[$k][0] }}</h2>
<button type="button" data-shut aria-expanded="{{ in_array($k, $layout['closed'], true) ? 'false' : 'true' }}" aria-label="Open or close {{ $W[$k][0] }}">{{ in_array($k, $layout['closed'], true) ? '▸' : '▾' }}</button><button type="button" data-hide title="Hide" aria-label="Hide {{ $W[$k][0] }}">✕</button></div>
<div class="db-bd">
@if($k === 'stock')
    @if($w['rows'])<ul class="db-l">@foreach($w['rows'] as $x)<li><div><b>{{ $x->name }}</b><span>{{ $x->branch }}</span></div><div style="text-align:right"><b>{{ $x->n }} left</b><span>Reorder at {{ $x->least }}</span></div></li>@endforeach</ul>@if($w['count'] > 8)<p class="tiny">{{ $w['count'] - 8 }} more.</p>@endif
    @else<p class="empty">Nothing is low. Set a reorder level on a product to see it here.</p>@endif
    @if($w['rows'] && \App\Services\RaBuying::enabled((int) auth()->user()->ra_shop_id))<a class="tiny" href="{{ route('ra.buying.low') }}">Order more</a> · @endif
    @if(Route::has('ra.stock.index'))<a class="tiny" href="{{ route('ra.stock.index') }}#low-stock-alerts">Reorder levels</a>@endif
@elseif($k === 'due')
    @if($w['rows'])<ul class="db-l">@foreach($w['rows'] as $x)@php($late = substr($x->due_date, 0, 10) < $w['today'])<li><div><b><a href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($x->id)) }}">#RA-R{{ $x->id }} {{ trim($x->device_brand.' '.$x->device_model) }}</a></b><span>{{ $x->name ?: 'No customer' }}</span></div><div style="text-align:right"><b @style(['color:#94231f' => $late])>{{ $late ? 'Late' : 'Today' }}</b><span>{{ $day($x->due_date) }}</span></div></li>@endforeach</ul>@if($w['count'] > 8)<p class="tiny">{{ $w['count'] - 8 }} more.</p>@endif
    @else<p class="empty">No repairs are due today or late.</p>@endif
@elseif(count($w['rows']) === 0)<p class="empty">Nothing recorded for these dates.</p>
@elseif($k === 'cost')
    @php($mx = max(1, max(array_map(fn ($x) => max($x[1], $x[2]), $w['rows']))))
    <p class="d2-k"><span><i style="background:#2a78d6"></i>Sales before VAT</span><span><i style="background:#eb6834"></i>Cost of items</span></p>
    <div class="d2" role="group" aria-label="Sales and cost">@foreach($w['rows'] as [$l, $a, $b])<div tabindex="0" aria-label="{{ $l }}: sales {{ $gbp($a) }}, cost {{ $gbp($b) }}"><i style="background:#2a78d6;height:{{ round(max(0, $a) * 100 / $mx, 2) }}%"></i><i style="background:#eb6834;height:{{ round(max(0, $b) * 100 / $mx, 2) }}%"></i><span>{{ $l }}<br>Sales {{ $gbp($a) }}<br>Cost {{ $gbp($b) }}</span></div>@endforeach</div>
    <div class="rc-ends" style="display:flex;justify-content:space-between;font-size:12px;color:#56697e;margin:5px 0 0"><span>{{ $w['rows'][0][0] }}</span><span>Highest: {{ $gbp($mx) }}</span><span>{{ end($w['rows'])[0] }}</span></div>
@else
    @include('ra.reports._chart', ['chart' => $w['rows'], 'title' => $W[$k][0], 'across' => $k !== 'days'])
@endif
@if(isset($of[$k]) && count($w['rows']))
    <details class="tiny" style="margin-top:10px"><summary>Show the figures</summary><table style="min-width:0"><tbody>@foreach($w['rows'] as $x)<tr><td>{{ $x[0] }}</td><td class="rp-num">{{ $gbp($x[1]) }}</td></tr>@endforeach</tbody></table></details>
    @if($link($of[$k]))@php($rq = $k === 'days' ? array_filter(['report' => 'revenue', 'from' => \Carbon\Carbon::parse($to)->subDays(29)->toDateString(), 'to' => $to, 'branch' => $branch]) : null)<p class="tiny" style="margin:8px 0 0"><a href="{{ $rq ? route('ra.reports.view', $rq) : $link($of[$k]) }}">Full report</a>@if($rq) · <a href="{{ route('ra.reports.view', $rq + ['format' => 'csv']) }}">Download</a>@endif</p>@endif
@endif
</div></section>
@endforeach
</div>
<p class="tiny" id="db-say" role="status"></p>
<form class="db-hide" method="POST" action="{{ route('ra.dashboard.layout') }}" id="db-f">@csrf
@if($layout['hidden'])<span>Hidden:</span>@foreach($layout['hidden'] as $k)<button type="button" class="btn light small" data-back="{{ $k }}">Show {{ lcfirst($W[$k][0]) }}</button>@endforeach @endif
<button class="btn light small" name="reset" value="1">Back to the first arrangement</button></form>
<script>
(()=>{
 const box=document.getElementById('db-w'),say=document.getElementById('db-say'),token=document.querySelector('#db-f [name=_token]').value;let hidden=@json($layout['hidden']),drag=null;
 const cards=()=>[...box.querySelectorAll('[data-w]')];
 async function save(then){const order=cards().map(c=>c.dataset.w).concat(hidden.filter(h=>!cards().some(c=>c.dataset.w===h)));
  try{const r=await fetch(@json(route('ra.dashboard.layout')),{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token},body:JSON.stringify({order,closed:cards().filter(c=>c.classList.contains('shut')).map(c=>c.dataset.w),hidden})});if(!r.ok)throw 0;say.textContent='Saved.';then&&then();}catch(e){say.textContent='That was not saved. Try again.';}}
 box.addEventListener('click',e=>{const c=e.target.closest('[data-w]');if(!c)return;const s=e.target.closest('[data-shut]');
  if(s){const shut=c.classList.toggle('shut');s.setAttribute('aria-expanded',shut?'false':'true');s.textContent=shut?'▸':'▾';save();}
  else if(e.target.closest('[data-hide]')){hidden.push(c.dataset.w);c.remove();save(()=>location.reload());}});
 document.querySelectorAll('[data-back]').forEach(b=>b.addEventListener('click',()=>{hidden=hidden.filter(h=>h!==b.dataset.back);const k=b.dataset.back;const ph=document.createElement('i');ph.dataset.w=k;ph.hidden=true;box.append(ph);save(()=>location.reload());}));
 box.addEventListener('keydown',e=>{const g=e.target.closest('[data-grip]');if(!g)return;const c=g.closest('[data-w]'),up=['ArrowUp','ArrowLeft'].includes(e.key),down=['ArrowDown','ArrowRight'].includes(e.key);if(!up&&!down)return;e.preventDefault();const to=up?c.previousElementSibling:c.nextElementSibling;if(!to)return;up?to.before(c):to.after(c);g.focus();save();});
 // Mouse and touch: hold the handle and move over another box.
 box.addEventListener('pointerdown',e=>{const g=e.target.closest('[data-grip]');if(!g||e.button)return;drag=g.closest('[data-w]');drag.classList.add('drag');g.setPointerCapture(e.pointerId);});
 box.addEventListener('pointermove',e=>{if(!drag)return;const t=document.elementFromPoint(e.clientX,e.clientY)?.closest('[data-w]');cards().forEach(c=>c.classList.toggle('over',c===t&&c!==drag));});
 const drop=e=>{if(!drag)return;const t=cards().find(c=>c.classList.contains('over')),d=drag;drag=null;d.classList.remove('drag');if(!t)return;t.classList.remove('over');if(e.type==='pointercancel')return;const all=cards();all.indexOf(d)<all.indexOf(t)?t.after(d):t.before(d);save();};
 box.addEventListener('pointerup',drop);box.addEventListener('pointercancel',drop);
})();
</script>
@endsection
