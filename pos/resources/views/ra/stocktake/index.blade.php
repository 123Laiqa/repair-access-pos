@extends('ra.layout')
@section('title','Stocktake')
@section('topbar','Stocktake')
@section('content')
<div class="page-head"><div><div class="eyebrow">INVENTORY</div><h1>Stocktake</h1>
<p class="muted">Count stock while the till stays open. Each line remembers the stock level at the moment it was counted, so sales made during the count are kept when you post.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
@if($canLead)
<div class="card"><h2>Start a stocktake</h2><form method="POST" action="{{ route('ra.stocktake.store') }}">@csrf
<label>Branch<select name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
<label>Name<input name="name" maxlength="120" required value="Stocktake {{ now()->format('d M Y') }}"></label>
<button class="btn" type="submit">Start</button></form></div>
@endif
<div class="card"><h2>Stocktakes</h2>
@if($takes->isEmpty())<p class="muted">No stocktakes yet.</p>@else
<table class="table"><thead><tr><th>Name</th><th>Branch</th><th>Status</th><th>Started</th></tr></thead><tbody>
@foreach($takes as $t)<tr><td><a href="{{ route('ra.stocktake.show', $t->id) }}">{{ $t->name }}</a></td><td>{{ $t->branch_name }}</td><td>{{ ucfirst($t->status) }}</td><td>{{ \Carbon\Carbon::parse($t->created_at)->format('d M Y H:i') }}</td></tr>@endforeach
</tbody></table>@endif</div>
@endsection
