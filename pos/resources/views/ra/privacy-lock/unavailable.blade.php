@extends('ra.layout')
@section('title','POS unavailable')
@section('content')
<div class="card" style="max-width:560px;margin:40px auto">
<h1>POS unavailable</h1>
<p>This POS account is not available at the moment, and you have been signed out.</p>
@if($reopen ?? false)
<p class="muted">If you are the shop owner, you can reopen it yourself with your backup code or your sign-in, or give support your backup code.</p>
<p><a class="btn" href="{{ route('ra.reopen') }}">Reopen my POS</a></p>
@else
<p class="muted">If you are the shop owner, contact Soft Access support to restore access. Support will call you back on the phone number on file before anything is restored.</p>
@endif
<p><a class="btn light" href="{{ route('login') }}">Back to sign in</a></p>
</div>
@endsection
