@extends('ra.layout')
@section('title', 'Adjust stock')
@section('topbar', 'Stock')
@section('content')
<div class="pagehead"><div><h1>Adjust stock</h1><p class="sub">Add products to the list, check it, then save.</p></div></div>
@include('ra.stock-tools._tabs')
<form class="card" method="POST" action="{{ route('ra.stock-tools.review') }}" id="sa">@csrf
<div class="ct-f"><div class="field"><label for="sa-b">Branch</label><select id="sa-b" name="branch">@foreach($branches as $id => $n)<option value="{{ $id }}" @selected((int) old('branch', $branch) === $id)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="sa-r">Reason</label><select id="sa-r" name="reason">@foreach(\App\Services\Stock\RaStockTools::REASONS as $k => $n)<option value="{{ $k }}" @selected(old('reason') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="sa-n">Note (optional)</label><input id="sa-n" name="note" maxlength="300" value="{{ old('note') }}"></div></div>
<div class="field" style="margin-top:14px"><label for="sa-q">Find a product</label><input id="sa-q" type="search" autocomplete="off" data-camera-scan placeholder="Name, SKU or barcode" aria-describedby="sa-say"></div>
<div id="sa-found"></div><p class="tiny" id="sa-say" role="status"></p>
<div id="sa-list"></div>
<button class="btn" id="sa-go" disabled>Check the list</button></form>
<div class="card"><h2>Saved adjustments</h2>
@forelse($recent as $a)@php $ls = json_decode($a->lines, true) ?: []; $v = array_sum(array_column($ls, 'value')); @endphp
<details class="retail-details"><summary>{{ \App\Services\RaStaffHours::local($a->created_at)->format('j M Y, H:i') }}, {{ $a->branch }}: {{ \App\Services\Stock\RaStockTools::REASONS[$a->reason] ?? $a->reason }}, {{ count($ls) }} {{ count($ls) === 1 ? 'line' : 'lines' }}</summary>
<p class="tiny">By {{ $a->by_name ?? 'staff' }}. Change in value at cost: {{ $v < 0 ? '−' : '' }}£{{ number_format(abs($v) / 100, 2) }}.@if($a->note) {{ $a->note }}@endif</p>
@foreach($ls as $l)<div class="ct-row" style="grid-template-columns:minmax(0,1fr) auto"><span><b>{{ $l['name'] }}</b>@if($l['serial'])<span class="tiny">{{ $l['serial'] }}</span>@endif</span><span class="ct-num">{{ $l['from'] }} → {{ $l['to'] }}</span></div>@endforeach</details>
@empty<p>Nothing yet.</p>@endforelse
<div class="pagination">{{ $recent->links() }}</div></div>
<style>#sa-found button{display:flex;justify-content:space-between;gap:12px;width:100%;min-height:46px;padding:8px 12px;border:1px solid var(--stroke);border-radius:10px;background:#fff;text-align:left;font:inherit;color:inherit;margin:0 0 6px;cursor:pointer}#sa-found button:hover{border-color:var(--brand)}
.sa-l{display:grid;grid-template-columns:minmax(0,1.4fr) 120px minmax(0,1fr) 48px;gap:8px 12px;align-items:end;border-top:1px solid var(--stroke);padding:12px 0}.sa-l .field{margin:0}.sa-l b{overflow-wrap:anywhere}.sa-l>div:first-child{align-self:center}.sa-l button{border:0;background:none;font-size:18px;color:#8c221d;min-height:44px;cursor:pointer}
@media(max-width:600px){.sa-l{grid-template-columns:96px minmax(0,1fr) 44px}.sa-l>div:first-child{grid-column:1/-1}}</style>
<script>(()=>{const $=i=>document.getElementById(i),q=$('sa-q'),found=$('sa-found'),list=$('sa-list'),say=$('sa-say'),go=$('sa-go'),url=@json(route('ra.stock-tools.find'));let i=0,t,seq=0;
const el=(n,p={},...k)=>{const e=Object.assign(document.createElement(n),p);e.append(...k);return e;};
const add=(p,ch='',se='')=>{const same=[...list.children].find(l=>l.dataset.p==p.id);if(same&&!p.imei){same.querySelector('input[type=number]').focus();say.textContent=p.name+' is already on the list.';return;}
 const n=i++,c=el('input',{type:'number',name:`lines[${n}][change]`,required:true,min:-10000,max:10000,step:1,value:p.imei&&ch===''?1:ch,placeholder:'5 or -2',id:'sa-c'+n}),row=el('div',{className:'sa-l'});row.dataset.p=p.id;
 row.append(el('div',{},el('b',{textContent:p.name}),el('span',{className:'tiny',textContent:' '+p.sku+(p.n===undefined?'':' · '+p.n+' in stock'),style:'display:block'}),el('input',{type:'hidden',name:`lines[${n}][product]`,value:p.id})),el('div',{className:'field'},el('label',{htmlFor:'sa-c'+n,textContent:'Add or take away'}),c));
 const s=el('div',{className:'field'});if(p.imei)s.append(el('label',{htmlFor:'sa-s'+n,textContent:'IMEI or serial'}),el('input',{id:'sa-s'+n,name:`lines[${n}][serial]`,maxLength:120,required:true,value:se||''}));
 const x=el('button',{type:'button',textContent:'✕'});x.setAttribute('aria-label','Remove '+p.name);x.onclick=()=>{row.remove();go.disabled=!list.children.length;};row.append(s,x);list.append(row);go.disabled=false;say.textContent=p.name+' added.';(p.imei?s.querySelector('input'):c).focus();};
const look=async pick=>{const v=q.value.trim(),me=++seq;if(v.length<2){found.replaceChildren();return;}try{const r=await fetch(url+'?branch='+$('sa-b').value+'&q='+encodeURIComponent(v),{headers:{Accept:'application/json'}});if(!r.ok)throw 0;const a=await r.json();if(me!==seq)return;
 const take=p=>{q.value='';found.replaceChildren();add(p);};if(pick&&(a.length===1||a[0]?.exact)){take(a[0]);return;}found.replaceChildren(...a.map(p=>{const b=el('button',{type:'button'},el('span',{textContent:p.name+' ('+p.sku+')'}),el('b',{textContent:p.n+' in stock'}));b.onclick=()=>take(p);return b;}));say.textContent=a.length?'':'No products match.';}catch(e){if(me===seq)say.textContent='The search did not work. Try again.';}};
q.oninput=()=>{clearTimeout(t);t=setTimeout(look,250);};q.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();clearTimeout(t);look(true);}};
$('sa-b').onchange=()=>{found.replaceChildren();list.querySelectorAll('.tiny').forEach(x=>x.textContent=x.textContent.split(' · ')[0]);};
@json($old).forEach(p=>add(p,p.change,p.serial));say.textContent='';})();</script>
@endsection
