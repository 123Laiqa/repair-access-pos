@extends('ra.layout')
@section('title','eNom domains')
@section('topbar','eNom domains')
@section('content')
<style>.ra-muted{color:#64748b;font-size:13px}</style>
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>eNom domains</h1>
<p class="sub">Lets new shops buy a domain at signup. Order of switching on: enter the details, verify the test connection, run one test-mode signup, then switch to live, verify again, and authorise real registrations separately.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="notice" id="enom-state">eNom is {{ $enabled ? 'switched on' : 'switched off on the server: no request is sent and signup offers no domain purchase' }}. New-domain option at signup: {{ $signupOpen ? 'shown' : 'hidden' }}. Real registrations: {{ $real ? 'allowed' : 'off' }}.</div>
<div class="card"><h2>Connection</h2>
<form method="POST" action="{{ route('ra.admin.enom.save') }}" class="form-grid" autocomplete="off">@csrf
<div class="field"><label for="en-env">Environment</label><select id="en-env" name="environment">@foreach(['test' => 'Test (resellertest.enom.com, no charges)', 'live' => 'Live'] as $v => $l)<option value="{{ $v }}" @selected(($s->environment ?? 'test') === $v)>{{ $l }}</option>@endforeach</select></div>
<div class="field"><label for="en-uid">Reseller ID</label><input id="en-uid" name="reseller_uid" value="{{ $s->reseller_uid ?? '' }}" maxlength="100" required></div>
<div class="field"><label for="en-token">API token</label><input id="en-token" name="api_token" type="password" maxlength="255" autocomplete="new-password" placeholder="{{ ($s->api_token_encrypted ?? null) ? 'Saved. Leave blank to keep it.' : '' }}"></div>
<button class="btn">Save</button></form>
@if($s)<p class="ra-muted">Last check: {{ $s->last_verified_at ? 'connected ('.$s->last_verified_environment.')' : ($s->last_verify_message ?: 'not checked') }}. Test-mode signup: {{ $s->test_signup_ok_at ? 'passed' : 'not run yet' }}.</p>
<form method="POST" action="{{ route('ra.admin.enom.verify') }}">@csrf<button class="btn" @disabled(!$enabled)>Verify connection</button></form>@endif
</div>
<div class="card"><h2>Real registrations</h2>
@if($s && $s->real_registrations_authorised)
<p>Authorised. Every new-domain signup now buys the domain with the reseller account.</p>
<form method="POST" action="{{ route('ra.admin.enom.authorise') }}">@csrf<button class="btn" name="action" value="revoke">Turn off real registrations</button></form>
@elseif($authoriseProblem)<p class="ra-muted">{{ $authoriseProblem }}</p>
@else
<form method="POST" action="{{ route('ra.admin.enom.authorise') }}">@csrf
<label><input type="checkbox" name="confirm" value="1"> I authorise real domain registrations, charged to the reseller account.</label>
<div><button class="btn" name="action" value="authorise">Authorise real registrations</button></div></form>
@endif</div>
<div class="card"><h2>Domain orders</h2><div class="table-wrap"><table class="stack"><thead><tr><th>Domain</th><th>Mode</th><th>Status</th></tr></thead><tbody>
@forelse($orders as $o)<tr><td>{{ $o->domain }}</td><td>{{ $o->environment }}</td><td>{{ str_replace('_', ' ', $o->status) }}@if($o->last_message)<div class="ra-muted">{{ $o->last_message }}</div>@endif</td></tr>
@empty<tr><td colspan="3" class="ra-muted">No orders yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
