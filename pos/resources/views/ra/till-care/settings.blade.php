@extends('ra.layout')
@section('title','Till setup')
@section('topbar','Settings')
@section('content')
<style>.ts{display:flex;gap:14px;align-items:center;justify-content:space-between;padding:12px 0;border-top:1px solid var(--stroke)}.ts b{overflow-wrap:anywhere}.ts form{margin:0}.ts-f{display:flex;gap:12px;flex-wrap:wrap;align-items:end;margin-top:14px}.ts-f .field{margin:0;flex:1 1 200px;min-width:0}.ts-c{display:flex;gap:10px;align-items:center;min-height:44px}.ts-c input{width:20px;height:20px}</style>
<div class="pagehead"><div><h1>Till setup</h1><p class="sub">Screen lock, till names, add-on suggestions and restocking fee.</p></div></div>
@if($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><h2>For the whole shop</h2>
@if($owner)<form method="POST" action="{{ route('ra.till-care.save') }}">@csrf
<div class="form-grid"><div class="field"><label for="l">Lock the screen when nobody has used it for</label><select id="l" name="lock_minutes">@foreach(\App\Services\Till\RaTillCare::LOCKS as $m => $n)<option value="{{ $m }}" @selected((int) old('lock_minutes', $s->lock_minutes) === $m)>{{ $n }}</option>@endforeach</select><p class="field-help">Each person unlocks with their own PIN or password.</p></div>
<div class="field"><label for="f">Usual restocking fee (%)</label><input id="f" name="restock" inputmode="decimal" value="{{ old('restock', rtrim(rtrim(number_format($s->restock_bps / 100, 2, '.', ''), '0'), '.')) }}"><p class="field-help">Filled in for you on a return. You still decide each time. Do not charge it on faulty items, or where the law gives a full refund, such as most online orders cancelled within 14 days.</p></div></div>
<label class="ts-c"><input type="checkbox" name="suggest" value="1" @checked(old('suggest', $s->suggest))> Show add-on suggestions at the till</label>
<button class="btn">Save</button></form>
@else<p>Screen lock: {{ \App\Services\Till\RaTillCare::LOCKS[(int) $s->lock_minutes] ?? $s->lock_minutes.' minutes' }}. Usual restocking fee: {{ $s->restock_bps / 100 }}%. Suggestions: {{ $s->suggest ? 'on' : 'off' }}.</p><p class="tiny">Only the owner can change these.</p>@endif</div>
<div class="card" id="tills"><h2>Till names</h2><p class="sub">Choose one when you open a till, so its report says which it was. Each branch still has one till open at a time.</p>
@foreach($tills as $t)<div class="ts"><div><b>{{ $t->name }}</b> <span class="tiny">{{ $branches[$t->ra_branch_id] }}</span></div><form method="POST" action="{{ route('ra.till-care.tills.remove', $t->id) }}">@csrf @method('DELETE')<button class="btn light small" aria-label="Remove {{ $t->name }}">Remove</button></form></div>@endforeach
<form class="ts-f" method="POST" action="{{ route('ra.till-care.tills') }}">@csrf<div class="field"><label for="tn">New till name</label><input id="tn" name="name" maxlength="60" required placeholder="Front counter"></div>
<div class="field"><label for="tb">Branch</label><select id="tb" name="branch">@foreach($branches as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div><button class="btn">Add till</button></form></div>
<div class="card" id="suggestions"><h2>Add-on suggestions</h2><p class="sub">When something goes in the basket, the till suggests one more product if it is in stock.@if(!$s->suggest) They are switched off for now.@endif</p>
@foreach($rules as $g)<div class="ts"><div><b>{{ $g->when_kind === 'product' ? $g->when_name : ($g->when_kind === 'category' ? 'Anything in '.$g->when_category : 'A repair payment') }}</b><span class="tiny" style="display:block">Suggest {{ $g->offer_name }}, £{{ number_format($g->price_pence / 100, 2) }}@if($g->message). "{{ $g->message }}"@endif</span></div><form method="POST" action="{{ route('ra.till-care.rules.remove', $g->id) }}">@csrf @method('DELETE')<button class="btn light small" aria-label="Remove suggestion for {{ $g->offer_name }}">Remove</button></form></div>@endforeach
<form class="ts-f" method="POST" action="{{ route('ra.till-care.rules') }}" id="sgf">@csrf
<div class="field"><label for="wk">When they buy</label><select id="wk" name="when_kind"><option value="product">One product</option><option value="category" @selected(old('when_kind') === 'category')>Anything in a category</option><option value="repair" @selected(old('when_kind') === 'repair')>A repair payment</option></select></div>
<div class="field" data-k="product"><label for="wp">Product name, SKU or barcode</label><input id="wp" name="when_product" maxlength="180" value="{{ old('when_product') }}"></div>
<div class="field" data-k="category"><label for="wg">Category</label><select id="wg" name="when_category"><option value="">Choose</option>@foreach($categories as $c)<option @selected(old('when_category') === $c)>{{ $c }}</option>@endforeach</select></div>
<div class="field"><label for="of">Suggest (name, SKU or barcode)</label><input id="of" name="offer" maxlength="180" required value="{{ old('offer') }}"></div>
<div class="field"><label for="ms">What staff see (optional)</label><input id="ms" name="message" maxlength="160" value="{{ old('message') }}" placeholder="Add a screen protector?"></div><button class="btn">Add suggestion</button></form></div>
<script>(()=>{const k=document.getElementById('wk'),f=()=>document.querySelectorAll('#sgf [data-k]').forEach(e=>e.hidden=e.dataset.k!==k.value);k.onchange=f;f()})()</script>
@endsection
