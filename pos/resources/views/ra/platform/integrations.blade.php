@extends('ra.layout')
@section('title','Integrations')
@section('topbar','Integrations')
@section('content')
<div class="page-head"><div><div class="eyebrow">CONNECT OTHER SYSTEMS</div><h1>Integrations</h1>
<p class="muted">Send your shop's events to another system with webhooks, or let another system read from Repair Access with an API key.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

@if(\App\Services\RaResell::shopFacing() && in_array(auth()->user()->ra_role, ['owner','manager'], true))<div class="alert">Text messages, WhatsApp, AI agents, promo videos and image storage can run through Repair Access with no sign-up: <a href="{{ route('ra.services') }}">Repair Access services</a>.</div>@endif
@if(!empty($directory))
<div class="card" data-integrations-directory><h2>All integrations</h2>
<p class="muted">What each one does and whether it works for your shop today. "Ready" means you can connect it now with your own account: use Set up.</p>
@foreach($directory as $group => $items)
<h3>{{ $group }}</h3>
<ul class="stack" style="list-style:none;padding:0">
@foreach($items as $i)
<li><strong>{{ $i['name'] }}</strong> · <span class="badge">{{ \App\Support\RaIntegrationsDirectory::LABELS[$i['state']] }}</span> <span class="muted">{{ $i['note'] }}</span>@if(($i['owner'] ?? 'shop') === 'platform') <span class="badge">Runs through Repair Access</span>@endif @if($i['url']) <a href="{{ $i['url'] }}">Set up</a>@endif</li>
@endforeach
</ul>
@endforeach
</div>
@endif

@if($hooks)
<div class="card"><h2>Webhooks</h2>
<p class="muted">Each event is posted as JSON to your https address within a few minutes. Check the header X-RepairAccess-Signature: it is t=time,v1=HMAC-SHA256 of "time.body" with your signing secret. Failed deliveries are retried for about 9 hours.</p>
<table><thead><tr><th>Address</th><th>Events</th><th>State</th><th></th></tr></thead><tbody>
@forelse($endpoints as $e)<tr><td>{{ $e->url }}@if($e->description)<br><span class="muted">{{ $e->description }}</span>@endif @if(($e->managed_by ?? null) === 'zapier')<br><span class="muted">Zapier adds and removes this itself when you switch the Zap on or off.</span>@endif</td>
<td>{{ implode(', ', json_decode($e->events, true) ?: []) }}@if($e->include_customer_details)<br><span class="muted">with customer name and contact details</span>@endif</td>
<td>{{ $e->active ? 'On' : 'Off' }}@if($e->disabled_reason)<br><span class="muted">{{ $e->disabled_reason }}</span>@elseif($e->failure_streak)<br><span class="muted">{{ $e->failure_streak }} failed in a row</span>@endif</td>
<td><form method="POST" action="{{ route('ra.integrations.webhooks.test', $e->id) }}">@csrf<button class="btn light small">Send test</button></form>
<form method="POST" action="{{ route('ra.integrations.webhooks.toggle', $e->id) }}">@csrf<button class="btn light small">{{ $e->active ? 'Switch off' : 'Switch on' }}</button></form>
<form method="POST" action="{{ route('ra.integrations.webhooks.rotate', $e->id) }}">@csrf<button class="btn light small">New secret</button></form>
<form method="POST" action="{{ route('ra.integrations.webhooks.delete', $e->id) }}">@csrf<input type="hidden" name="confirm" value="1"><button class="btn light small" onclick="return confirm('Remove this webhook?')">Remove</button></form></td></tr>
@empty<tr><td colspan="4" class="muted">No webhooks yet.</td></tr>@endforelse</tbody></table>
<h3>Add a webhook</h3>
<form method="POST" action="{{ route('ra.integrations.webhooks.add') }}">@csrf
<label>Address <input name="url" type="url" maxlength="500" required placeholder="https://example.com/hooks/repair-access" value="{{ old('url') }}"></label>
<label>Description <input name="description" maxlength="120" value="{{ old('description') }}"></label>
<fieldset><legend>Events</legend>@foreach($events as $key => $label)<label><input type="checkbox" name="events[]" value="{{ $key }}" checked> {{ $label }} <span class="muted">{{ $key }}</span></label>@endforeach</fieldset>
<label><input type="checkbox" name="include_customer_details" value="1"> Include the customer's name, phone and email</label>
<p class="muted">Leave this off unless the other system needs them. Without it, only the customer number is sent.</p>
<button class="btn primary" type="submit">Add webhook</button></form></div>

<div class="card"><h2>Recent deliveries</h2><table><thead><tr><th>#</th><th>Event</th><th>State</th><th>Tries</th><th>Last answer</th><th></th></tr></thead><tbody>
@forelse($deliveries as $d)<tr><td>{{ $d->id }}</td><td>{{ $d->event }}</td><td>{{ $d->status }}</td><td>{{ $d->attempts }}</td>
<td>{{ $d->last_status_code }} {{ $d->last_error }}</td>
<td>@if($d->status === 'failed')<form method="POST" action="{{ route('ra.integrations.deliveries.retry', $d->id) }}">@csrf<button class="btn light small">Try again</button></form>@endif</td></tr>
@empty<tr><td colspan="6" class="muted">Nothing sent yet.</td></tr>@endforelse</tbody></table></div>
@endif

@if($apiKeys)
<div class="card"><h2>API keys</h2>
<p class="muted">Use a key in the Authorization header as "Bearer" plus the key. Each key does one job. Revoke a key straight away if it may have leaked.</p>
<table><thead><tr><th>Name</th><th>Added</th><th>Last used</th><th></th></tr></thead><tbody>
@forelse($keys as $k)<tr><td>{{ $k->name }}</td><td>{{ substr((string) $k->created_at, 0, 10) }}</td><td>{{ $k->last_used_at ? substr((string) $k->last_used_at, 0, 16) : 'never' }}</td>
<td>@if($k->revoked_at)<span class="muted">revoked</span>@else<form method="POST" action="{{ route('ra.integrations.keys.revoke', $k->id) }}">@csrf<button class="btn light small" onclick="return confirm('Revoke this key?')">Revoke</button></form>@endif</td></tr>
@empty<tr><td colspan="4" class="muted">No keys yet.</td></tr>@endforelse</tbody></table>
@if(\App\Http\Controllers\RaZapierApiController::available())<p class="muted">To connect Zapier, make a key with one of the Zapier choices below and paste it into the Repair Access app in Zapier. Revoking the key stops every Zap that uses it.</p>@endif
<h3>New key</h3>
<form method="POST" action="{{ route('ra.integrations.keys.issue') }}" class="grid">@csrf
<label>Name <input name="name" maxlength="100" required placeholder="Website booking form"></label>
<label>What it can do <select name="scope">@foreach($scopes as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<button class="btn primary" type="submit">Create key</button></form></div>
@endif
@endsection
