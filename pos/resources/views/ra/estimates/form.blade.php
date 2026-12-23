@extends('ra.layout')
@section('title', $e ? 'Edit estimate' : 'New estimate')
@section('topbar','Sell')
@section('content')
@include('ra.estimates._style')
@php
    $N = \App\Services\RaEstimates::class;
    $old = old('lines');
    $start = is_array($old) ? array_values(array_filter($old, 'is_array')) : $lines->map(fn ($l) => ['name' => $l->name, 'quantity' => $l->quantity, 'price' => number_format($l->unit_pence / 100, 2, '.', ''), 'vat' => $l->vat_bps, 'product' => $l->ra_product_id])->all();
    if (!$start) $start = [['name' => $lead->problem ?? '', 'quantity' => 1, 'price' => !empty($lead->value_pence) ? number_format($lead->value_pence / 100, 2, '.', '') : '', 'vat' => 2000]];
@endphp
<div class="pagehead"><div><h1>{{ $e ? 'Edit estimate '.$N::number($e->id) : 'New estimate' }}</h1>@if($e && in_array($e->status, ['sent','accepted','declined'], true))<p class="sub">Saving puts it back to draft, because the customer saw the old version.</p>@endif</div></div>
<form method="POST" action="{{ $e ? route('ra.estimates.update', $e->id) : route('ra.estimates.save') }}" id="es">@csrf
@if($lead)<input type="hidden" name="lead_id" value="{{ $lead->id }}">@endif
<div class="card"><h2>Customer and device</h2>@include('ra.estimates._person', ['p' => $e ?? $lead])
<div class="form-grid"><div class="field"><label for="im">IMEI or serial</label><input id="im" name="imei" maxlength="120" value="{{ old('imei', $e->imei ?? '') }}"></div><div class="field"><label for="vu">Valid until</label><input id="vu" type="date" name="valid_until" min="{{ $N::today() }}" value="{{ old('valid_until', $e ? substr((string) $e->valid_until, 0, 10) : now('Europe/London')->addDays(30)->toDateString()) }}"></div></div></div>
<div class="card"><h2>Work and parts</h2><p class="tiny">Prices include VAT.</p>
<div class="es-l es-h"><span>Item</span><span>Qty</span><span>Price (£)</span><span>VAT</span><span style="text-align:right">Total</span><span></span></div><div id="rows"></div>
<button type="button" class="btn light small" id="add">Add a line</button>
<div class="es-sum"><p><label for="dc" style="margin:0">Discount (£)</label><input id="dc" name="discount" inputmode="decimal" style="max-width:110px;text-align:right" value="{{ old('discount', !empty($e->discount_pence) ? number_format($e->discount_pence / 100, 2, '.', '') : '') }}"></p><p class="big"><span>Total</span><span id="tt" aria-live="polite">£0.00</span></p></div></div>
<div class="card"><div class="form-grid"><div class="field"><label for="nt">Note for the customer</label><textarea id="nt" name="notes" rows="3" maxlength="2500">{{ old('notes', $e->notes ?? '') }}</textarea></div><div class="field"><label for="tm">Terms</label><textarea id="tm" name="terms" rows="3" maxlength="3000">{{ old('terms', $terms) }}</textarea></div></div>
<button class="btn">Save estimate</button> <a class="btn light" href="{{ $e ? route('ra.estimates.show', $e->id) : ($lead ? route('ra.leads.show', $lead->id) : route('ra.estimates')) }}">Cancel</a></div>
</form>
<script>
(()=>{const box=document.getElementById('rows'),dc=document.getElementById('dc'),tt=document.getElementById('tt');let n=0;const p=v=>Math.round((parseFloat(v)||0)*100),gbp=v=>'£'+(v/100).toFixed(2);
 const sum=()=>{let t=0;box.querySelectorAll('.es-l').forEach(r=>{const x=(parseInt(r.querySelector('[data-q]').value)||0)*p(r.querySelector('[data-p]').value);r.querySelector('.tot').textContent=gbp(x);t+=x;});tt.textContent=gbp(Math.max(0,t-p(dc.value)));};
 function add(l={}){const i=n++,r=document.createElement('div');r.className='es-l';
  r.innerHTML=`<div class="es-pick"><input name="lines[${i}][name]" maxlength="180" autocomplete="off" aria-label="Item" placeholder="Type the work, or find a product"><ul hidden></ul><input type="hidden" name="lines[${i}][product]"></div><input data-q name="lines[${i}][quantity]" type="number" min="1" max="999" aria-label="Quantity"><input data-p name="lines[${i}][price]" inputmode="decimal" aria-label="Price each" placeholder="0.00"><select name="lines[${i}][vat]" aria-label="VAT"><option value="2000">20%</option><option value="500">5%</option><option value="0">No VAT</option></select><span class="tot"></span><button type="button" class="del" aria-label="Remove line">✕</button>`;
  const [name,prod]=r.querySelectorAll('.es-pick input'),q=r.querySelector('[data-q]'),pr=r.querySelector('[data-p]'),v=r.querySelector('select');
  name.value=l.name||'';prod.value=l.product||'';q.value=l.quantity||1;pr.value=l.price??'';v.value=String(l.vat??2000);box.append(r);
  esPick(name,t=>@json(route('ra.estimates.products'))+'?q='+encodeURIComponent(t),x=>x.name+', '+gbp(x.price_pence),x=>{name.value=x.name;prod.value=x.id;pr.value=(x.price_pence/100).toFixed(2);if([...v.options].some(o=>o.value==x.vat_bps))v.value=x.vat_bps;sum();});
  name.addEventListener('input',()=>prod.value='');r.querySelector('.del').addEventListener('click',()=>{r.remove();if(!box.children.length)add();sum();});return name;}
 @json($start).forEach(add);sum();document.getElementById('es').addEventListener('input',sum);document.getElementById('add').addEventListener('click',()=>add().focus());})();
</script>
@endsection
