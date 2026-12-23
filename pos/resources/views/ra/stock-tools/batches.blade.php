@extends('ra.layout')
@section('title', 'Refurb batches')
@section('topbar', 'Stock')
@section('content')
<div class="pagehead"><div><h1>Refurb batches</h1><p class="sub">Start several devices together. They can’t be sold until each one passes its quality check.</p></div></div>
@include('ra.stock-tools._tabs')
<form class="card" method="POST" action="{{ route('ra.stock-tools.batches.create') }}"><h2>New batch</h2>@csrf<div class="ct-f"><div class="field"><label for="rb-n">Name</label><input id="rb-n" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="For example: trade-ins, week 3"></div><div class="field"><label for="rb-b">Branch</label><select id="rb-b" name="branch">@foreach($branches as $id => $n)<option value="{{ $id }}" @selected((int) old('branch') === $id)>{{ $n }}</option>@endforeach</select></div><div class="field"><label for="rb-t">Note (optional)</label><input id="rb-t" name="note" maxlength="300" value="{{ old('note') }}"></div></div>
<div class="field" style="margin-top:12px"><label for="rb-s">IMEIs or serials, one on each line</label><textarea id="rb-s" name="serials" rows="5" required>{{ old('serials') }}</textarea></div><button class="btn">Start batch</button></form>
<div class="card">@forelse($rows as $b)@php $c = $counts[$b->id] ?? null; @endphp<a class="ct-row" style="grid-template-columns:minmax(0,1fr) auto;color:inherit" href="{{ route('ra.stock-tools.batch', $b->id) }}"><span><b>{{ $b->name }}</b><span class="tiny">{{ $branches[$b->ra_branch_id] ?? '' }}, {{ \App\Services\RaStaffHours::local($b->created_at)->format('j M Y') }}</span></span><span class="ct-num">{{ (int) ($c->finished ?? 0) }} of {{ (int) ($c->total ?? 0) }} finished</span></a>@empty<p>No batches yet.</p>@endforelse
<div class="pagination">{{ $rows->links() }}</div></div>
@endsection
