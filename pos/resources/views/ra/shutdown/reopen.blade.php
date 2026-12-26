@extends('ra.layout')
@section('title','Reopen my POS')
@section('content')
<style>.reopen form{border-top:1px solid #d9e2ec;margin-top:20px;padding-top:18px}.reopen h2{font-size:18px;margin:0 0 10px}.reopen .btn{width:100%;min-height:46px}.reopen input{min-height:46px;font-size:16px}</style>
<div class="reopen">
<h1>Reopen my POS</h1>
<p>Use either of these. One is enough.</p>
<form method="POST" action="{{ route('ra.reopen.submit') }}" autocomplete="off">@csrf<input type="hidden" name="way" value="passcode">
<h2>With your backup code</h2>
<div class="field"><label for="ro-pass">Backup code from our email</label><input id="ro-pass" name="passcode" required maxlength="40" autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX-XXXX"></div>
<button class="btn" type="submit">Reopen with backup code</button></form>
<form method="POST" action="{{ route('ra.reopen.submit') }}">@csrf<input type="hidden" name="way" value="login">
<h2>With your owner sign-in</h2>
<div class="field"><label for="ro-email">Email address</label><input id="ro-email" type="email" name="email" required autocomplete="username" value="{{ old('email') }}"></div>
<div class="field"><label for="ro-pw">Password</label><input id="ro-pw" type="password" name="password" required autocomplete="current-password"></div>
<div class="field"><label for="ro-code">Two-step sign-in code, if you use one</label><input id="ro-code" name="code" maxlength="40" autocomplete="one-time-code"></div>
<button class="btn" type="submit">Reopen with sign-in</button></form>
<p class="footnote">You can also contact support and give them your backup code. <a href="{{ route('login') }}">Back to sign in</a></p>
</div>
@endsection
