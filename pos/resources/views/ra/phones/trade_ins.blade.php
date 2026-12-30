@extends('ra.layout')
@section('title', 'Finished trade-ins')
@section('topbar', 'Finished trade-ins')
@section('content')
<div class="pagehead"><div><h1>Finished trade-ins</h1><p class="sub">What you bought from customers, newest first.</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.tradein') }}">New trade-in</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
