@extends('ra.layout')
@section('title','PayPal')
@section('topbar','PayPal')
@section('content')
<div class="page-head"><div><div class="eyebrow">PAYMENTS</div><h1>PayPal</h1>
<p class="muted">Let customers pay repair payment links with PayPal as well as by card. The money goes straight to your own PayPal business account.</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card"><h2>{{ $s ? (($s->enabled ? 'Offered to customers' : 'Not offered yet').($s->sandbox ? ' · Sandbox' : ' · Live')) : 'Connect PayPal' }}</h2>
<p class="muted">In the PayPal Developer Dashboard, open Apps &amp; Credentials, create a REST app, and copy its Client ID and Secret. Use the Sandbox tab to test first. The secret is stored encrypted and checked with PayPal before saving.</p>
<form method="POST" action="{{ route('ra.paypal.save') }}">@csrf
<div class="field"><label>Client ID</label><input name="client_id" required maxlength="120" autocomplete="off" value="{{ old('client_id', $s->client_id ?? '') }}"></div>
<div class="field"><label>Secret</label><input name="secret" type="password" maxlength="120" autocomplete="new-password" placeholder="{{ $s ? 'Saved. Paste a new one to replace it.' : '' }}"></div>
<label class="check-row"><input type="hidden" name="sandbox" value="0"><input type="checkbox" name="sandbox" value="1" @checked($s->sandbox ?? true)> Sandbox (test money only)</label>
<label class="check-row"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($s->enabled ?? false)> Offer PayPal on repair payment links</label>
<button class="btn primary" type="submit">Save</button></form></div>
@endsection
