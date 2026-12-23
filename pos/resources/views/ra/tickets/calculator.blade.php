@extends('ra.layout')
@section('title','Repair price calculator')
@section('topbar','Repair management')
@section('content')
@php($C = \App\Services\Tickets\RaRepairCalculator::class)
@php($m = fn ($p) => ($p < 0 ? '−' : '').'£'.number_format(abs($p) / 100, 2))
<style>.rk-price{font-size:42px;font-weight:800;color:#122c49;margin:2px 0 12px;font-variant-numeric:tabular-nums}.rk-l{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-top:1px solid var(--stroke)}.rk-l b{font-variant-numeric:tabular-nums}</style>
<div class="pagehead"><div><div class="eyebrow">Repairs</div><h1>Repair price calculator</h1><p class="sub">Put in the part cost and the time. The price uses your own rates.</p></div></div>
<div class="grid two"><div class="card"><h2>This repair</h2><form method="GET" id="rk">
<div class="field"><label for="rk-p">What the part costs you (£)</label><input id="rk-p" name="part" inputmode="decimal" value="{{ $part }}" placeholder="0.00"></div>
@if($parts->isNotEmpty())<div class="field"><label for="rk-s">Or pick a part from your stock</label><input id="rk-s" list="rk-list" placeholder="Start typing a part name" autocomplete="off"><datalist id="rk-list">@foreach($parts as $p)<option value="{{ $p->name }}{{ $p->sku ? ' ('.$p->sku.')' : '' }}" data-c="{{ number_format($p->cost_pence / 100, 2, '.', '') }}"></option>@endforeach</datalist></div>@endif
<div class="field"><label for="rk-t">Time (minutes)</label><input id="rk-t" name="minutes" inputmode="numeric" value="{{ $minutes }}" placeholder="0"></div>
<button class="btn soft">Work it out</button></form></div>
<div class="card" aria-live="polite"><h2>Price to charge</h2><p class="rk-price" data-o="price">{{ $m($sum['price']) }}</p>
<div class="rk-l"><span>Part with your markup</span><b data-o="parts">{{ $m($sum['parts']) }}</b></div><div class="rk-l"><span>Labour</span><b data-o="labour">{{ $m($sum['labour']) }}</b></div>
@if($s->add_vat)<div class="rk-l"><span>VAT in the price</span><b data-o="vat">{{ $m($sum['vat']) }}</b></div>@endif
<div class="rk-l"><span>Left after the part{{ $s->add_vat ? ' and VAT' : '' }}</span><b data-o="left">{{ $m($sum['left']) }}</b></div><div class="rk-l"><span>Margin</span><b data-o="margin">{{ $sum['margin'] }}%</b></div>
<p class="tiny" data-o="least" @if(!$sum['least']) hidden @endif>Your lowest charge was used.</p></div></div>
<div class="card" id="save"><h2>Put this price in your price list</h2><form method="GET" action="{{ route('ra.tickets.calculator') }}#save" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap" id="rk-find"><input type="hidden" name="part" value="{{ $part }}"><input type="hidden" name="minutes" value="{{ $minutes }}"><div class="field" style="margin:0;flex:1;min-width:200px"><label for="rk-f">Find the repair</label><input id="rk-f" name="find" maxlength="80" value="{{ $find }}" placeholder="Model or repair name"></div><button class="btn soft">Find</button></form>
@if($find !== '')@if($services->isEmpty())<p class="empty">No repair matches that.</p>@else<form method="POST" action="{{ route('ra.tickets.calculator.apply') }}" class="form-grid" style="margin-top:16px">@csrf
<div class="field"><label for="rk-v">Repair</label><select id="rk-v" name="service_id" required><option value="">Choose a repair</option>@foreach($services as $v)<option value="{{ $v->id }}">{{ $v->device_brand }} {{ $v->device_model }}, {{ $v->repair_name }} (now {{ $m((int) $v->price_pence) }})</option>@endforeach</select></div>
<div class="field"><label for="rk-n">New price (£)</label><input id="rk-n" name="price" inputmode="decimal" required value="{{ number_format($sum['price'] / 100, 2, '.', '') }}"></div><div class="field"><label>&nbsp;</label><button class="btn">Save this price</button></div></form><p class="tiny">This changes the price in your shop and on your website if the repair shows there.</p>@endif @endif</div>
<details class="card" id="rates"><summary>Your rates</summary><form method="POST" action="{{ route('ra.tickets.calculator.save') }}" class="form-grid" style="margin-top:14px">@csrf
<div class="field"><label for="rk-h">Labour for one hour (£)</label><input id="rk-h" name="hour" inputmode="decimal" required value="{{ number_format($s->hour_pence / 100, 2, '.', '') }}"></div>
<div class="field"><label for="rk-m">Markup on parts (%)</label><input id="rk-m" name="markup" inputmode="decimal" required value="{{ $s->markup_bps / 100 }}"></div>
<div class="field"><label for="rk-x">Lowest charge (£)</label><input id="rk-x" name="least" inputmode="decimal" required value="{{ number_format($s->least_pence / 100, 2, '.', '') }}"></div>
<div class="field"><label for="rk-r">Round the price</label><select id="rk-r" name="rounding">@foreach($C::ROUNDING as $k => $v)<option value="{{ $k }}" @selected($s->rounding === $k)>{{ $v }}</option>@endforeach</select></div>
<div class="field"><label style="display:flex;gap:8px;align-items:center;min-height:44px"><input type="checkbox" name="add_vat" value="1" @checked($s->add_vat) style="width:19px;height:19px"> Add 20% VAT</label></div><div class="field"><button class="btn">Save rates</button></div></form></details>
<script>
(()=>{const f=document.getElementById('rk'),p=f.part,t=f.minutes,pick=document.getElementById('rk-s'),find=document.getElementById('rk-find');let w,n=0;
const gbp=v=>(v<0?'−':'')+'£'+(Math.abs(v)/100).toLocaleString('en-GB',{minimumFractionDigits:2,maximumFractionDigits:2});
const go=async()=>{const me=++n;find.part.value=p.value;find.minutes.value=t.value;try{const r=await fetch(f.action.split('?')[0].split('#')[0]+'?'+new URLSearchParams({part:p.value,minutes:t.value}),{headers:{Accept:'application/json'}});if(!r.ok||me!==n)return;const d=await r.json();
document.querySelectorAll('[data-o]').forEach(e=>{const k=e.dataset.o;if(k==='least')e.hidden=!d.least;else e.textContent=k==='margin'?d.margin+'%':gbp(d[k])});const np=document.getElementById('rk-n');if(np)np.value=(d.price/100).toFixed(2)}catch(x){}};
[p,t].forEach(i=>i.addEventListener('input',()=>{clearTimeout(w);w=setTimeout(go,250)}));
pick&&pick.addEventListener('input',()=>{const o=[...document.querySelectorAll('#rk-list option')].find(o=>o.value===pick.value);if(o){p.value=o.dataset.c;go()}})})();
</script>
@endsection
