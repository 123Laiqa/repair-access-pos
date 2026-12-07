@extends('ra.layout')
@section('title', 'Website API Management')
@section('topbar', 'Website API Management')
@section('content')
<style>
.w128-check{display:flex;align-items:center;gap:9px;margin:8px 0;font-size:13px;font-weight:500}
.w128-check input{width:auto;min-height:0}
.w128-field{max-width:460px}
.w128-field input[type=text],.w128-field select{max-width:100%}
.w128-scroll{overflow-x:auto}
.w128-scroll table{min-width:800px}
.w128-scroll td,.w128-scroll th{padding:10px 12px}
</style>

<div class="pagehead"><div><div class="eyebrow">Repair Access · Super Admin</div><h1>Website API Management</h1><p class="sub">Existing W122 API clients · one secret per permission</p></div></div>
@if(session('status'))<div class="notice">{{ session('status') }}</div>@endif
<section class="card"><h2>Create website API keys</h2><p class="muted">Selected permissions create separate working tokens because current API endpoints require an exact single scope.</p>
@if($errors->any())<p role="alert">{{ implode(' | ', $errors->all()) }}</p>@endif
<form action="{{ route('ra.w128.apis.issue') }}" method="POST">@csrf
<label>Approved shop <select name="ra_shop_id" required>@foreach($shops as $shop)<option value="{{ $shop->id }}" @selected(old('ra_shop_id', 1)==$shop->id)>#{{ $shop->id }} — {{ $shop->name }}</option>@endforeach</select></label>
<label>Client name <input type="text" name="name" maxlength="120" required value="{{ old('name', 'Halifax Repairs Website') }}"></label>
@foreach(['catalogue:read'=>'Read catalogue','bookings:write'=>'Create bookings','bookings:read'=>'Read booking status','branches:read'=>'Read branches'] as $scope=>$label)
<label class="w128-check"><input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope,old('scopes',['catalogue:read','bookings:write','bookings:read'])))> {{ $label }} <small class="muted">({{ $scope }})</small></label>
@endforeach
<button class="btn" type="submit">Generate keys (show once)</button></form></section>
<section class="card"><h2>Existing API clients</h2><form method="GET"><label>Shop filter <select name="shop_id"><option value="">All shops</option>@foreach($shops as $shop)<option value="{{ $shop->id }}" @selected($shopId===$shop->id)>#{{ $shop->id }} — {{ $shop->name }}</option>@endforeach</select> <button class="btn">Filter</button></label></form><div class="w128-scroll"><table><thead><tr><th>ID</th><th>Shop</th><th>Name</th><th>Scope</th><th>Created</th><th>Last used</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($clients as $client)<tr><td>{{ $client->id }}</td><td>{{ $client->ra_shop_id }}</td><td>{{ $client->name }}</td><td>{{ $client->scope }}</td><td>{{ $client->created_at }}</td><td>{{ $client->last_used_at ?: 'Never' }}</td><td>{{ $client->revoked_at ? 'Revoked' : 'Active' }}</td><td>@unless($client->revoked_at)<form method="POST" action="{{ route('ra.w128.apis.revoke',$client->id) }}" onsubmit="return confirm('Revoke this key immediately? Connected website requests using it will fail.')">@csrf<input type="hidden" name="confirm_revoke" value="1"><button class="btn danger">Revoke</button></form>@endunless</td></tr>@empty<tr><td colspan="8">No API clients found.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
