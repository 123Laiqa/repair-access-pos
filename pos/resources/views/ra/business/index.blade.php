@extends('ra.layout')
@section('title','My Business Services')
@section('topbar','My Business Services')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Soft Access</div><h1>My Business Services</h1>
<p class="sub">Your website, apps, marketing and support with Soft Access, and any requests you've raised.@if($me['ok'] && isset($me['data']['client']['name'])) Signed in for <b>{{ $me['data']['client']['name'] }}</b>.@endif</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@include('ra.business._status', ['res' => $me])
@if($me['ok'])
<div class="card"><h2>Your services</h2>
@if(!$services['ok'] || empty($services['data']))<p class="sub">No services listed yet.</p>@else
<table class="table"><thead><tr><th>Service</th><th>Type</th><th>Status</th><th>Branch</th><th>Renews</th></tr></thead><tbody>
@foreach($services['data'] as $s) @continue(!is_array($s) || !isset($s['name']))<tr><td>{{ $s['name'] }}@if(($s['domain'] ?? null))<div class="tiny">{{ ($s['domain'] ?? null) }}</div>@endif</td><td>{{ ($s['type'] ?? null) }}</td><td><span class="badge">{{ ($s['status'] ?? null) }}</span></td>
<td>{{ ($s['branch'] ?? null) ?? 'Whole business' }}</td><td>{{ ($s['renews_on'] ?? null) ? \Illuminate\Support\Carbon::parse(($s['renews_on'] ?? null))->format('d M Y') : '—' }}</td></tr>@endforeach
</tbody></table>@endif</div>

<div class="card"><h2>Ask Soft Access for something</h2>
@error('crm')<div class="notice" style="background:#fef2f2;border-color:#fecaca;color:#991b1b">{{ $message }}</div>@enderror
<form method="post" action="{{ route('ra.business.store') }}">@csrf
<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idem) }}">
<div class="form-grid">
<div class="field"><label for="bs-category">What is it about?</label><select id="bs-category" name="category" required>@foreach($categories as $k => $l)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $l }}</option>@endforeach</select></div>
@if(count($me['data']['branches'] ?? []) > 1 && ($me['data']['user']['all_branches'] ?? false))
<div class="field"><label for="bs-branch">Branch</label><select id="bs-branch" name="branch_id"><option value="">Whole business</option>@foreach($me['data']['branches'] as $b)<option value="{{ $b['id'] }}" @selected(old('branch_id') == $b['id'])>{{ $b['name'] }}</option>@endforeach</select></div>
@endif
</div>
<div class="field"><label for="bs-subject">Short summary</label><input id="bs-subject" name="subject" maxlength="190" required value="{{ old('subject') }}" placeholder="e.g. Change the homepage banner for Christmas"></div>
<div class="field"><label for="bs-desc">Details</label><textarea id="bs-desc" name="description" rows="5" required>{{ old('description') }}</textarea></div>
<button class="btn primary">Send request</button>
</form></div>

<div class="card"><h2>Your requests</h2>
@include('ra.business._status', ['res' => $tickets])
@if($tickets['ok'] && !empty($tickets['data']))
<table class="table"><thead><tr><th>Ref</th><th>Request</th><th>Branch</th><th>Status</th><th>Updated</th></tr></thead><tbody>
@foreach($tickets['data'] as $t) @continue(!is_array($t) || !isset($t['id'], $t['subject']))<tr><td><a href="{{ route('ra.business.show', $t['id']) }}">{{ $t['id'] }}</a></td><td><a href="{{ route('ra.business.show', $t['id']) }}">{{ $t['subject'] }}</a></td>
<td>{{ ($t['branch'] ?? null) ?? 'Whole business' }}</td><td><span class="badge">{{ ($t['status'] ?? '') }}</span></td><td class="tiny">{{ \Illuminate\Support\Carbon::parse($t['updated_at'] ?? 'now')->timezone('Europe/London')->format('d M H:i') }}</td></tr>@endforeach
</tbody></table>
@elseif($tickets['ok'])<p class="sub">You haven't raised any requests yet.</p>@endif
</div>
@endif
@endsection
