@extends('ra.layout')
@section('title', 'User activity')
@section('topbar', 'User activity')
@section('content')
<div class="pagehead"><div><h1>User activity</h1><p class="sub">What each person did in the POS.</p></div></div>
@include('ra.phones._nav')
@if($each->isNotEmpty())<p>@foreach($each as $n => $c)<span class="pill">{{ $n }}: {{ number_format($c) }}</span> @endforeach</p>@endif
@include('ra.phones._list')
@endsection
