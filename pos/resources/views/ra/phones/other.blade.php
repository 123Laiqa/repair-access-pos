@extends('ra.layout')
@section('title', 'Other items by supplier')
@section('topbar', 'Other items by supplier')
@section('content')
<div class="pagehead"><div><h1>Other items by supplier</h1><p class="sub">Accessories, parts and anything else without an IMEI.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.inventory') }}">Change a count</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
