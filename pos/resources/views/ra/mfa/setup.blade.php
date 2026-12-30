@extends('ra.mfa._shell')
@section('title', 'Set up two-step sign-in')
@section('body')
<h1>{{ $changing ? 'Change your authenticator' : 'Set up two-step sign-in' }}</h1>
<p class="sub">Admins sign in with their password and a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password and similar). You only do this once.</p>
@if($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
@if($window ?? null)
<div class="window" role="note"><b>You can set this up later.</b> Soft Access has given this new account until
<b>{{ \Illuminate\Support\Carbon::parse($window->expires_at, 'UTC')->setTimezone('Europe/London')->format('l j F, H:i') }}</b> (UK time).
@if($skipsLeft ?? 0)After that you can skip it at {{ $skipsLeft }} more {{ \Illuminate\Support\Str::plural('sign-in', $skipsLeft) }}.@else After that you will need to set it up before you can carry on.@endif Until then, adding staff, changing sign-in emails and giving access need it first.
<form method="POST" action="{{ route('ra.mfa.later') }}">@csrf<button class="btn light" type="submit">Set up later</button></form>
<p class="tiny">You can set it up any time from Account → Set up two-step sign-in.</p></div>
<h2 class="now">Set up now</h2>
@elseif($skipped ?? false)
<div class="window" role="note"><b>You skipped this for now.</b> {{ $skipsLeft ? 'You have '.$skipsLeft.' '.\Illuminate\Support\Str::plural('skip', $skipsLeft).' left.' : 'That was your last skip: next time you sign in you will need to set it up.' }}
Adding staff, changing sign-in emails and giving access need it first.
<a class="btn light back" href="{{ route('ra.home') }}">Back to POS</a></div>
<h2 class="now">Set up now</h2>
@elseif($skipsLeft ?? 0)
<div class="window" role="note"><b>You can skip this for now.</b> You have {{ $skipsLeft }} {{ \Illuminate\Support\Str::plural('skip', $skipsLeft) }} left, one for each sign-in.
{{ $skipsLeft === 1 ? 'Next time you sign in you will need to set it up.' : 'After that you will need to set it up to sign in.' }} Until then, adding staff, changing sign-in emails and giving access need it first.
<form method="POST" action="{{ route('ra.mfa.later') }}">@csrf<button class="btn light" type="submit">Skip for now</button></form></div>
<h2 class="now">Set up now</h2>
@elseif(($skipsLeft ?? null) === 0)
<div class="window" role="note"><b>You have used all three skips.</b> Set up two-step sign-in now to carry on.</div>
@endif
<ol><li>Open your authenticator app and add an account.</li><li>Scan this code. On this phone, use the buttons below the key instead.</li><li>Enter the 6-digit code it shows.</li></ol>
<div class="qr" id="qr" aria-label="QR code for your authenticator app"></div>
<p class="mono" aria-label="Setup key">{{ $secret }}</p>
<p class="onphone"><a class="btn light" href="{{ $uri }}">Open my authenticator app</a><button class="btn light" type="button" id="copy" data-key="{{ str_replace(' ', '', $secret) }}">Copy the key</button></p>
<form method="POST" action="{{ route('ra.mfa.setup.save') }}" autocomplete="off">@csrf
<label for="code">6-digit code</label><input id="code" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required {{ ($skipsLeft ?? 0) || ($skipped ?? false) ? '' : 'autofocus' }}>
<label for="password">Your password</label><input id="password" name="password" type="password" autocomplete="current-password" required>
<button class="btn">Turn on two-step sign-in</button></form>
<script src="{{ asset('js/qrcode.js') }}"></script>
<script>(()=>{try{const q=qrcode(0,'M');q.addData(@json($uri));q.make();document.getElementById('qr').innerHTML=q.createSvgTag({cellSize:5,margin:2});}catch(e){}const c=document.getElementById('copy');c.onclick=async()=>{try{await navigator.clipboard.writeText(c.dataset.key);c.textContent='Copied'}catch(e){c.textContent='Press and hold the key to copy it'}};})();</script>
<style>.onphone{display:grid;gap:10px;margin:12px 0}.onphone .btn{margin:0;display:grid;place-items:center;text-decoration:none;box-sizing:border-box}.window{background:#fff8e6;border:1px solid #f2d18b;border-radius:12px;padding:12px 14px;margin:12px 0;line-height:1.5}.window form{margin:0}.window .back{display:grid;place-items:center;text-decoration:none;box-sizing:border-box}.btn.light{background:#fff;color:#12568d;border:1px solid #12568d}.tiny{font-size:13px;color:#4c5e6b;margin:8px 0 0}.now{font-size:17px;margin:18px 0 4px}</style>
@endsection
