@extends('ra.layout')
@php $raW = fn (string $ours) => $ours === 'Accounts' && $show === 'balances' ? 'Debtors & Creditors' : \App\Services\Phones\OldAccountPages::say(auth()->user(), $ours, 'list'); @endphp
@section('title', $raW('Accounts'))
@section('topbar', $raW('Accounts'))
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); @endphp
<div class="pagehead"><div><h1>{{ $raW('Accounts') }}</h1><p class="sub">Everyone you sell to, buy from or pay, with what is owed.</p></div><div class="actions"><a class="btn" href="{{ route('ra.accounts.new') }}">{{ $raW('New account') }}</a></div></div>
@include('ra.phones._nav')
<style>.ac-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:14px;margin-bottom:18px}.ac-sum .card{margin:0;color:var(--ink)}.ac-sum b{display:block;font-size:24px;margin-top:4px}</style>
<div class="ac-sum"><a class="card" href="{{ route('ra.accounts', ['show' => 'owe_us']) }}">They owe you<b>{{ $m($owed) }}</b></a><a class="card" href="{{ route('ra.accounts', ['show' => 'we_owe']) }}">You owe<b>{{ $m($owe) }}</b></a>
@foreach($banks->take(3) as $b)<a class="card" href="{{ route('ra.accounts.show', $b->id) }}">{{ $b->name }}<b>{{ $m($b->balance) }}</b></a>@endforeach</div>
@include('ra.phones._list')
@endsection
