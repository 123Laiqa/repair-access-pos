@extends('ra.layout')
@section('title', $batch->name)
@section('topbar', 'Stock')
@section('content')
@php $S = \App\Services\Stock\RaStockTools::class; $by = $jobs->countBy('status'); $boss = in_array(auth()->user()->ra_role, ['owner', 'manager'], true); @endphp
<div class="pagehead"><div><h1>{{ $batch->name }}</h1><p class="sub">{{ $branchName }}, {{ \App\Services\RaStaffHours::local($batch->created_at)->format('j M Y') }}@if($batch->note). {{ $batch->note }}@endif</p></div><a class="btn light" href="{{ route('ra.stock-tools.batches') }}">All batches</a></div>
@include('ra.stock-tools._tabs')
@if(session('failed'))<div class="notice error" role="alert">Not added:<ul>@foreach(session('failed') as $s => $why)<li>{{ $s }}: {{ $why }}</li>@endforeach</ul></div>@endif
<div class="ct-cards">@foreach($S::STAGES as $k => $n)<div><span>{{ $n }}</span><b>{{ $by[$k] ?? 0 }}</b></div>@endforeach @if($boss)<div><span>Spent so far</span><b>£{{ number_format($jobs->sum(fn ($j) => $j->acquisition_pence + $j->parts_pence + $j->labour_pence) / 100, 2) }}</b><small>Devices, parts and labour</small></div>@endif</div>
<div class="card">@foreach($jobs as $j)<a class="ct-row" style="grid-template-columns:minmax(0,1fr) auto;color:inherit" href="{{ route('ra.refurb.show', $j->id) }}"><span><b>{{ $j->name }}</b><span class="tiny">{{ $j->serial }}</span></span><span class="pill">{{ $S::STAGES[$j->status] ?? $j->status }}@if($j->grade), grade {{ $j->grade }}@endif</span></a>@endforeach</div>
<form class="card" method="POST" action="{{ route('ra.stock-tools.batch.add', $batch->id) }}"><h2>Add more devices</h2>@csrf<div class="field"><label for="rb-s">IMEIs or serials, one on each line</label><textarea id="rb-s" name="serials" rows="3" required>{{ old('serials') }}</textarea></div><button class="btn soft">Add</button></form>
@endsection
