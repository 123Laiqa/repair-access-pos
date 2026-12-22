@extends('ra.layout')
@section('title', 'Staff helper job status')
@section('topbar', 'Staff helper job status')
@section('content')
@php $on = (bool) ($s->job_status_on ?? false); $set = !empty($s->token_sha256); @endphp
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Staff helper job status</h1>
<p class="sub">Lets the staff helper on the VPS look up one repair at a time for {{ $shop ?: 'shop '.config('ra_ai_staff.shop_id') }}, and no other shop. It can only read, and never sees customer details, notes, serial numbers or payments.</p></div></div>
<div class="card"><h2>{{ $on ? 'On' : 'Off' }}</h2>
<p>{{ $on ? 'The staff helper can read job statuses.' : 'The staff helper cannot read any jobs.' }} {{ $set ? 'Last used: '.($s->last_used_at ? \Illuminate\Support\Carbon::parse($s->last_used_at)->diffForHumans() : 'never').'.' : '' }}</p>
<form method="POST" action="{{ route('ra.admin.ai-staff.switch') }}">@csrf<input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
<button class="btn {{ $on ? 'light' : 'primary' }}" type="submit" @disabled(!$on && !$set)>{{ $on ? 'Switch off' : 'Switch on' }}</button></form>
@if(!$set)<p class="muted">Save the token fingerprint below first.</p>@endif</div>
<div class="card"><h2>Token fingerprint</h2>
<p>{{ $set ? 'A fingerprint is saved, starting '.substr($s->token_sha256, 0, 8).'.' : 'No fingerprint is saved yet.' }} The token stays on the VPS. Paste only the fingerprint (sha256) here.</p>
<form method="POST" action="{{ route('ra.admin.ai-staff.token') }}">@csrf
<div class="field"><label for="fp">Fingerprint (64 letters and numbers)</label><input id="fp" name="token_sha256" required minlength="64" maxlength="64" autocomplete="off" spellcheck="false" style="font-family:monospace"></div>
<button class="btn light" type="submit">{{ $set ? 'Replace fingerprint' : 'Save fingerprint' }}</button></form>
@if($set)<p class="muted">Replacing it stops the old token at once.</p>@endif</div>
@endsection
