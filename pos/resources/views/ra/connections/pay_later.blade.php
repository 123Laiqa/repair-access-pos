@extends('ra.layout')
@section('title',$name)
@section('topbar',$name)
@section('content')
<div class="page-head"><div><div class="eyebrow">PAYMENTS</div><h1>{{ $name }}</h1>
<p class="muted">Let customers pay repair payment links {{ $provider === 'klarna' ? 'later with Klarna' : 'in 4 instalments with Clearpay' }}. You need your own {{ $name }} merchant account; the money goes straight to it and {{ $name }} takes its fee from you, not the customer.</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card"><h2>{{ $s ? (($s->enabled ? 'Offered to customers' : 'Not offered yet').($s->sandbox ? ' · Test account' : ' · Live')) : 'Connect '.$name }}</h2>
<p class="muted">@if($provider === 'klarna')In the Klarna Merchant Portal open Settings, Klarna API keys, and create a key: you get a username and a password. Klarna's Playground gives test keys.@else In the Clearpay Merchant Portal your Merchant ID and Secret Key are under Account, API keys. Ask Clearpay for sandbox keys to test first.@endif
The secret is stored encrypted and checked with {{ $name }} before saving.</p>
<form method="POST" action="{{ route('ra.pay-later.save', $provider) }}">@csrf
<div class="field"><label>{{ $provider === 'klarna' ? 'API username' : 'Merchant ID' }}</label><input name="account_id" required maxlength="120" autocomplete="off" value="{{ old('account_id', $s->account_id ?? '') }}"></div>
<div class="field"><label>{{ $provider === 'klarna' ? 'API password' : 'Secret key' }}</label><input name="secret" type="password" maxlength="200" autocomplete="new-password" placeholder="{{ $s ? 'Saved. Paste a new one to replace it.' : '' }}"></div>
<label class="check-row"><input type="hidden" name="sandbox" value="0"><input type="checkbox" name="sandbox" value="1" @checked($s->sandbox ?? true)> Test account (no real money)</label>
<label class="check-row"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($s->enabled ?? false)> Offer on payment links</label>
<button class="btn primary" type="submit">Save</button></form></div>
@endsection
