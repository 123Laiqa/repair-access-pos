@extends('ra.layout')
@section('title', 'Growth Centre offers')
@section('topbar', 'Growth Centre offers')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Business Growth Centre offers</h1><p class="sub">Switch services on, choose which plans each offers, and publish versioned monthly prices. A new price is a new version: accepted agreements keep the version they accepted. Leave the price blank for quote-only. A private offer applies only to the chosen shop.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@foreach($services as $s)
<div class="card"><h2>{{ $s->name }} <span class="pill">{{ $s->enabled ? 'on' : 'off' }}</span></h2>
<form method="POST" action="{{ route('ra.admin.growth.service', $s->key) }}" class="form-grid">@csrf
<label style="display:flex;gap:6px;align-items:center"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($s->enabled)> Available to shops</label>
@foreach(\App\Services\RaGrowthCentre::MODES as $m => $l)<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="modes[]" value="{{ $m }}" @checked(in_array($m, $s->modes, true))> {{ $l }}</label>@endforeach
<button class="btn light small">Save</button></form>
@foreach(\App\Services\RaGrowthCentre::MODES as $m => $l)
@php($hist = $offers[$s->key . '|' . $m] ?? collect())
<details style="margin-top:8px"><summary><b>{{ $l }}</b> · {{ $hist->count() }} version(s)</summary>
<table class="tiny"><tbody>@foreach($hist->take(6) as $o)<tr><td>v{{ $o->version }}{{ $o->ra_shop_id ? ' · shop #' . $o->ra_shop_id : '' }}</td><td>{{ $o->price_pence === null ? 'quote' : '£' . number_format($o->price_pence / 100, 2) }}</td><td>{{ $o->published ? 'published' : 'draft' }}</td><td>from {{ $o->effective_from }}</td></tr>@endforeach</tbody></table>
<form method="POST" action="{{ route('ra.admin.growth.offer') }}" class="form-grid">@csrf<input type="hidden" name="service_key" value="{{ $s->key }}"><input type="hidden" name="mode" value="{{ $m }}">
<div class="field"><label>Monthly price £</label><input name="price" placeholder="blank = quote"></div>
<div class="field"><label>VAT</label><select name="tax_treatment"><option value="standard_rated">Standard rated</option><option value="zero_rated">Zero rated</option><option value="exempt">Exempt</option><option value="outside_scope">Outside scope</option></select></div>
<div class="field"><label>Private offer for</label><select name="ra_shop_id"><option value="">All shops</option>@foreach($shops as $sh)<option value="{{ $sh->id }}">{{ $sh->name }}</option>@endforeach</select></div>
<div class="field"><label>Effective from</label><input type="date" name="effective_from" value="{{ now('Europe/London')->toDateString() }}"></div>
<div class="field"><label>What’s included</label><input name="inclusions" maxlength="2000"></div><div class="field"><label>How often</label><input name="frequency" maxlength="120"></div>
<div class="field"><label>Limits</label><input name="limits" maxlength="255"></div><div class="field"><label>Turnaround</label><input name="turnaround" maxlength="120"></div>
<div class="field"><label>Needs shop approval for</label><input name="approvals" maxlength="255"></div>
<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="published" value="1"> Publish</label>
<button class="btn small">Save new version</button></form></details>
@endforeach</div>
@endforeach
<div class="card"><h2>Agreements</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Accepted</th><th>Monthly</th><th>Status</th><th>CRM</th></tr></thead><tbody>
@forelse($agreements as $a)<tr><td>{{ $a->shop }}</td><td>{{ $a->accepted_at }}</td><td>£{{ number_format($a->monthly_total_pence / 100, 2) }}</td><td>{{ $a->status }}</td><td>{{ $a->crm_status }} {{ $a->crm_ref }}</td></tr>
@empty<tr><td colspan="5" class="empty">None yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
