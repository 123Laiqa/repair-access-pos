@extends('ra.layout')
@section('title', 'What is new')
@section('topbar', 'What is new')
@section('content')
<div class="pagehead"><div><h1>What is new</h1></div>@if(\App\Services\RaHelpGuides::available() && \App\Services\RaHelpGuides::canRead(auth()->user()))<div class="actions"><a class="btn soft" href="{{ route('ra.help') }}">How-to guides</a></div>@endif</div>
@include('ra.phones._nav')
@php $me = auth()->user(); $may = fn ($t) => !$t || ($t === 'owner' ? $me->ra_role === 'owner' : \App\Services\Phones\PhoneRules::may($me, $t)); @endphp
@foreach($news as $when => $items)<div class="card"><h2>{{ $when }}</h2>
@foreach($items as [$t, $w, $route, $tick])@continue(!$may($tick))<div style="padding:12px 0;border-top:1px solid var(--stroke)"><a href="{{ route($route) }}" style="font-weight:700">{{ $t }}</a><div>{{ $w }}</div></div>@endforeach</div>@endforeach
@endsection
