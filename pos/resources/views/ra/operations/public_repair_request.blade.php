@extends('ra.layout')
@section('title','New repair request')
@section('topbar','POS repair requests')
@section('content')
<div class="pagehead"><div><h1>New repair request</h1><p class="sub">Staff-only intake. Select one of your permitted branches; the request enters the branch inbox for review. No repair or payment is created automatically.</p></div><a class="btn soft" href="{{ route('ra.online_requests.index') }}">Open requests inbox</a></div>
@if(session('booking_reference'))
<div class="notice">Request saved. Reference: <strong>{{ session('booking_reference') }}</strong>. Review it in the branch inbox.</div>
@endif
@if($errors->any())
<div class="notice error"><strong>Correct these fields:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<div class="card" style="max-width:950px">
<form method="POST" action="{{ route('ra.pos_repair_requests.store') }}">
@csrf
<div class="form-grid">
<div class="field full"><label for="branch_id">Branch *</label><select name="branch_id" id="branch_id" required><option value="">Choose permitted branch</option>
@foreach($shops as $b)
<option value="{{ $b->branch_id }}" @selected(old('branch_id')==$b->branch_id)>{{ $b->shop_name }} — {{ $b->branch_name }} ({{ $b->city }} {{ $b->postcode }})</option>
@endforeach
</select></div>
<div class="field"><label for="customer_name">Customer name *</label><input id="customer_name" name="customer_name" required maxlength="160" value="{{ old('customer_name') }}"></div>
<div class="field"><label for="customer_phone">Phone *</label><input id="customer_phone" name="customer_phone" required maxlength="40" value="{{ old('customer_phone') }}"></div>
<div class="field"><label for="customer_email">Email (optional)</label><input type="email" id="customer_email" name="customer_email" maxlength="200" value="{{ old('customer_email') }}"></div>
<div class="field"><label for="device_brand">Device brand *</label><input id="device_brand" name="device_brand" required maxlength="100" value="{{ old('device_brand') }}"></div>
<div class="field"><label for="device_model">Device model *</label><input id="device_model" name="device_model" required maxlength="130" value="{{ old('device_model') }}"></div>
<div class="field full"><label for="issue">Problem details *</label><textarea id="issue" name="issue" required minlength="10" maxlength="3000">{{ old('issue') }}</textarea></div>
</div>
<button class="btn" type="submit" @disabled($shops->isEmpty())>Save repair request</button>
@if($shops->isEmpty())<p class="tiny">No active branches are assigned to this account.</p>@endif
</form>
</div>
@endsection
