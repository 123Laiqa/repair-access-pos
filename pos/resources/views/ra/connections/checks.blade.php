@extends('ra.layout')
@section('title','IMEI checks')
@section('topbar','IMEI checks')
@section('content')
<div class="page-head"><div><div class="eyebrow">DEVICES</div><h1>IMEI checks</h1>
<p class="muted">Check whether a phone is reported lost or stolen, blocked, or still on finance before you buy it or take it in. {{ $used }} of {{ $limit }} checks used today.@if($price) Each check costs £{{ number_format($price/100,2) }}.@endif</p></div></div>
@if($testMode)<div class="alert warning">Test mode: results are made up and no real check is done. The 14th digit decides the answer (9 blocked, 8 finance owed, 7 no record, 6 error, anything else clear).</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($result)<div class="alert {{ $result->result === 'clear' && !$testMode ? 'success' : 'warning' }}" role="status"><strong>@if($testMode)Test result, not a real check: @endif{{ \App\Services\Connections\RaDeviceChecks::RESULTS[$result->result] }}</strong>
<div>IMEI {{ $result->imei }}@if($result->provider_reference) · reference {{ $result->provider_reference }}@endif</div></div>@endif
<div class="card" id="format-check"><h2>Free format check</h2>
<p class="muted">Checks that an IMEI has 15 digits and a correct last digit. It is free, is not saved and does not use a check. It does not tell you whether the phone is lost, stolen, blocked or on finance.</p>
@if(session('format_check'))<div class="alert {{ session('format_check')['ok'] ? 'success' : 'warning' }}" role="status">
@if(session('format_check')['ok'])<strong>The format is valid.</strong> This is not a lost, stolen or finance check.@else<strong>This isn't a valid IMEI.</strong> {{ session('format_check')['why'] }}@endif</div>@endif
<form method="POST" action="{{ route('ra.device-checks.format') }}" class="actions">@csrf
<input name="format_imei" required maxlength="30" inputmode="numeric" autocomplete="off" aria-label="IMEI to check the format of" value="{{ old('format_imei') }}" placeholder="15-digit IMEI">
<button class="btn soft" type="submit">Check format</button></form></div>
<div class="card"><h2>Lost, stolen and finance check</h2><form method="POST" action="{{ route('ra.device-checks.run') }}">@csrf
<div class="field"><label for="imei">IMEI (dial *#06# on the phone)</label><input data-camera-scan id="imei" name="imei" required maxlength="30" inputmode="numeric" autocomplete="off" value="{{ old('imei') }}"></div>
<div class="field"><label for="reason">Why</label><select id="reason" name="reason">@foreach(\App\Services\Connections\RaDeviceChecks::REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
<div class="field"><label for="branch">Branch</label><select id="branch" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="repair">Repair number (optional)</label><input id="repair" name="repair" maxlength="20" placeholder="RA-R1234"></div>
<button class="btn primary" type="submit">Check IMEI</button></form></div>
<div class="card"><h2>Recent checks</h2><table class="table"><thead><tr><th>When</th><th>IMEI</th><th>Result</th><th>Why</th><th>By</th></tr></thead><tbody>
@forelse($recent as $c)<tr><td>{{ \Carbon\Carbon::parse($c->created_at)->setTimezone('Europe/London')->format('j M H:i') }}</td><td>{{ $c->imei }}</td>
<td>{{ \App\Services\Connections\RaDeviceChecks::RESULTS[$c->result] }}</td><td>{{ \App\Services\Connections\RaDeviceChecks::REASONS[$c->reason] ?? $c->reason }}@if($c->ra_repair_id) · RA-R{{ $c->ra_repair_id }}@endif</td><td>{{ $c->by }}</td></tr>
@empty<tr><td colspan="5" class="muted">No checks yet.</td></tr>@endforelse</tbody></table></div>
@endsection
