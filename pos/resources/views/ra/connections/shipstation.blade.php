@extends('ra.layout')
@section('title','ShipStation')
@section('topbar','ShipStation')
@section('content')
<div class="page-head"><div><div class="eyebrow">INTEGRATIONS</div><h1>ShipStation</h1>
<p class="muted">If you print labels in ShipStation, Repair Access can bring the tracking number back onto the matching web order (WooCommerce, Shopify, eBay or Amazon). This only reads shipments: it never buys labels, sends addresses or changes anything in ShipStation, and it never takes stock off. Orders you have accepted are marked shipped; orders not yet accepted only get the tracking number.</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($c)
<div class="card"><h2>{{ $c->active ? 'Importing tracking' : 'Not importing' }}</h2>
@if($c->last_error)<p class="alert warning">{{ $c->last_error }}</p>@endif
<p class="muted">Open web orders without tracking: {{ $open }} ·
Last run: {{ $c->last_run_at ? \Carbon\Carbon::parse($c->last_run_at)->setTimezone('Europe/London')->format('j M H:i') : 'never' }}</p>
<div class="actions">
<form method="POST" action="{{ route('ra.shipstation.action', $c->active ? 'pause' : 'start') }}">@csrf<button class="btn {{ $c->active ? 'soft' : 'primary' }}" type="submit">{{ $c->active ? 'Pause importing' : 'Start importing' }}</button></form>
<form method="POST" action="{{ route('ra.shipstation.action', 'sync') }}">@csrf<button class="btn soft" type="submit" @disabled(!$c->active)>Import now</button></form>
<form method="POST" action="{{ route('ra.shipstation.action', 'disconnect') }}" onsubmit="return confirm('Disconnect ShipStation?')">@csrf<button class="btn soft" type="submit">Disconnect</button></form>
</div></div>@endif
<div class="card"><h2>{{ $c ? 'Settings' : 'Connect ShipStation' }}</h2>
<p class="muted">In ShipStation go to Settings, Account, API Settings and copy the API key and API secret. Both are stored encrypted and never shown again.</p>
<form method="POST" action="{{ route('ra.shipstation.save') }}">@csrf
<div class="field"><label>API key</label><input name="api_key" type="password" autocomplete="off" placeholder="{{ $c ? 'Saved. Paste a new one to replace it.' : '' }}"></div>
<div class="field"><label>API secret</label><input name="api_secret" type="password" autocomplete="off" placeholder="{{ $c ? 'Saved. Paste a new one to replace it.' : '' }}"></div>
<button class="btn primary" type="submit">Save</button></form></div>
@endsection
