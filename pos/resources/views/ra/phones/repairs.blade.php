@extends('ra.layout')
@section('title', $title)
@section('topbar', 'Shop repairs')
@section('content')
<div class="pagehead"><div><h1>{{ $title }}</h1><p class="sub">{{ $sub }}</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.phones.repairs.handover') }}">Hand over</a><a class="btn" href="{{ route('ra.phones.repairs.new') }}">Book in</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
