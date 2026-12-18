@extends('ra.layout')
@section('title','Aircall')
@section('topbar','Aircall')
@section('content')
<div class="page-head"><div><div class="eyebrow">INTEGRATIONS</div><h1>Aircall</h1>
<p class="muted">When a customer rings your Aircall number, the agent sees their name and open repairs on the call in Aircall. Only calls from numbers that match exactly one of your customers get a card; nothing is sent for unknown numbers.</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($c)
<div class="card"><h2>{{ $c->active ? 'Caller look-up on' : 'Caller look-up off' }}</h2>
<p class="muted">Cards shown: {{ $c->cards_sent }} · Last matched call: {{ $c->last_call_at ? \Carbon\Carbon::parse($c->last_call_at)->setTimezone('Europe/London')->format('j M H:i') : 'none yet' }}</p>
<p>In Aircall open Integrations &amp; API, Webhooks, add a webhook with this address and tick the <strong>call.created</strong> event:</p>
<p><input readonly value="{{ $hook }}" style="width:100%" onclick="this.select()"></p>
<div class="actions">
<form method="POST" action="{{ route('ra.aircall.action', $c->active ? 'pause' : 'start') }}">@csrf<button class="btn {{ $c->active ? 'soft' : 'primary' }}" type="submit">{{ $c->active ? 'Pause' : 'Start' }}</button></form>
<form method="POST" action="{{ route('ra.aircall.action', 'disconnect') }}" onsubmit="return confirm('Disconnect Aircall?')">@csrf<button class="btn soft" type="submit">Disconnect</button></form>
</div></div>@endif
<div class="card"><h2>{{ $c ? 'Settings' : 'Connect Aircall' }}</h2>
<p class="muted">In Aircall open Integrations &amp; API, API keys, and create a key: copy the API ID and API token. The token is stored encrypted and checked with Aircall before saving. The webhook token (shown by Aircall after you add the webhook) is optional extra protection.</p>
<form method="POST" action="{{ route('ra.aircall.save') }}">@csrf
<div class="field"><label>API ID</label><input name="api_id" required maxlength="80" autocomplete="off" value="{{ old('api_id', $c->api_id ?? '') }}"></div>
<div class="field"><label>API token</label><input name="api_token" type="password" maxlength="80" autocomplete="new-password" placeholder="{{ $c ? 'Saved. Paste a new one to replace it.' : '' }}"></div>
<div class="field"><label>Webhook token (optional)</label><input name="webhook_token" type="password" maxlength="120" autocomplete="off"></div>
<button class="btn primary" type="submit">Save</button></form></div>
@endsection
