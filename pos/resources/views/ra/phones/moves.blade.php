@extends('ra.layout')
@section('title', 'Move log')
@section('topbar', 'Move log')
@section('content')
<div class="pagehead"><div><h1>Move log</h1><p class="sub">Every time a phone changed place, and who moved it.</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.move') }}">Move phones</a></div></div>
@include('ra.phones._nav')
@if($totals->isNotEmpty())<p>@foreach($totals as $s)<span class="pill">{{ $s->was }} to {{ $s->now }}: {{ $s->n }}</span> @endforeach</p>@endif
@include('ra.phones._list')
@endsection
