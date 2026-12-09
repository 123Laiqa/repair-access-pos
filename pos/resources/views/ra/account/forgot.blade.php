@extends('ra.layout')
@section('title', 'Reset password')
@section('content')
<h1>Reset your password</h1>
<p class="sub">Enter your business or confirmed personal sign-in address.</p>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
<form method="POST" action="{{ route('ra.password.email') }}">@csrf
<div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" required autofocus></div>
<button class="btn" style="width:100%">Send reset link</button></form>
<p class="footnote"><a href="{{ route('ra.login') }}">Back to sign in</a></p>
@endsection
