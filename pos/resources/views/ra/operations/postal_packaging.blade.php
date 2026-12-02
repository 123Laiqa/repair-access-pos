@extends('ra.layout')
@section('title', 'Protective packaging')
@section('topbar', 'Repair management')
@section('content')
@php($slug = \App\Support\RaRepairSlug::key($repair->id))
<div class="pagehead"><div><h1>Protective packaging</h1><p class="sub">RA-R{{ $repair->id }} · {{ $repair->device_model }}</p></div>
<div class="actions"><a class="btn light" href="{{ route('ra.packaging.index') }}">Packaging queue</a>
<a class="btn light" href="{{ route('ra.repairs.show', $slug) }}">Repair ticket</a></div></div>
<div class="card">
@if($package)
<h2>{{ ucfirst($package->package_type) }} · {{ ucfirst($package->status) }}</h2>
<p><b>Post to</b><br>{!! nl2br(e($package->postal_address)) !!}</p>
<p>Requested {{ $package->created_at }}@if($package->packed_at) · Packed {{ $package->packed_at }}@endif</p>
@if($package->dispatched_at)<p>Dispatched {{ $package->dispatched_at }} · Posting reference {{ $package->posting_reference }}</p>@endif
@endif
@if($repair->status !== 'pending')
<p>Packaging actions are available while the repair is pending.</p>
@elseif(!$package)
<h2>Record the customer’s request</h2>
<form method="post" action="{{ route('ra.packaging.update', $slug) }}">@csrf
<input type="hidden" name="action" value="request">
<div class="field"><label for="pack-type">Packaging</label><select id="pack-type" name="package_type" required>
<option value="">Choose packaging</option><option value="box" @selected(old('package_type')==='box')>Protective box</option>
<option value="envelope" @selected(old('package_type')==='envelope')>Protective envelope</option></select></div>
<div class="field"><label for="pack-address">Recipient and full postal address, including postcode</label>
<textarea id="pack-address" name="postal_address" required minlength="8" maxlength="500" rows="4">{{ old('postal_address') }}</textarea></div>
<label class="check-row"><input type="checkbox" name="customer_requested" value="1" required> The customer requested packaging and confirmed this address.</label>
<button class="btn">Record request</button></form>
@elseif($package->status === 'requested')
<form method="post" action="{{ route('ra.packaging.update', $slug) }}">@csrf
<input type="hidden" name="action" value="pack"><button class="btn">Mark packaging as packed</button></form>
@elseif($package->status === 'packed')
<form method="post" action="{{ route('ra.packaging.update', $slug) }}">@csrf
<input type="hidden" name="action" value="dispatch">
<div class="field"><label for="pack-proof">Tracking or proof-of-posting reference</label><input id="pack-proof" name="posting_reference" value="{{ old('posting_reference') }}" required maxlength="100"></div>
<label class="check-row"><input type="checkbox" name="handed_to_carrier" value="1" required> I have handed this packaging parcel to the carrier.</label>
<button class="btn">Record dispatch</button></form>
@endif
</div>
@endsection
