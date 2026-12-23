@extends('ra.layout')
@section('title','Till jobs')
@section('topbar','Sell')
@section('content')
@php($X = \App\Services\Till\RaTillExtras::class)
<style>.tj-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 14px}.tj{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr) minmax(280px,1.2fr);gap:14px;align-items:start;padding:14px 4px;border-top:1px solid var(--stroke)}.tj b{display:block;overflow-wrap:anywhere}.tj form{display:grid;grid-template-columns:150px minmax(0,1fr) auto;gap:8px}@media(max-width:900px){.tj{grid-template-columns:minmax(0,1fr)}}@media(max-width:480px){.tj form{grid-template-columns:1fr}}</style>
<div class="pagehead"><div><div class="eyebrow">Sales</div><h1>Till jobs</h1><p class="sub">Bills to pay, phones to unlock and parts to order, taken at the till. Mark each one as you do it.</p></div><a class="btn soft" href="{{ route('ra.checkout') }}">Back to the till</a></div>
<nav class="tj-tabs" aria-label="Filter">
@foreach([null => 'Everything', 'bill' => 'Bills', 'unlock' => 'Unlocks', 'order' => 'Special orders'] as $k => $n)<a class="btn {{ ($kind ?? '') === $k ? '' : 'light' }} small" @if(($kind ?? '') === $k) aria-current="page" @endif href="{{ route('ra.till.jobs', array_filter(['kind' => $k, 'show' => $all ? 'all' : null])) }}">{{ $n }}</a>@endforeach
<a class="btn light small" href="{{ route('ra.till.jobs', array_filter(['kind' => $kind, 'show' => $all ? null : 'all'])) }}">{{ $all ? 'Hide finished' : 'Show finished too' }}</a></nav>
<div class="card">
@forelse($rows as $x)
@php($d = json_decode($x->details ?? '', true) ?: [])
<div class="tj"><div><b>{{ $x->name }}</b><span class="tiny">{{ $X::KINDS[$x->kind][0] }}, £{{ number_format($x->price_pence / 100, 2) }}@if(!empty($d['network'])), locked to {{ $d['network'] }}@endif @if(!empty($d['supplier'])), supplier {{ $d['supplier'] }}@endif @if(!empty($d['expected'])), expected {{ \Illuminate\Support\Carbon::parse($d['expected'])->format('j M Y') }}@endif</span></div>
<div><b>{{ $x->customer ?: 'No customer chosen' }}</b><span class="tiny">@if($x->phone){{ $x->phone }}<br>@endif<a href="{{ route('ra.sales.show', $x->ra_sale_id) }}">Receipt #RA-{{ str_pad($x->ra_sale_id, 6, '0', STR_PAD_LEFT) }}</a>, {{ \Illuminate\Support\Carbon::parse($x->sold_at)->timezone('Europe/London')->format('j M, H:i') }}@if($manyBranches), {{ $x->branch }}@endif @if($x->refunds)<br><strong style="color:#94231f">Money refunded on this receipt</strong>@endif</span></div>
<form method="POST" action="{{ route('ra.till.jobs.update', $x->id) }}">@csrf<select name="status" aria-label="Status of {{ $x->name }}">@foreach($X::JOBS[$x->kind] as $k => $n)<option value="{{ $k }}" @selected($x->status === $k)>{{ $n }}</option>@endforeach</select><input name="note" maxlength="300" value="{{ $x->note }}" placeholder="Note or reference" aria-label="Note for {{ $x->name }}"><button class="btn soft small">Save</button>
@if($x->by_name)<span class="tiny" style="grid-column:1/-1">Last changed by {{ $x->by_name }}, {{ \Illuminate\Support\Carbon::parse($x->status_at)->timezone('Europe/London')->format('j M, H:i') }}</span>@endif</form></div>
@empty<p class="empty">{{ $all ? 'Nothing here yet. Bills, unlocks and special orders sold at the till show here.' : 'Nothing left to do.' }}</p>@endforelse
{{ $rows->links() }}</div>
@endsection
