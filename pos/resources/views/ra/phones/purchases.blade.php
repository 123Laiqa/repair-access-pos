@extends('ra.layout')
@section('title', 'Orders to suppliers')
@section('topbar', 'Orders to suppliers')
@section('content')
<div class="pagehead"><div><h1>Orders to suppliers</h1><p class="sub">What you ordered, what has come in and what is still to come.</p></div><div class="actions"><a class="btn" href="{{ route('ra.po.index') }}#new-order-heading">New order</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
