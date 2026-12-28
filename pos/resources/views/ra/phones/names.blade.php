@extends('ra.layout')
@section('title', $word.'s')
@section('topbar', $word.'s')
@section('content')
<div class="pagehead"><div><h1>{{ $word }}s</h1><p class="sub">These come from the phones you add. Tap one to see its phones.</p></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
