@extends('ra.layout')
@php
// A shop that is matched to its old POS sees the old title over the views its old POS has too (OldRepairPages, or OldWords where it holds one). Everybody else sees ours, as before.
$raView = is_string(request('view')) ? request('view') : ''; $raList = ['' => 'phone-moves', 'model' => 'moves-by-model', 'tech' => 'moves-by-technician'][$raView] ?? null;
$raTitle = $raList ? \App\Services\Phones\OldWords::title(auth()->user(), $raList, \App\Services\Phones\OldRepairPages::title(auth()->user(), 'moves', $raView, 'Move log')) : 'Move log';
@endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">Every time a phone changed place, and who moved it.</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.move') }}">Move phones</a></div></div>
@include('ra.phones._nav')
@if($operations ?? false)
<a class="btn soft ph-hide" href="{{ route('ra.phones.moves', ['view' => 'batches'] + request()->only(['from', 'until'])) }}">View totals by operation</a>
@endif
@if($totals->isNotEmpty())<p>@foreach($totals as $s)<span class="pill">{{ $s->was }} to {{ $s->now }}: {{ $s->n }}</span> @endforeach</p>@endif
@isset($pendingNow)
<div class="card"><h2>Pending repairs</h2>
<p>Phones with technicians now, independent of the movement dates below.</p>
<ul>
@forelse($pendingNow as $tech)
<li>{{ $tech->id ? $tech->name.' #'.$tech->id : 'No linked technician' }} · {{ $tech->units }}</li>
@empty
<li>No phones with technicians.</li>
@endforelse
</ul></div>
@endisset
@include('ra.phones._list')
@endsection
