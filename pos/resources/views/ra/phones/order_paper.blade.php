@extends('ra.layout')
@section('title', 'Order '.$o->reference)
@section('topbar', 'Order '.$o->reference)
@section('content')
@php $v = fn ($k, $else = '') => old($k, $x->$k ?? $else); $T = \App\Services\Phones\PhoneTrade::class; $C = \App\Http\Controllers\RaPhoneMoreController::class; $less = (int) ($x->discount_pence ?? 0); @endphp
<div class="pagehead"><div><h1>Paper for the supplier</h1><p class="sub">{{ $o->reference }}, {{ $o->supplier }}. The items come to {{ $T::money($goods) }}.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.po.show', $o->id) }}">The order</a><a class="btn" href="{{ route('ra.phones.order.pdf', $o->id) }}" target="_blank" rel="noopener">Open the PDF</a></div></div>
@include('ra.phones._nav')
<form class="card" method="post" action="{{ route('ra.phones.order.paper.save', $o->id) }}">@csrf<div class="ph-grid">
<div class="field"><label for="o-t">Type of order</label><select id="o-t" name="type"><option value="">Not shown</option>@foreach($C::TYPES as $t)<option @selected($v('type') === $t)>{{ $t }}</option>@endforeach</select></div>
<div class="field"><label for="o-d">Order date</label><input id="o-d" type="date" name="ordered_on" value="{{ $v('ordered_on', \Carbon\Carbon::parse($o->created_at)->setTimezone('Europe/London')->format('Y-m-d')) }}"></div>
<div class="field"><label for="o-l">Discount</label><input id="o-l" name="discount" inputmode="decimal" placeholder="£" value="{{ old('discount', $less ? number_format($less / 100, 2, '.', '') : '') }}"></div>
<div class="field"><label for="o-v">VAT</label><select id="o-v" name="vat">@foreach($C::VAT as $k => $n)<option value="{{ $k }}" @selected($v('vat', 'none') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="o-c">Currency on the paper</label><select id="o-c" name="currency"><option value="">Pounds</option>@foreach(\App\Services\Phones\Currency::LIST as $k => [$n])<option value="{{ $k }}" @selected($v('currency') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field" id="o-rw"><label for="o-r">Rate for £1</label><input id="o-r" name="rate" inputmode="decimal" maxlength="14" value="{{ old('rate', \App\Services\Phones\Currency::rate((int) ($x->rate_micro ?? 0))) }}"></div></div>
<div class="field" style="margin-top:14px"><label for="o-n">Note for the delivery</label><textarea id="o-n" name="delivery_note" rows="3" maxlength="400">{{ $v('delivery_note') }}</textarea></div>
<p class="tiny">This changes the paper only. What you owe comes from the delivery when it arrives.</p><button class="btn">Save</button></form>
<script>(function(){var c=document.getElementById('o-c'),r=document.getElementById('o-r'),w=document.getElementById('o-rw'),last=@json((object) $rates);function f(){w.hidden=!c.value;if(c.value&&!r.value)r.value=last[c.value]||''}c.addEventListener('change',function(){r.value='';f()});f()})()</script>
@endsection
