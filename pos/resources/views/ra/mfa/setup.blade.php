@extends('ra.mfa._shell')
@section('title', 'Set up two-step sign-in')
@section('body')
<h1>{{ $changing ? 'Change your authenticator' : 'Set up two-step sign-in' }}</h1>
<p class="sub">Admins sign in with their password and a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password and similar). You only do this once.</p>
@if($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
<ol><li>Open your authenticator app and add an account.</li><li>Scan this code, or type the key below.</li><li>Enter the 6-digit code it shows.</li></ol>
<div class="qr" id="qr" aria-label="QR code for your authenticator app"></div>
<p class="mono" aria-label="Setup key">{{ $secret }}</p>
<form method="POST" action="{{ route('ra.mfa.setup.save') }}" autocomplete="off">@csrf
<label for="code">6-digit code</label><input id="code" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required autofocus>
<label for="password">Your password</label><input id="password" name="password" type="password" autocomplete="current-password" required>
<button class="btn">Turn on two-step sign-in</button></form>
<script src="{{ asset('js/qrcode.js') }}"></script>
<script>(()=>{try{const q=qrcode(0,'M');q.addData(@json($uri));q.make();document.getElementById('qr').innerHTML=q.createSvgTag({cellSize:5,margin:2});}catch(e){}})();</script>
@endsection
