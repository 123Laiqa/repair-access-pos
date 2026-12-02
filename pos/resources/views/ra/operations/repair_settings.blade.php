@extends('ra.layout')
@section('title','Repair Methods')
@section('topbar','Repair service settings')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Owner controls</div><h1>Repair booking methods</h1><p class="sub">Activate only what your branch offers. Add an optional service charge for each method.</p></div><a class="btn soft" href="{{ route('ra.fast_repair') }}">New repair →</a></div>
<div class="card"><form method="GET" action="{{ route('ra.repair.settings') }}"><div class="field"><label for="branch">Branch</label><select id="branch" name="branch_id" onchange="this.form.submit()">@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($branch->id===$selected)>{{ $branch->name }}</option>@endforeach</select></div></form>
@if($selected)
<form method="POST" action="{{ route('ra.repair.settings.save') }}">@csrf<input type="hidden" name="branch_id" value="{{ $selected }}">
<div class="form-grid">
@foreach($names as $code=>$name)
@php($row=$settings->get($code))
<div class="panel" style="padding:16px;margin:0"><label class="check-row" style="font-weight:750;font-size:15px"><input type="checkbox" name="enabled[{{ $code }}]" value="1" @checked((bool)old('enabled.'.$code,$row?->enabled??false))> {{ $name }}</label><div class="field" style="margin:10px 0 0"><label for="price-{{ $code }}">Extra charge (£) — 0.00 for free</label><input id="price-{{ $code }}" type="text" inputmode="decimal" name="charge[{{ $code }}]" value="{{ old('charge.'.$code, number_format(($row?->charge_pence??0)/100,2,'.','')) }}" required placeholder="0.00"></div></div>
@endforeach
</div><p class="tiny" style="margin:14px 0">These controls apply to your own consumer repair bookings. Trade Repairs will offer only Shop Drop Off, Postal Repair and Collect My Device when that future module launches.</p><button class="btn">Save methods for this branch</button></form>
@else<p class="muted">Create an active branch first to configure repair services.</p>@endif
</div>
@endsection
