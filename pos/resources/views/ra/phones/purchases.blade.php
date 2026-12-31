@extends('ra.layout')
@php $raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'purchase-orders', 'Orders to suppliers'); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">What you ordered, what has come in and what is still to come.</p></div><div class="actions"><a class="btn" href="{{ route('ra.po.index') }}#new-order-heading">New order</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
