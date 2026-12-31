@extends('ra.layout')
@section('title','Repair booking offers')
@section('topbar','Repair booking offers')
@section('content')
<h1>Repair booking offers</h1>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@php($pounds=fn($pence)=>$pence ? number_format($pence/100,2,'.','') : '')
@if($prices)
<section class="card">
<h2>Prices for every phone and tablet</h2>
<p>Customers can add these to any phone, tablet or iPad repair on your test website, and pay exactly these prices. Leave a price empty to stop offering it.</p>
<form method="post" action="{{ route('ra.website.repair-offers.prices') }}">
@csrf
@foreach(['protector'=>'Screen protector','cover'=>'Phone or tablet cover','both'=>'Both together'] as $key=>$name)
<label>{{ $name }} (£) <input type="number" min="0.01" max="99999.99" step="0.01" name="{{ $key }}" value="{{ old($key,$pounds($prices[$key])) }}"></label>
@endforeach
<button class="btn">Save prices</button></form></section>
<h2>Different price for one model</h2>
<p>Only needed when a model should differ from the prices above. With its own price, enter the regular price: customers pay half of it, and the price for both together is not used.</p>
@else
<p>Enter the regular price for each model. Customers pay half that price with a repair, rounded to the nearest penny. You can offer either item even when your Accessories catalogue is empty.</p>
@endif
<form method="get"><label>Find a model <input name="q" value="{{ $search }}" placeholder="Brand or model"></label> <button class="btn">Search</button></form>
@forelse($models as $model)
<section class="card">
<h2>{{ $model->brand }} {{ $model->model }}</h2>
<form method="post" action="{{ route('ra.website.repair-offers.update',$model->id) }}">
@csrf
@php($device=$prices ? \App\Services\RepairBookingOffers::device($model->type,$model->model) : null)
@foreach($prices ? \App\Services\RepairBookingOffers::names($device) : $names as $key=>$name)
@if($prices)
@php($mode=\App\Services\RepairBookingOffers::mode($model,$key))
<div><label>{{ $name }} <select name="{{ $key }}_mode">
<option value="shop" @selected($mode==='shop')>{{ $device && $prices[$key] ? 'Your price for every model, £'.$pounds($prices[$key]) : 'Not offered' }}</option>
<option value="own" @selected($mode==='own')>Its own price</option>
@if($mode==='off' || ($device && $prices[$key]))<option value="off" @selected($mode==='off')>Don’t offer for this model</option>@endif
</select></label>
@else
<div><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" style="width:auto;min-height:0" name="{{ $key }}_enabled" value="1" @checked($model->{$key.'_enabled'})> Offer {{ strtolower($name) }}</label>
@endif
<label>{{ $prices ? 'Its own regular price' : 'Regular price' }} (£) <input type="number" min="0.01" max="99999.99" step="0.01" name="{{ $key }}" value="{{ $pounds($model->{$key.'_pence'}) }}"></label>
@if($model->{$key.'_enabled'})<small>With repair £{{ number_format(intdiv($model->{$key.'_pence'}+1,2)/100,2) }}</small>@endif</div>
@endforeach
<button class="btn">Save offers for {{ $model->model }}</button></form></section>
@empty<p>No matching models.</p>@endforelse
{{ $models->links() }}
@endsection
