@extends('ra.mfa._shell')
@section('title','Set your own password')
@section('body')
<h1>Welcome. Set your own password</h1>
<p>Your temporary password cannot be used after setup. Use at least 12 characters, including letters and numbers.</p>
@if($errors->any())<p class="err" role="alert">{{ $errors->first() }}</p>@endif
<form method="POST" action="{{ route('ra.customer_handover.password.save') }}" autocomplete="off">@csrf
<label for="password">New password</label><input id="password" type="password" name="password" autocomplete="new-password" required minlength="12">
<label for="password_confirmation">Confirm password</label><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required minlength="12">
<button class="btn">Continue to authenticator setup</button></form>
@endsection
