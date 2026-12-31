@extends('ra.layout')
@php $w = fn (string $ours) => \App\Services\Phones\OldAccountPages::say(auth()->user(), $ours, 'new'); @endphp
@section('title', $w('New account'))
@section('topbar', $w('New account'))
@section('content')
<div class="pagehead"><div><h1>{{ $w('New account') }}</h1><p class="sub">A customer, a supplier, a bank, or anyone else you pay or get paid by.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.accounts') }}">{{ $w('All accounts') }}</a></div></div>
@include('ra.phones._nav')
<form class="card" method="post" action="{{ route('ra.accounts.store') }}">@csrf
@include('ra.accounts._fields', ['a' => null])
<button class="btn" style="margin-top:16px">{{ $w('Add account') }}</button></form>
@endsection
