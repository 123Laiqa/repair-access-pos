@extends('ra.layout')
@section('title', 'Devices and sign-out')
@section('topbar', 'Account')
@section('content')
<div class="pagehead"><div><h1>Devices and sign-out</h1><p class="sub">Choose how often this account asks you to sign in. Two-step sign-in stays on.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card" id="trusted-devices"><h2>Trusted devices</h2>
@if(!$trustOn)<p class="tiny">Trusted devices are not available for this account.</p>
@else
<p class="tiny">On a trusted device you skip the 6-digit code for up to {{ $trustDays }} days. You still enter a code to change staff, sign-in addresses, support access or other sensitive settings.</p>
@forelse($devices as $d)
<form method="POST" action="{{ route('ra.account.devices.revoke', $d->id) }}" class="form-grid" data-device="{{ $d->id }}">@csrf
<p>{{ $d->label ?: 'Unknown browser' }}<br><span class="tiny">Trusted {{ \Carbon\Carbon::parse($d->created_at)->format('j M Y H:i') }} · last used {{ $d->last_used_at ? \Carbon\Carbon::parse($d->last_used_at)->format('j M Y H:i') : 'not yet' }} · ends {{ \Carbon\Carbon::parse($d->expires_at)->format('j M Y') }}</span></p>
<div><button class="btn light">Stop trusting</button></div></form>
@empty<p class="tiny">No trusted devices.</p>@endforelse
@endif</div>
<div class="card" id="sign-out-everywhere"><h2>Sign out everywhere</h2>
<p class="tiny">Signs this account out on every browser and device{{ $rememberOn ? ", ends \"Keep me signed in\"" : "" }} and removes every trusted device. Use it if you signed in on a shared computer or lost a device.</p>
<form method="POST" action="{{ route('ra.account.signout_everywhere') }}" class="form-grid">@csrf
<div class="field"><label for="soe-pw">Your password</label><input id="soe-pw" type="password" name="password" autocomplete="current-password" required></div>
<div><button class="btn">Sign out everywhere</button></div></form></div>
@endsection
