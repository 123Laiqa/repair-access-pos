@extends('ra.layout')
@section('title', 'Other items by supplier')
@section('topbar', 'Other items by supplier')
@section('content')
<div class="pagehead"><div><h1>Other items by supplier</h1><p class="sub">Accessories, parts and anything else without an IMEI.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.inventory') }}">Change a count</a></div></div>
@include('ra.phones._nav')
@php $PR = \App\Services\Phones\PhoneRules::shop((int) auth()->user()->ra_shop_id); @endphp
<style>.pl-t input[type=checkbox]{width:20px;height:20px;min-height:0;margin:0}</style>
<form class="card ph-hide" id="pl-labels" method="post" action="{{ route('ra.phones.other.labels') }}" target="_blank">@csrf<div class="ph-row"><b id="pl-n" role="status">Tick items to print their labels</b>
<div class="field"><label for="ol-s">Label size</label><select id="ol-s" name="layout">@foreach($layouts as $k => $l)<option value="{{ $k }}" @selected((string) $k === $PR['label_size'])>{{ $l['name'] }}</option>@endforeach</select></div>
<div class="field"><label for="ol-c">How many</label><select id="ol-c" name="copies"><option value="one">One for each item</option><option value="stock">One for each in stock</option><option value="own">Another number</option></select></div>
<div class="field" style="width:110px" id="ol-ow" hidden><label for="ol-o">Of each</label><input id="ol-o" name="own" type="number" min="1" max="200" value="2"></div>
<div class="field" style="width:130px"><label for="ol-k">Skip used labels</label><input id="ol-k" name="skip" type="number" min="0" max="64" value="0"></div>
<label class="ph-check"><input type="checkbox" name="price" value="1" checked> Show the price</label><button class="btn">Print labels</button></div></form>
@include('ra.phones._list')
<script>(function(){var f=document.getElementById('pl-labels'),all=document.getElementById('pl-all'),n=document.getElementById('pl-n'),c=document.getElementById('ol-c'),b=[].slice.call(document.querySelectorAll('[name="items[]"]'));function go(){var k=b.filter(function(x){return x.checked}).length;n.textContent=k?k+(k===1?' item ticked':' items ticked'):'Tick items to print their labels';all.checked=k>0&&k===b.length;all.indeterminate=k>0&&k<b.length}
all.onchange=function(){b.forEach(function(x){x.checked=all.checked});go()};b.forEach(function(x){x.onchange=go});c.onchange=function(){document.getElementById('ol-ow').hidden=c.value!=='own'};f.onsubmit=function(){if(!b.some(function(x){return x.checked})){n.textContent='Tick at least one item first.';return false}};go()})()</script>
@endsection
