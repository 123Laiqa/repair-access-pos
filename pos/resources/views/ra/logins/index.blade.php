@extends('ra.layout')
@section('title','Logins')
@section('topbar','Logins')
@section('content')
<style>
.lg{max-width:820px;display:grid;grid-template-columns:minmax(0,1fr);gap:16px}.lg [hidden]{display:none!important}.lg h2{margin-top:0}.lg>.card,.lg>p{margin:0}.lg .top{display:flex;gap:10px;flex-wrap:wrap}.lg .top input{flex:1 1 220px;min-height:46px}
.lg .one{display:grid;gap:8px}.lg .one h2{margin:0;font-size:19px;overflow-wrap:anywhere}.lg dl{display:grid;grid-template-columns:100px minmax(0,1fr);gap:6px 12px;margin:0;align-items:center}.lg dt{color:#51667b;font-size:14px}.lg dd{margin:0;overflow-wrap:anywhere}
.lg .head{display:flex;justify-content:space-between;gap:10px;align-items:start}.lg .pw{display:flex;gap:10px;align-items:center;flex-wrap:wrap;min-height:44px}.lg .dots{letter-spacing:.18em;font-weight:800}.lg .btn{min-height:44px}
.lg details summary{cursor:pointer;font-weight:700;min-height:44px;display:flex;align-items:center}.lg dialog{border:0;border-radius:16px;padding:22px;width:min(520px,calc(100vw - 24px));max-height:calc(100dvh - 24px);overflow:auto;box-shadow:0 20px 60px #10264155}.lg dialog::backdrop{background:#10264166}
.lg .row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.lg .row input{flex:1;min-width:0}.lg .code{background:#f3f7fb;border-radius:10px;padding:14px;margin:10px 0}.lg ul{margin:0;padding-left:20px;display:grid;gap:6px}.lg .check{display:flex;gap:10px;align-items:flex-start;margin:10px 0}.lg .check input{width:20px;height:20px;min-height:0;flex:none}
</style>
<div class="lg" data-logins="{{ route('ra.logins') }}" data-csrf="{{ csrf_token() }}" data-me="{{ auth()->user()->email }}">
<div><h1>Logins</h1><p class="sub">Your website sign-ins in one safe place. Only you can see a password, after your fingerprint, face or screen lock.</p></div>
<p class="notice" role="status" data-say hidden></p>

<div class="card" data-code-box hidden><h2>Save your recovery code</h2>
<p>If you lose your phone or computer, this code is the <b>only</b> way back to your passwords. We don't have it and can't get it for you.</p>
<div class="code" data-code data-ra-sensitive></div>
<button type="button" class="btn light" data-code-save>Save as a file</button>
<div class="field" style="margin-top:14px"><label for="lg-again">Type the last 4 letters to show you saved it</label><input id="lg-again" data-code-again data-person maxlength="8" autocomplete="off" autocapitalize="characters" spellcheck="false"></div>
<button type="button" class="btn" data-code-done data-needs>I saved it, carry on</button></div>

@if(!$ready)
<div class="card"><h2>Set up Logins</h2>
<ul><li>You get a recovery code to keep somewhere safe.</li><li>You use your fingerprint, face or screen lock on this device.</li><li>Then you can add your logins.</li></ul>
<p>Passwords are locked on your device before they reach us. Nobody at our company can open them.</p>
<button type="button" class="btn" data-start data-needs>Set up Logins</button></div>
@else
@if($logins)
<div class="top"><label class="sr-only" for="lg-find">Search</label><input id="lg-find" type="search" placeholder="Search" data-find autocomplete="off"><button type="button" class="btn" data-add data-needs>Add a login</button></div>
@else
<div class="card"><h2>No logins yet</h2><p>Add your first one, for example your phone supplier or your music account.</p><button type="button" class="btn" data-add data-needs>Add a login</button></div>
@endif
<p class="muted" data-none hidden>No login matches that.</p>
@foreach($logins as $l)
<div class="card one" data-login="{{ json_encode($l) }}">
<div class="head"><h2>{{ $l['name'] }}</h2><button type="button" class="btn light small" data-edit aria-label="Change {{ $l['name'] }}">Change</button></div>
<dl>
@if($l['url'])<dt>Website</dt><dd><a href="{{ $l['url'] }}" target="_blank" rel="noopener noreferrer">{{ preg_replace('~^https?://(www\.)?|/$~', '', $l['url']) }}</a></dd>@endif
@if($l['username'])<dt>Username</dt><dd>{{ $l['username'] }}</dd>@endif
@if($l['email'])<dt>Email</dt><dd>{{ $l['email'] }}</dd>@endif
<dt>Password</dt><dd class="pw">@if($l['has'])<span class="dots" data-dots aria-label="Hidden">••••••••</span><button type="button" class="btn light small" data-view data-needs aria-label="View password for {{ $l['name'] }}">View password</button>@else<span class="muted">Not saved</span>@endif</dd>
</dl></div>
@endforeach
@unless(\App\Services\RaAppWeb::noEva())<p class="tiny">Eva can open this page and read you the website, username and email when you ask. What she says goes through Google. She can never see a password.</p>@endunless

<details class="card" data-add-device><summary>Add this device</summary>
<p>For a new phone or computer. You need your recovery code.</p>
<form data-add-form autocomplete="off"><div class="field"><label for="lg-rec">Recovery code</label><input id="lg-rec" name="recovery" data-person required maxlength="60" autocapitalize="characters" spellcheck="false"></div><button class="btn" data-needs>Add this device</button></form></details>

<details class="card" @if($errors->any()) open @endif><summary>Devices and recovery code</summary>
@foreach($devices as $d)
<form method="POST" action="{{ route('ra.logins.devices.remove', $d->id) }}" class="row" style="margin-bottom:12px">@csrf
<span style="flex:1 1 200px"><b>{{ $d->name }}</b><br><small>{{ $d->host === $host ? '' : 'Works on '.$d->host.'. ' }}Last used {{ \Carbon\Carbon::parse($d->last_used_at)->timezone('Europe/London')->format('j M Y H:i') }}</small></span>
<input type="password" name="password" required placeholder="Your POS password" aria-label="Your POS password, to remove {{ $d->name }}" autocomplete="current-password" style="flex:1 1 170px"><button class="btn light small">Remove</button></form>
@endforeach
<button type="button" class="btn light" data-new-code data-needs>Make a new recovery code</button>
<h3 style="margin-top:22px">Lost every device and the code?</h3><p>Nobody can open your passwords then. You can only delete them all and start again.</p>
<form method="POST" action="{{ route('ra.logins.start-again') }}">@csrf<label class="check"><input type="checkbox" name="sure" value="1" required> <span>Delete all my logins. This can't be undone.</span></label>
<div class="row"><input type="password" name="password" required placeholder="Your POS password" aria-label="Your POS password" autocomplete="current-password"><button class="btn danger">Delete all and start again</button></div></form></details>

<dialog data-form aria-labelledby="lg-title"><h2 id="lg-title">Add a login</h2><p class="notice error" role="alert" data-form-say hidden></p>
<form autocomplete="off"><div class="field"><label for="lg-name">Name</label><input id="lg-name" name="name" required maxlength="120" placeholder="Spotify"></div>
<div class="field"><label for="lg-url">Website</label><input id="lg-url" name="url" maxlength="500" inputmode="url" autocapitalize="none" placeholder="spotify.com"></div>
<div class="field"><label for="lg-user">Username</label><input id="lg-user" name="username" maxlength="190" autocapitalize="none" spellcheck="false" autocomplete="off"></div>
<div class="field"><label for="lg-email">Email</label><input id="lg-email" type="email" name="email" maxlength="190" autocomplete="off"></div>
<div class="field"><label for="lg-secret">Password</label><div class="row"><input id="lg-secret" type="password" name="secret" data-person maxlength="1000" autocomplete="new-password" spellcheck="false" autocapitalize="none"><button type="button" class="btn light small" data-peek>Show</button></div><small data-keep hidden>Leave empty to keep the password you have.</small></div>
<div class="row"><button class="btn" type="submit">Save</button><button class="btn light" type="button" data-cancel>Cancel</button><button class="btn light" type="button" data-delete style="margin-left:auto;color:#b3261e">Delete</button></div></form></dialog>
@endif
</div>
<script src="{{ asset('js/ra-logins.js') }}?v={{ filemtime(public_path('js/ra-logins.js')) }}" defer></script>
@endsection
