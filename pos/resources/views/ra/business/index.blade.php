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

@if($assets['ok'] && !empty($assets['data']))
<div class="card"><h2>Work for you to check</h2>
@include('ra.business._status', ['res' => $assets])
<table class="table"><thead><tr><th>Item</th><th>Type</th><th>Status</th><th></th></tr></thead><tbody>
@foreach($assets['data'] as $a) @continue(!is_array($a) || !isset($a['id'], $a['title']))
<tr><td>{{ $a['title'] }}@if($a['branch'] ?? null)<div class="tiny">{{ $a['branch'] }}</div>@endif</td><td>{{ $a['type'] ?? '' }} {{ ($a['channel'] ?? null) ? '· ' . $a['channel'] : '' }}</td><td><span class="badge">{{ $a['status'] ?? '' }}</span></td>
<td>@if($a['awaiting_decision_on_version'] ?? null)<a class="btn primary" href="{{ route('ra.business.approval', $a['id']) }}">Review v{{ $a['awaiting_decision_on_version'] }}</a>@else<a href="{{ route('ra.business.approval', $a['id']) }}">View</a>@endif</td></tr>
@endforeach</tbody></table></div>
@endif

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

@if($metrics['ok'] && !empty($metrics['data']))
<div class="card"><h2>Results</h2>
@include('ra.business._status', ['res' => $metrics])
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
@foreach($metrics['data'] as $m) @continue(!is_array($m) || !isset($m['source']))
<div style="border:1px solid #e5e7eb;border-radius:10px;padding:12px"><b>{{ $m['source'] }}</b><div class="tiny">{{ \Illuminate\Support\Carbon::parse($m['period_start'] ?? 'now')->format('d M') }} – {{ \Illuminate\Support\Carbon::parse($m['period_end'] ?? 'now')->format('d M Y') }}</div>
@foreach(($m['metrics'] ?? []) as $k => $v)<div style="display:flex;justify-content:space-between"><span>{{ ucfirst(str_replace('_', ' ', $k)) }}</span><b>{{ $v === null ? 'not available' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.') }}</b></div>@endforeach
<div class="tiny" style="margin-top:6px">{{ ($m['origin'] ?? '') === 'manual' ? 'Entered by Soft Access' : 'Synced' }}{{ ($m['synced_at'] ?? null) ? ' · ' . \Illuminate\Support\Carbon::parse($m['synced_at'])->timezone('Europe/London')->format('d M H:i') : '' }}</div></div>
@endforeach</div></div>
@endif

@if($invoices['ok'] && !empty($invoices['data']))
<div class="card"><h2>Soft Access invoices</h2>
@include('ra.business._status', ['res' => $invoices])
<table class="table"><thead><tr><th>Invoice</th><th>Issued</th><th>Due</th><th>Status</th><th style="text-align:right">Total</th><th style="text-align:right">Left to pay</th></tr></thead><tbody>
@foreach($invoices['data'] as $i) @continue(!is_array($i) || !isset($i['number']))
<tr><td>{{ $i['number'] }}</td><td>{{ $i['issue_date'] ?? '' }}</td><td>{{ $i['due_date'] ?? '' }}</td><td><span class="badge">{{ $i['status'] ?? '' }}</span></td>
<td style="text-align:right">£{{ number_format(((int) ($i['total'] ?? 0)) / 100, 2) }}</td><td style="text-align:right">£{{ number_format(((int) ($i['balance'] ?? 0)) / 100, 2) }}</td></tr>
@endforeach</tbody></table></div>
@endif
@endif
@endsection
