@extends('ra.layout')
@section('title','Help guides')
@section('topbar','Help guides')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Help guides</h1>
<p class="muted">Each guide has a customer guide that shop staff read in the POS once approved, and frontend and backend handover notes that only Super Admin staff can see. Every save keeps the earlier version.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<form method="GET" action="{{ route('ra.help.admin') }}" class="card"><label>Search guides and handover notes <input name="q" value="{{ $q }}" maxlength="100"></label> <button class="btn">Search</button></form>
<div class="card"><h2>Guides</h2>
<table><thead><tr><th>Guide</th><th>Topic</th><th>Status</th><th>Version</th></tr></thead><tbody>
@forelse($articles as $a)<tr><td><a href="{{ route('ra.help.admin.edit', $a->id) }}"><strong>{{ $a->title }}</strong></a>@unless($a->delivery_verified) <span class="badge warning">delivery not tested</span>@endunless</td>
<td>{{ $topics[$a->feature_key] ?? '' }}</td>
<td>{{ $a->status === 'approved' && (int) $a->approved_version === (int) $a->current_version ? 'Approved' : ($a->approved_version ? 'Changes waiting for approval' : 'Draft') }}@if($a->release_tag) <span class="muted">({{ $a->release_tag }})</span>@endif</td>
<td>{{ $a->current_version }}</td></tr>
@empty<tr><td colspan="4" class="muted">No guide matches.</td></tr>@endforelse</tbody></table></div>
@if($missing)<div class="card"><h2>Features with no guide yet ({{ count($missing) }})</h2><p class="muted">{{ implode(', ', $missing) }}</p></div>@endif
<div class="card"><h2>New guide</h2>
@include('ra.help._form', ['action' => route('ra.help.admin.store'), 'button' => 'Save as draft'])</div>
@endsection
