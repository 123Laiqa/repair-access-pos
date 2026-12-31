@extends('ra.layout')
@php $O = \App\Services\Phones\OldAccountPages::class; $old = $O::on(auth()->user()); $w = fn (string $ours) => $O::say(auth()->user(), $ours, 'ledger'); @endphp
@section('title', $w('Ledger'))
@section('topbar', $w('Ledger'))
@section('content')
<div class="pagehead"><div><h1>{{ $w('Ledger') }}</h1><p class="sub">Every line on one account, with its balance.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.accounts') }}">All accounts</a></div></div>
@include('ra.phones._nav')
<form class="card" method="get" style="max-width:760px">
@if($old){{-- A shop that is matched to its old POS: the old words in the old order. The two dates are our way of giving its one "Date Range". --}}
<div class="pw"><div class="field" style="--w:12"><label for="l-a">{{ $w('Account') }}</label><input id="l-a" name="account" list="l-l" required autocomplete="off" maxlength="300" placeholder="Search by name"><datalist id="l-l">@foreach($accounts as $a)<option value="{{ $a->name }}{{ $a->phone ? ' · '.$a->phone : '' }} · #{{ $a->id }}">@endforeach</datalist></div><div style="--w:12"><a class="btn soft" href="{{ route('ra.accounts.new') }}" target="_blank" rel="noopener" title="{{ $O::MORE['ledger']['account'] }}" aria-label="{{ $O::MORE['ledger']['account'] }}">+</a></div></div>
<div class="pw" role="group" aria-labelledby="l-r" style="align-items:start"><b id="l-r" style="--w:24">{{ $O::MORE['ledger']['range'] }}</b><div class="field" style="--w:6"><label for="l-f">From</label><input id="l-f" type="date" name="from"></div><div class="field" style="--w:6"><label for="l-t">To</label><input id="l-t" type="date" name="to"></div><span class="tiny" style="--w:24">{{ $O::MORE['ledger']['empty'] }}</span></div>
@else
<div class="pw"><div class="field" style="--w:12"><label for="l-a">Account</label><input id="l-a" name="account" list="l-l" required autocomplete="off" maxlength="300" placeholder="Search by name"><datalist id="l-l">@foreach($accounts as $a)<option value="{{ $a->name }}{{ $a->phone ? ' · '.$a->phone : '' }} · #{{ $a->id }}">@endforeach</datalist></div>
<div class="field" style="--w:6"><label for="l-f">From</label><input id="l-f" type="date" name="from"></div><div class="field" style="--w:6"><label for="l-t">To</label><input id="l-t" type="date" name="to"></div></div>
@endif
<button class="btn" style="margin-top:16px">{{ $w('Show') }}</button></form>
@endsection
