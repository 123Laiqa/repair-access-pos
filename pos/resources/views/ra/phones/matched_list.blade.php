@extends('ra.layout')
@section('title', $title)
@section('topbar', $title)
@section('content')
<div class="pagehead">
    <div><h1>{{ $title }}</h1><p class="sub">{{ $description }}</p></div>
</div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
