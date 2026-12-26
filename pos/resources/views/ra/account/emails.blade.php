@extends('ra.layout')
@section('title', 'Sign-in addresses')
@section('topbar', 'Account')
@section('content')
<div class="pagehead"><div><h1>Sign-in addresses</h1><p class="sub">Your business address is your main sign-in and recovery address. You can add one personal address too: it signs in to the same account and uses the same authenticator.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Main address</h2><p>{{ $user->email }} <span class="pill approved">primary</span></p>
<p class="tiny">Two-step sign-in: {{ $user->hasMfa() ? 'on' : 'not set up yet' }}@if($user->hasMfa()) · <a href="{{ route('ra.mfa.setup', ['change' => 1]) }}">Change authenticator</a>@else · <a href="{{ route('ra.mfa.setup') }}">Set it up</a>@endif · <a href="{{ route('ra.account.devices') }}">Devices and sign-out</a></p></div>
<div class="card"><h2>Extra address</h2>
@forelse($extra as $e)<form method="POST" action="{{ route('ra.account.emails.remove', $e->id) }}" class="form-grid">@csrf
<p>{{ $e->email }} — {{ $e->verified_at ? 'confirmed' : 'waiting for confirmation' }}</p>
<div class="field"><label for="pw-{{ $e->id }}">Your password</label><input id="pw-{{ $e->id }}" type="password" name="password" autocomplete="current-password" required></div>
<div><button class="btn light">Remove</button></div></form>
@empty
<form method="POST" action="{{ route('ra.account.emails.add') }}" class="form-grid">@csrf
<div class="field"><label for="ne">Personal email</label><input id="ne" type="email" name="email" required></div>
<div class="field"><label for="pw">Your password</label><input id="pw" type="password" name="password" autocomplete="current-password" required></div>
<div><button class="btn">Add and send confirmation</button></div></form>
@endforelse</div>
@endsection
