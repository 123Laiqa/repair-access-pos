@extends('ra.layout')
@section('title','Parcel2Go')
@section('topbar','Parcel2Go')
@section('content')
<div class="page-head"><div><div class="eyebrow">SHIPPING</div><h1>Parcel2Go</h1>
<p class="muted">Compare courier prices for a parcel with your own Parcel2Go account. This only fetches quotes; nothing is booked or paid for here.</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($s)
<div class="card"><h2>Compare prices{{ $s->sandbox ? ' · Sandbox' : '' }}</h2>
<form method="POST" action="{{ route('ra.parcel2go.quote') }}">@csrf
<div class="row">
<div class="field"><label>From postcode</label><input name="from_postcode" required maxlength="10" value="{{ old('from_postcode', request('from_postcode')) }}"></div>
<div class="field"><label>To postcode</label><input name="to_postcode" required maxlength="10" value="{{ old('to_postcode', request('to_postcode')) }}"></div>
<div class="field"><label>Weight (g)</label><input name="weight_g" type="number" min="1" max="30000" required value="{{ old('weight_g', request('weight_g', 500)) }}"></div>
<div class="field"><label>Length (cm)</label><input name="length" type="number" min="1" max="200" required value="{{ old('length', request('length', 20)) }}"></div>
<div class="field"><label>Width (cm)</label><input name="width" type="number" min="1" max="200" required value="{{ old('width', request('width', 15)) }}"></div>
<div class="field"><label>Height (cm)</label><input name="height" type="number" min="1" max="200" required value="{{ old('height', request('height', 5)) }}"></div>
<div class="field"><label>Value (£)</label><input name="value" type="number" step="0.01" min="0" max="10000" required value="{{ old('value', request('value', 0)) }}"></div>
</div>
<button class="btn primary" type="submit">Get prices</button></form>
@if(is_array($quotes))
@if($quotes === [])<p class="muted">No services were offered for that parcel.</p>@else
<table class="table"><thead><tr><th>Courier</th><th>Service</th><th>Price inc VAT</th><th>Ex VAT</th><th>Estimated delivery</th></tr></thead><tbody>
@foreach($quotes as $q)<tr><td>{{ $q['courier'] }}</td><td>{{ $q['service'] }}</td><td>£{{ number_format($q['price_pence']/100,2) }}</td><td>£{{ number_format($q['price_ex_vat_pence']/100,2) }}</td><td>{{ $q['delivery'] ?? '—' }}</td></tr>@endforeach
</tbody></table>@endif
@endif
</div>@endif
@if($owner)
<div class="card"><h2>{{ $s ? 'Settings' : 'Connect Parcel2Go' }}</h2>
<p class="muted">In Parcel2Go, request API access under My account, then create an API client: copy the client ID and secret. Use sandbox keys to test first. The secret is stored encrypted and checked with Parcel2Go before saving.</p>
<form method="POST" action="{{ route('ra.parcel2go.save') }}">@csrf
<div class="field"><label>Client ID</label><input name="client_id" required maxlength="120" autocomplete="off" value="{{ old('client_id', $s->client_id ?? '') }}"></div>
<div class="field"><label>Client secret</label><input name="secret" type="password" maxlength="200" autocomplete="new-password" placeholder="{{ $s ? 'Saved. Paste a new one to replace it.' : '' }}"></div>
<label class="check-row"><input type="hidden" name="sandbox" value="0"><input type="checkbox" name="sandbox" value="1" @checked($s->sandbox ?? true)> Sandbox</label>
<button class="btn primary" type="submit">Save</button></form></div>
@elseif(!$s)<div class="card"><p class="muted">The shop owner needs to connect Parcel2Go first.</p></div>@endif
@endsection
