@extends('ra.layout')
@section('title', 'Choose a new password')
@section('content')
<h1>Choose a new password</h1>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('ra.password.update') }}">@csrf<input type="hidden" name="token" value="{{ $token }}">
<div class="field"><label for="p1">New password (10+ characters, letters and numbers)</label><input id="p1" type="password" name="password" autocomplete="new-password" required></div>
<div class="field"><label for="p2">Repeat new password</label><input id="p2" type="password" name="password_confirmation" autocomplete="new-password" required></div>
<button class="btn" style="width:100%">Save new password</button></form>
@endsection
