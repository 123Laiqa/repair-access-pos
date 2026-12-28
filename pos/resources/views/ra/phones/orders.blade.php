@extends('ra.layout')
@section('title', $done ? 'Finished orders' : 'Orders to send')
@section('topbar', 'Customer orders')
@section('content')
<div class="pagehead"><div><h1>{{ $done ? 'Finished orders' : 'Orders to send' }}</h1><p class="sub">{{ $done ? 'Sent, closed or taken off.' : 'What customers have asked for. An order holds no stock back.' }}</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.order.new') }}">New order</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
