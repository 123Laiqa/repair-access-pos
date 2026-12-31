@extends('ra.layout')
@php
// A shop that is matched to its old POS sees the old title over the list (OldRepairPages, or OldWords where it holds one). Everybody else sees ours, as before.
$R = \App\Services\Phones\OldRepairPages::class; $raList = request()->routeIs('ra.phones.repairs.customers') ? 'repair-bookings' : (request('show') === 'all' ? 'repairs' : 'repairs-pending');
$title = \App\Services\Phones\OldWords::title(auth()->user(), $raList, $R::say(auth()->user(), $title, 'lists'));
@endphp
@section('title', $title)
@section('topbar', $R::say(auth()->user(), 'Shop repairs', 'group'))
@section('content')
<div class="pagehead"><div><h1>{{ $title }}</h1><p class="sub">{{ $sub }}</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.phones.repairs.handover') }}">Hand over</a><a class="btn" href="{{ route('ra.phones.repairs.new') }}">Book in</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
