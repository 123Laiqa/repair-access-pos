@extends('ra.layout')
@section('title', 'New repeat bill')
@section('topbar', 'Repeat bills')
@section('content')
@include('ra.customer-tools._style')
@php $lines = array_values((array) old('items', [[]])) ?: [[]]; @endphp
<div class="pagehead"><div><div class="eyebrow">Repeat bills</div><h1>New repeat bill</h1></div><div class="actions"><a class="btn soft" href="{{ route('ra.repeat-bills') }}">Back</a></div></div>
@include('ra.customer-tools._msg')
<form method="POST" action="{{ route('ra.repeat-bills.store') }}">@csrf<input type="hidden" name="key" value="{{ old('key', $key) }}">
<div class="card"><div class="form-grid">
<div class="field"><label for="b-c">Customer *</label><select id="b-c" name="customer_id" required><option value="">Choose</option>@foreach($customers as $c)<option value="{{ $c->id }}" @selected((string) old('customer_id', request('customer')) === (string) $c->id)>{{ $c->name }}{{ $c->phone ? ' — '.$c->phone : '' }}</option>@endforeach</select></div>
<div class="field"><label for="b-n">What is it for? *</label><input id="b-n" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="For example: Monthly support"></div>
<div class="field"><label for="b-e">How often</label><select id="b-e" name="every">@foreach(\App\Services\Customers\RaRepeatBills::EVERY as $k => $l)<option value="{{ $k }}" @selected(old('every', 'month') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="field"><label for="b-s">First bill *</label><input id="b-s" type="date" name="starts_on" required min="{{ $today }}" value="{{ old('starts_on', $today) }}"></div>
<div class="field"><label for="b-u">Last day (optional)</label><input id="b-u" type="date" name="ends_on" min="{{ $today }}" value="{{ old('ends_on') }}"></div>
@if(count($branches) === 1)<input type="hidden" name="branch_id" value="{{ array_key_first($branches) }}">@else<div class="field"><label for="b-b">Branch *</label><select id="b-b" name="branch_id" required>@foreach($branches as $id => $n)<option value="{{ $id }}" @selected((string) old('branch_id') === (string) $id)>{{ $n }}</option>@endforeach</select></div>@endif
</div></div>
<div class="card"><h2>What to bill</h2><div id="b-lines">@foreach($lines as $i => $l)<div class="ct-line"><input name="items[{{ $i }}][name]" maxlength="160" aria-label="What it is" placeholder="What it is" value="{{ $l['name'] ?? '' }}"><input name="items[{{ $i }}][quantity]" type="number" min="1" max="100" aria-label="How many" value="{{ $l['quantity'] ?? 1 }}"><input name="items[{{ $i }}][price]" inputmode="decimal" aria-label="Price each, with VAT (£)" placeholder="Price £" value="{{ $l['price'] ?? '' }}"><select name="items[{{ $i }}][vat]" aria-label="VAT">@foreach(['2000' => '20% VAT', '500' => '5% VAT', '0' => 'No VAT'] as $k => $v)<option value="{{ $k }}" @selected((string) ($l['vat'] ?? '2000') === (string) $k)>{{ $v }}</option>@endforeach</select><button type="button" aria-label="Remove this line">✕</button></div>@endforeach</div>
<button type="button" class="btn soft small" id="b-add">Add a line</button><p class="tiny" style="margin-top:12px">Prices include VAT.</p><p>Total each time: <b id="b-total">£0.00</b></p></div>
<div class="actions"><button class="btn">Save repeat bill</button></div></form>
<script>(()=>{const box=document.getElementById('b-lines'),add=document.getElementById('b-add'),money=n=>'£'+n.toLocaleString('en-GB',{minimumFractionDigits:2,maximumFractionDigits:2});let n=box.children.length;
 const sum=()=>{let t=0;for(const r of box.children){const [,q,p]=r.querySelectorAll('input');t+=(+q.value||0)*Math.round((parseFloat(p.value)||0)*100);}document.getElementById('b-total').textContent=money(t/100);add.hidden=box.children.length>=10;for(const r of box.children)r.querySelector('button').hidden=box.children.length<2;};
 add.addEventListener('click',()=>{const r=box.lastElementChild.cloneNode(true);r.querySelectorAll('[name]').forEach(e=>{e.name=e.name.replace(/\[\d+\]/,'['+n+']');if(e.type==='number')e.value=1;else if(e.tagName==='INPUT')e.value='';});n++;box.append(r);r.querySelector('input').focus();sum();});
 box.addEventListener('click',e=>{if(e.target.closest('button')&&box.children.length>1){e.target.closest('.ct-line').remove();sum();}});box.addEventListener('input',sum);sum();})();</script>
@endsection
