@extends('ra.layout')
@section('title','All reports')
@section('topbar','Reports')
@section('content')
@include('ra.reports._style')
<div class="pagehead"><div><div class="eyebrow">Reports</div><h1>All reports</h1><p class="sub">Star the ones you use most to keep them at the top.</p></div></div>
@php($card = function ($k) use ($list, $stars) { return ['k' => $k, 'd' => $list[$k], 'on' => in_array($k, $stars, true)]; })
@php($groups = collect($list)->keys()->groupBy(fn ($k) => $list[$k][1])->all())
@php($mine = array_values(array_filter(array_keys($list), fn ($k) => in_array($k, $stars, true))))
@foreach(($mine ? ['Starred' => $mine] : []) + $groups as $g => $keys)
<section class="card" aria-labelledby="g-{{ $loop->index }}"><h2 id="g-{{ $loop->index }}">{{ $g }}</h2><div class="rp-cards">
@foreach($keys as $k)@php($on = in_array($k, $stars, true))<div class="rp-card"><div><a href="{{ route('ra.reports.view', $k) }}">{{ $list[$k][0] }}</a><p>{{ $list[$k][2] }}</p></div>
<form method="POST" action="{{ route('ra.reports.star', $k) }}">@csrf<button class="rp-star" aria-pressed="{{ $on ? 'true' : 'false' }}" aria-label="{{ $on ? 'Remove star from' : 'Star' }} {{ $list[$k][0] }}">{{ $on ? '★' : '☆' }}</button></form></div>@endforeach
</div></section>
@endforeach
@endsection
