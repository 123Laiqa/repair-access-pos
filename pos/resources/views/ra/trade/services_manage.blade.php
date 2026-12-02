@extends('ra.layout')
@section('title','Trade Provider Services')
@section('topbar','Trade provider settings')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Approved trade provider</div><h1>{{ $a->business_name }}</h1><p class="sub">Choose your trade services and prices. These settings do not change consumer repair methods.</p></div><a class="btn light" href="{{ route('ra.trade.directory') }}">Trade directory</a></div>
@if(Route::has('ra.trade.coverage.index'))
<div class="actions" style="margin-bottom:18px">
<a class="btn light" href="{{ route('ra.trade.coverage.index', $a->id) }}">Manage Coverage & Trade Terms</a>
</div>
@endif
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="card" style="border-color:#da7070;color:#a32727">{{ $errors->first() }}</div>@endif
<div class="card"><a class="btn light" href="{{ route('ra.trade.coverage.index', $a->id) }}">Coverage &amp; Trade Terms</a></div>
<div class="card"><h2>Trade repair profile and delivery</h2><p class="muted">Trade Repairs only offers Shop Drop Off, Postal Repair and Collect My Device. Fix At My Address is not available.</p>
<form method="POST" action="{{ route('ra.trade.services.settings',$a->id) }}">@csrf
<label for="turnaround">Usual turnaround (working days)</label><input id="turnaround" name="turnaround_days" type="number" min="1" max="120" required value="{{ old('turnaround_days',$settings->turnaround_days ?? 3) }}" style="max-width:190px">
<label for="description">About your trade repair work (optional)</label><textarea id="description" name="profile_description" maxlength="1800" rows="3">{{ old('profile_description',$settings->profile_description ?? '') }}</textarea>
<h3>Delivery methods and optional charges</h3><div class="grid two">
@foreach($allowed as $code=>$label)
@php($method=$methods->get($code))
<div class="card"><label><input type="hidden" name="methods[{{ $code }}][enabled]" value="0"><input style="width:auto" type="checkbox" name="methods[{{ $code }}][enabled]" value="1" {{ old('methods.'.$code.'.enabled',$method->enabled ?? false)?'checked':'' }}> {{ $label }}</label>
<label>Service charge (£)</label><input type="number" min="0" max="10000" step="0.01" name="methods[{{ $code }}][charge]" value="{{ old('methods.'.$code.'.charge',number_format(($method->charge_pence ?? 0)/100,2,'.','')) }}"></div>
@endforeach</div><button class="btn" type="submit">Save trade settings</button></form></div>
<div class="card"><h2>Add trade repair service</h2><p class="muted">Set a fixed price, or request a quotation before a sending shop accepts the work.</p><form method="POST" action="{{ route('ra.trade.services.add',$a->id) }}">@csrf
<div class="grid two"><div><label>Device or category *</label><input name="device_type" maxlength="90" required placeholder="e.g. iPhone 17 Pro Max"></div><div><label>Repair name *</label><input name="repair_name" maxlength="160" required placeholder="e.g. Microphone Repair"></div>
<div><label>Pricing *</label><select name="pricing_type" required><option value="fixed">Fixed price</option><option value="quote">Quotation required</option></select></div><div><label>Fixed price (£) — required for fixed pricing</label><input type="number" name="price" min="0" max="100000" step="0.01" placeholder="45.00"></div><div><label>Turnaround days (optional)</label><input type="number" name="turnaround_days" min="1" max="120" placeholder="Uses provider default"></div></div>
<button class="btn" type="submit">Add service</button></form></div>
<div class="card"><h2>Configured services</h2><div style="overflow-x:auto"><table><thead><tr><th>Device</th><th>Repair</th><th>Pricing</th><th>Turnaround</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($services as $service)<tr><td>{{ $service->device_type }}</td><td>{{ $service->repair_name }}</td><td>{{ $service->pricing_type==='quote'?'Request quote':'£'.number_format($service->price_pence/100,2) }}</td><td>{{ $service->turnaround_days ?? ($settings->turnaround_days ?? 3) }} days</td><td>{{ $service->active?'Active':'Hidden' }}</td><td><form method="POST" action="{{ route('ra.trade.services.toggle',[$a->id,$service->id]) }}">@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $service->active?0:1 }}"><button class="btn light" type="submit">{{ $service->active?'Hide':'Activate' }}</button></form></td></tr>
@empty<tr><td colspan="6">No trade services added yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
