@extends('ra.layout')
@section('title','Klaviyo')
@section('topbar','Klaviyo')
@section('content')
<div class="page-head"><div><div class="eyebrow">INTEGRATIONS</div><h1>Klaviyo</h1>
<p class="muted">Send your newsletter subscribers to a Klaviyo list. Only people who ticked the newsletter consent box are sent. Nobody is re-subscribed: if someone unsubscribes in Klaviyo or here, it's copied to the other side.</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($c)
<div class="card"><h2>{{ $c->list_name ?: $c->list_id }} · {{ $c->active ? 'Syncing' : 'Not syncing' }}</h2>
@if($c->last_error)<p class="alert warning">{{ $c->last_error }}</p>@endif
<p class="muted">Subscribed: {{ (int) ($counts['subscribed'] ?? 0) }} · Unsubscribed: {{ (int) ($counts['unsubscribed'] ?? 0) }} · Waiting to send: {{ $waiting }} ·
Last run: {{ $c->last_run_at ? \Carbon\Carbon::parse($c->last_run_at)->setTimezone('Europe/London')->format('j M H:i') : 'never' }}</p>
<div class="actions">
<form method="POST" action="{{ route('ra.klaviyo.action', $c->active ? 'pause' : 'start') }}">@csrf<button class="btn {{ $c->active ? 'soft' : 'primary' }}" type="submit">{{ $c->active ? 'Pause syncing' : 'Start syncing' }}</button></form>
<form method="POST" action="{{ route('ra.klaviyo.action', 'sync') }}">@csrf<button class="btn soft" type="submit" @disabled(!$c->active)>Sync now</button></form>
<form method="POST" action="{{ route('ra.klaviyo.action', 'disconnect') }}" onsubmit="return confirm('Disconnect Klaviyo?')">@csrf<button class="btn soft" type="submit">Disconnect</button></form>
</div></div>@endif
<div class="card"><h2>{{ $c ? 'Settings' : 'Connect Klaviyo' }}</h2>
<p class="muted">In Klaviyo go to Settings, API keys and create a private key with read and write access to Lists, Profiles and Subscriptions. The List ID is under Lists &amp; segments, the list, Settings. The key is stored encrypted.</p>
<form method="POST" action="{{ route('ra.klaviyo.save') }}">@csrf
<div class="field"><label>API key</label><input name="api_key" type="password" autocomplete="off" placeholder="{{ $c ? 'Saved. Paste a new one to replace it.' : '' }}"></div>
<div class="field"><label>List ID</label><input name="list_id" required maxlength="20" value="{{ old('list_id', $c->list_id ?? '') }}"></div>
<button class="btn primary" type="submit">Save</button></form></div>
@endsection
