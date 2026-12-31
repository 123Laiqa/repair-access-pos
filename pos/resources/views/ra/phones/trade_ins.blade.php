@extends('ra.layout')
@php $raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'trade-ins', 'Finished trade-ins'); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">What you bought from customers, newest first.</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.tradein') }}">New trade-in</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
