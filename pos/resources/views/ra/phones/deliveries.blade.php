@extends('ra.layout')
@section('title', 'Deliveries')
@section('topbar', 'Deliveries')
@section('content')
<div class="pagehead"><div><h1>Deliveries</h1><p class="sub">{{ ['open' => 'Still waiting for some of the phones.', 'finished' => 'Everything has arrived.'][$state] ?? 'Every time phones came into stock.' }}</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.add') }}">Add a delivery</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
