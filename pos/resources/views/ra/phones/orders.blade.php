@extends('ra.layout')
@php $raTitle = \App\Services\Phones\OldWords::title(auth()->user(), $done ? 'orders-done' : 'orders-open', $done ? 'Finished orders' : 'Orders to send'); @endphp
@section('title', $raTitle)
@section('topbar', 'Customer orders')
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">{{ $done ? 'Sent, closed or taken off.' : 'What customers have asked for. An order holds no stock back.' }}</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.order.new') }}">New order</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
