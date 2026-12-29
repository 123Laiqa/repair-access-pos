@extends('ra.layout')
@section('title','Repair booking offers')
@section('topbar','Repair booking offers')
@section('content')
<h1>Repair booking offers</h1>
<p>Enter the regular price for each model. Customers pay half that price with a repair, rounded to the nearest penny. You can offer either item even when your Accessories catalogue is empty.</p>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="get"><label>Find a model <input name="q" value="{{ $search }}" placeholder="Brand or model"></label> <button class="btn">Search</button></form>
@forelse($models as $model)
<section class="card">
<h2>{{ $model->brand }} {{ $model->model }}</h2>
<form method="post" action="{{ route('ra.website.repair-offers.update',$model->id) }}">
@csrf
@foreach($names as $key=>$name)
<div><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" style="width:auto;min-height:0" name="{{ $key }}_enabled" value="1" @checked($model->{$key.'_enabled'})> Offer {{ strtolower($name) }}</label>
<label>Regular price (£) <input type="number" min="0.01" max="99999.99" step="0.01" name="{{ $key }}" value="{{ isset($model->{$key.'_pence'}) ? number_format($model->{$key.'_pence'}/100,2,'.','') : '' }}"></label>
@if($model->{$key.'_enabled'})<small>With repair £{{ number_format(intdiv($model->{$key.'_pence'}+1,2)/100,2) }}</small>@endif</div>
@endforeach
<button class="btn">Save offers for {{ $model->model }}</button></form></section>
@empty<p>No matching models.</p>@endforelse
{{ $models->links() }}
@endsection
