@extends('ra.mfa._shell')
@section('title', 'Two-step sign-in')
@section('body')
<h1>Enter your code</h1>
<p class="sub">Open your authenticator app and enter the 6-digit code for Repair Access. Lost your phone? Enter one of your recovery codes instead, or ask your shop owner to reset it.</p>
@if($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('ra.mfa.verify') }}" autocomplete="off">@csrf
<label for="code">Code</label><input id="code" name="code" maxlength="20" autocomplete="one-time-code" required autofocus>
@if(\App\Services\RaSignInMemory::trustEnabled(auth()->user()))
<label class="check" style="display:flex;gap:8px;align-items:center;margin:10px 0"><input type="checkbox" name="trust_device" value="1" id="trust_device" style="width:18px;height:18px;min-height:0"> Trust this device for {{ (int) config('ra_identity.mfa_trust_days', 30) }} days</label>
<p class="sub" style="font-size:13px">Only on your own private computer or phone. You will still enter a code for sensitive settings.</p>
@endif
<button class="btn">Verify</button></form>
@endsection
