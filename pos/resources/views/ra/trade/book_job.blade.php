@extends('ra.layout')
@section('title','Book Trade Repair')
@section('topbar','New trade repair booking')
@section('content')
<div class="pagehead"><div><div class="eyebrow">SHOP-TO-SHOP BOOKING</div><h1>Book with {{ $provider->business_name }}</h1><p class="sub">Choose a service and an active delivery method. Fixed-price quotes and delivery charges are saved with the job.</p></div><a class="btn light" href="{{ route('ra.trade.directory') }}">Directory</a></div>
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>New trade job</h2>@if($services->isEmpty() || $methods->isEmpty())<p class="notice error">This provider has no active services or delivery methods. Booking is currently unavailable.</p>@endif
<form method="POST" action="{{ route('ra.trade.jobs.store',$provider->id) }}">@csrf
<div class="grid two"><div><label>Repair service *</label><select name="service_id" required><option value="">Choose service</option>@foreach($services as $service)<option value="{{ $service->id }}" @selected(old('service_id')==$service->id)>{{ $service->device_type }} — {{ $service->repair_name }} ({{ $service->pricing_type==='fixed'?'£'.number_format($service->price_pence/100,2):'Quote required' }})</option>@endforeach</select></div>
<div><label>Delivery method *</label><select name="method" required><option value="">Choose delivery method</option>@foreach($methods as $method)<option value="{{ $method->method }}" @selected(old('method')===$method->method)>{{ ucwords(str_replace('_',' ',$method->method)) }} +£{{ number_format($method->charge_pence/100,2) }}</option>@endforeach</select></div></div>
<label>Your job reference (optional; do not enter customer personal data)</label><input name="customer_reference" maxlength="120" value="{{ old('customer_reference') }}">
<label>Device issue / requirements</label><textarea name="device_issue" maxlength="2000" rows="3">{{ old('device_issue') }}</textarea>
<label>Message to provider (optional)</label><textarea name="notes" maxlength="2000" rows="3">{{ old('notes') }}</textarea>
<p class="muted">A quotation-based service must be quoted by the provider and approved by your shop before work starts. No online payment is taken.</p>
<button class="btn" @disabled($services->isEmpty() || $methods->isEmpty())>Create trade job</button></form></div>
@endsection
