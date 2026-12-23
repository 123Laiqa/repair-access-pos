@extends('ra.layout')
@section('title', 'How customers find you')
@section('topbar', 'Customers')
@section('content')
<style>.cs-row{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:end;padding:12px 0;border-top:1px solid var(--stroke,#d6e0ea)}.cs-row .field{margin:0;flex:1 1 200px;min-width:0}.cs-show{display:flex;gap:8px;align-items:center;min-height:44px;font-weight:600}.cs-show input{width:18px;height:18px;min-height:0}.cs-used{flex:0 0 120px;min-height:44px;display:flex;align-items:center}</style>
<div class="pagehead"><div><h1>How customers find you</h1><p class="sub">The answers staff can choose when they add a customer or a lead. Website and App are recorded by themselves.</p></div>
@if(\App\Services\Reports\RaShopReports::enabled((int) auth()->user()->ra_shop_id))<div class="actions"><a class="btn soft" href="{{ route('ra.reports.view', 'sources') }}">See the report</a></div>@endif</div>
<div class="card"><h2>Add an answer</h2>
<form method="POST" action="{{ route('ra.customer-sources.add') }}" class="cs-row" style="border:0;padding:0">@csrf
<div class="field"><label for="cs-new">Name</label><input id="cs-new" name="name" maxlength="60" required placeholder="e.g. Leaflet"></div><button class="btn">Add</button></form></div>
<div class="card"><h2>Your answers</h2>
@foreach($rows as $s)
<form method="POST" action="{{ route('ra.customer-sources.save', $s->key) }}" class="cs-row">@csrf
<div class="field"><label for="cs-{{ $s->key }}">Name</label><input id="cs-{{ $s->key }}" name="name" value="{{ $s->name }}" maxlength="60" required></div>
<label class="cs-show"><input type="checkbox" name="show" value="1" @checked(!$s->hidden)> Staff can choose it</label>
<span class="cs-used muted">{{ $s->used }} {{ $s->used === 1 ? 'customer' : 'customers' }}</span>
<button class="btn soft" aria-label="Save {{ $s->name }}">Save</button></form>
@endforeach
<p class="muted">Hiding an answer keeps it on the customers who already have it.</p></div>
@endsection
