@extends('ra.layout')
@section('title','Giveaways')
@section('topbar','Giveaways')
@section('content')
<div class="page-head"><div><div class="eyebrow"><a href="{{ route('ra.discounts') }}">Discounts and promo codes</a></div><h1>Giveaways</h1>
<p class="muted">Run a free prize draw. Entry is free and private, the terms are shown before anyone enters, and winners are drawn at random once it closes. Nothing is posted or sent for you.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Your giveaways</h2>
<table><thead><tr><th>Giveaway</th><th>Winners</th><th>Dates</th><th>Status</th></tr></thead><tbody>
@forelse($giveaways as $g)<tr><td><a href="{{ route('ra.giveaways.show', $g->id) }}"><strong>{{ $g->title }}</strong></a></td>
<td>{{ $g->local_winners }} local, {{ $g->uk_winners }} UK-wide</td>
<td>{{ \Carbon\Carbon::parse($g->starts_at)->format('j M') }} to {{ \Carbon\Carbon::parse($g->ends_at)->format('j M Y') }}</td>
<td>{{ ['draft' => 'Draft', 'open' => 'Open for entries', 'closed' => 'Closed, ready to draw', 'drawn' => 'Drawn'][$g->status] ?? $g->status }}</td></tr>
@empty<tr><td colspan="4" class="muted">No giveaways yet.</td></tr>@endforelse</tbody></table></div>
<div class="card"><h2>New giveaway</h2>
@include('ra.giveaways._form', ['action' => route('ra.giveaways.store'), 'button' => 'Save as draft'])</div>
@endsection
