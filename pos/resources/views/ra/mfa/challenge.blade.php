@extends('ra.mfa._shell')
@section('title', 'Two-step sign-in')
@section('body')
<h1>Enter your code</h1>
<p class="sub">Open your authenticator app and enter the 6-digit code for Repair Access. Lost your phone? Enter one of your recovery codes instead, or ask your shop owner to reset it.</p>
@if($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('ra.mfa.verify') }}" autocomplete="off">@csrf
<label for="code">Code</label><input id="code" name="code" maxlength="20" autocomplete="one-time-code" required autofocus>
<button class="btn">Verify</button></form>
@endsection
