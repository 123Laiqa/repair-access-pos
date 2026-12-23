@extends('ra.layout')
@section('title','Estimates')
@section('topbar','Sell')
@section('content')
@include('ra.estimates._style')
@php
    $gbp = fn ($p) => '£'.number_format($p / 100, 2);
    $here = fn ($s) => route('ra.estimates', array_filter(['status' => $s] + $f));
@endphp
@include('ra.estimates._tabs')
<div class="pagehead"><div><h1>Estimates</h1><p class="sub">Prices you gave before booking a repair.</p></div><a class="btn" href="{{ route('ra.estimates.new') }}">New estimate</a></div>
<nav class="es-c" aria-label="Status">
<a href="{{ $here(null) }}" @if(empty($f['status'])) aria-current="page" @endif><span>All</span><b>{{ array_sum(array_map(fn ($c) => (int) $c->n, $counts)) }}</b><small>{{ $gbp(array_sum(array_map(fn ($c) => (int) $c->v, $counts))) }}</small></a>
@foreach(\App\Services\RaEstimates::STATUSES + ['expired' => 'Out of date'] as $k => $n)<a href="{{ $here($k) }}" @if(($f['status'] ?? '') === $k) aria-current="page" @endif><span>{{ $n }}</span><b>{{ (int) ($counts[$k]->n ?? 0) }}</b><small>{{ $gbp((int) ($counts[$k]->v ?? 0)) }}</small></a>@endforeach</nav>
<div class="card"><form class="es-f" method="GET">@if(!empty($f['status']))<input type="hidden" name="status" value="{{ $f['status'] }}">@endif
<div class="field"><label for="q">Search</label><input id="q" type="search" name="q" maxlength="100" value="{{ $f['q'] ?? '' }}" placeholder="Name, phone, model or number"></div><div class="field"><label for="a">From</label><input id="a" type="date" name="from" value="{{ $f['from'] ?? '' }}"></div><div class="field"><label for="b">To</label><input id="b" type="date" name="to" value="{{ $f['to'] ?? '' }}"></div>
@if(count($branches) > 1)<div class="field"><label for="c">Branch</label><select id="c" name="branch"><option value="">All branches</option>@foreach($branches as $id => $n)<option value="{{ $id }}" @selected((int) ($f['branch'] ?? 0) === $id)>{{ $n }}</option>@endforeach</select></div>@endif<button class="btn soft">Show</button></form></div>
<div class="card">@forelse($rows as $e)
<a class="es-r" href="{{ route('ra.estimates.show', $e->id) }}"><div><b>{{ $e->name }}</b><span class="tiny">{{ \App\Services\RaEstimates::number($e->id) }}, {{ \Carbon\Carbon::parse($e->created_at)->timezone('Europe/London')->format('j M Y') }}</span></div><div>{{ trim($e->device_brand.' '.$e->device_model) ?: 'No device' }}<span class="tiny">{{ $e->phone ?: $e->email }}</span></div><div class="es-n"><b>{{ $gbp($e->total_pence) }}</b></div><div>@include('ra.estimates._state')</div></a>
@empty<p class="empty">{{ array_filter($f) ? 'No estimates match.' : 'No estimates yet.' }}</p>@endforelse
{{ $rows->links() }}</div>
@endsection
