@extends('ra.layout')
@section('title','Customer devices')
@section('topbar','Customer devices')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Store operations · Customer CRM</div><h1>Customer Devices</h1><p class="sub">Register real customer devices, edit details and review serial-matched repair history.</p></div></div>
@if(session('message'))<div class="card" style="margin-bottom:14px;color:#176c47">{{ session('message') }}</div>@endif
@if($errors->any())<div class="card" style="margin-bottom:14px;color:#b42318">{{ $errors->first() }}</div>@endif
@if(!$ready)
<div class="card"><h2>W101 database migration pending</h2><p>No devices can be created until the targeted migration has run. Existing customers and repairs are unchanged.</p></div>
@else
<div class="card" style="padding:18px;margin-bottom:18px"><h2>Register a customer's device</h2>
@if($branchRows->isEmpty())<p>No active assigned branches. Device registration is blocked.</p>@else
<form method="POST" action="{{ route('ra.w101.devices.store') }}">@csrf
<div class="form-grid"><div class="field"><label>Customer *</label><select name="ra_customer_id" required><option value="">Choose an existing customer</option>@foreach($customers as $c)<option value="{{ $c->id }}" @selected(old('ra_customer_id') == $c->id)>{{ $c->name }} (#{{ $c->id }})</option>@endforeach</select></div>
<div class="field"><label>Branch *</label><select name="ra_branch_id" required><option value="">Choose permitted branch</option>@foreach($branchRows as $b)<option value="{{ $b->id }}" @selected(old('ra_branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label>Brand *</label><input name="device_brand" maxlength="100" value="{{ old('device_brand') }}" required></div>
<div class="field"><label>Model *</label><input name="device_model" maxlength="130" value="{{ old('device_model') }}" required></div>
<div class="field"><label>IMEI / serial (optional)</label><input data-camera-scan name="imei_serial" maxlength="120" value="{{ old('imei_serial') }}"></div>
<div class="field"><label>Notes (optional)</label><input name="notes" maxlength="1500" value="{{ old('notes') }}"></div></div>
<p class="sub">A non-empty serial must be unique in your shop. Registration does not change repair or stock records.</p><button type="submit" class="btn btn-primary">Register customer device</button>
</form>@endif</div>
<div class="card" style="padding:18px"><h2>Registered devices</h2><form method="GET" action="{{ route('ra.w101.devices.index') }}"><div style="display:flex;gap:8px;margin-bottom:15px"><input style="flex:1" name="q" maxlength="80" placeholder="Search customer, brand, model or serial" value="{{ request('q') }}"><button class="btn" type="submit">Search</button></div></form>
<div style="overflow-x:auto"><table style="width:100%"><thead><tr><th>Customer</th><th>Device</th><th>Serial</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($devices as $d)<tr><td>{{ $d->customer_name }}</td><td>{{ $d->device_brand }} {{ $d->device_model }}</td><td>{{ $d->imei_serial ?: 'Not recorded' }}</td><td>{{ $d->is_active ? 'Active' : 'Archived' }}</td><td><a href="{{ route('ra.w101.devices.show',$d->id) }}">View & edit</a></td></tr>@empty<tr><td colspan="5">No registered devices found.</td></tr>@endforelse</tbody></table></div></div>
@endif
@endsection
