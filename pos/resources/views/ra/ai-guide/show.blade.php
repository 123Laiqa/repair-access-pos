@extends('ra.layout')
@section('title', 'AI use and limits')
@section('topbar', 'AI use and limits')
@section('content')
<style>.ai-m{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:16px}.ai-m .card{margin:0}.ai-m b.n{display:block;font-size:30px;line-height:1.15;margin:6px 0 10px}.ai-m progress{width:100%;height:10px;accent-color:#12568d}.ai-m .full progress{accent-color:#b3261e}</style>
<div class="pagehead"><div><h1>AI use and limits</h1><p class="sub">{{ $package ? 'Your package: '.$package.'.' : 'Your shop has no AI package yet.' }}</p></div><div class="actions">@include('ra.ai-guide._how')@if(\App\Services\RaResell::shopFacing())<a class="btn light" href="{{ route('ra.services') }}">AI and message services</a>@endif</div></div>
<div class="ai-m">
@foreach($meters as $m)
@php
    $left = $m['used'] === null ? null : max(0, $m['limit'] - $m['used']);
@endphp
<section class="card {{ $left === 0 ? 'full' : '' }}"><h2>{{ $m['name'] }}</h2>
@if($left !== null)
<b class="n">{{ number_format($left) }} left</b>
<progress value="{{ min($m['used'], $m['limit']) }}" max="{{ max(1, $m['limit']) }}" aria-label="{{ $m['name'] }} used">{{ $m['used'] }}</progress>
<p>{{ number_format($m['used']) }} of {{ number_format($m['limit']) }} {{ $m['unit'] }} used {{ $m['per'] }}.</p>
@if($left === 0)<p><b>You've reached the limit.</b> It starts again {{ $m['per'] === 'today' ? 'tomorrow' : 'on the 1st of next month' }}.</p>@endif
@endif
@if($m['note'])<p class="muted">{{ $m['note'] }}</p>@endif
</section>
@endforeach
</div>
@include('ra.grow._gifts')
@endsection
