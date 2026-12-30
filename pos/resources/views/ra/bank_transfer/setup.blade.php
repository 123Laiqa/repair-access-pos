@extends('ra.layout')
@section('title','Bank details and top-ups')
@section('topbar','Bank payments')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin · <a href="{{ route('ra.admin.billing.bank') }}">Bank payments</a></div><h1>Bank details and top-ups</h1><p class="sub">Shops see these details when they pay for an Eva top-up or a Repair Agent plan.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
@if($missing)<div class="card"><h2>Before shops can use this</h2><ul style="margin:0;padding-left:18px">@foreach($missing as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
<div class="card"><h2>Our bank details</h2><p class="muted">Kept locked in the database. Empty all four boxes and save to stop offering bank transfer.</p>
<form method="POST" action="{{ route('ra.admin.billing.bank.details') }}" autocomplete="off">@csrf
<div class="form-grid">
<div class="field"><label for="bt-name">Name on the account</label><input id="bt-name" name="name" maxlength="70" value="{{ old('name', $bank['name'] ?? '') }}"></div>
<div class="field"><label for="bt-bank">Bank (you can leave this empty)</label><input id="bt-bank" name="bank" maxlength="60" value="{{ old('bank', $bank['bank'] ?? '') }}"></div>
<div class="field"><label for="bt-sort">Sort code</label><input id="bt-sort" name="sort" inputmode="numeric" maxlength="12" value="{{ old('sort', $bank['sort'] ?? '') }}"></div>
<div class="field"><label for="bt-account">Account number</label><input id="bt-account" name="account" inputmode="numeric" maxlength="12" value="{{ old('account', $bank['account'] ?? '') }}"></div>
<div class="field"><label for="bt-password">Your password, to save</label><input id="bt-password" type="password" name="current_password" autocomplete="current-password" required></div>
</div><button class="btn">Save bank details</button></form></div>
<div class="card" id="top-ups"><h2>Eva top-ups</h2><p class="muted">Set each price and how many minutes with Eva it gives. Prices are before VAT; VAT is added only if it is on in Commissions &amp; billing.</p>
@foreach($packs->concat([null]) as $k)
<form method="POST" action="{{ route('ra.admin.billing.bank.pack') }}" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;border-top:1px solid var(--stroke);padding:14px 0">@csrf
@if($k)<input type="hidden" name="id" value="{{ $k->id }}">@endif
<label style="margin:0;display:grid;gap:6px">Price (£)<input name="price" inputmode="decimal" required value="{{ $k ? number_format($k->price_pence / 100, 2, '.', '') : '' }}" style="width:120px"></label>
<label style="margin:0;display:grid;gap:6px">Minutes with Eva<input name="minutes" type="number" min="1" max="100000" required value="{{ $k->minutes ?? '' }}" style="width:140px"></label>
<label style="margin:0;display:flex;align-items:center;gap:7px;min-height:41px"><input type="checkbox" name="active" value="1" style="width:auto;min-height:0" @checked(!$k || $k->active)> Shown to shops</label>
<button class="btn {{ $k ? 'light' : '' }}">{{ $k ? 'Save' : 'Add top-up' }}</button></form>
@endforeach</div>
@endsection
