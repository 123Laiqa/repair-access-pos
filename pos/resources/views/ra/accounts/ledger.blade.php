@extends('ra.layout')
@section('title', 'Ledger')
@section('topbar', 'Ledger')
@section('content')
<div class="pagehead"><div><h1>Ledger</h1><p class="sub">Every line on one account, with its balance.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.accounts') }}">All accounts</a></div></div>
@include('ra.phones._nav')
<form class="card" method="get" style="max-width:760px">
<div class="pw"><div class="field" style="--w:12"><label for="l-a">Account</label><input id="l-a" name="account" list="l-l" required autocomplete="off" maxlength="300" placeholder="Search by name"><datalist id="l-l">@foreach($accounts as $a)<option value="{{ $a->name }}{{ $a->phone ? ' · '.$a->phone : '' }} · #{{ $a->id }}">@endforeach</datalist></div>
<div class="field" style="--w:6"><label for="l-f">From</label><input id="l-f" type="date" name="from"></div><div class="field" style="--w:6"><label for="l-t">To</label><input id="l-t" type="date" name="to"></div></div>
<button class="btn" style="margin-top:16px">Show</button></form>
@endsection
