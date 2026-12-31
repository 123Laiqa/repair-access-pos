@extends('ra.layout')
@php $raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'user-activity', \App\Services\Phones\OldRepairPages::say(auth()->user(), 'User activity', 'people')); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">What each person did in the POS.</p></div></div>
@include('ra.phones._nav')
@if($each->isNotEmpty())<p>@foreach($each as $n => $c)<span class="pill">{{ $n }}: {{ number_format($c) }}</span> @endforeach</p>@endif
@include('ra.phones._list')
@endsection
