@extends('ra.layout')
@section('title','POS unavailable')
@section('content')
<div class="card" style="max-width:560px;margin:40px auto">
<h1>POS unavailable</h1>
<p>This POS account is not available at the moment, and you have been signed out.</p>
<p class="muted">If you are the shop owner, contact Soft Access support to restore access. Support will call you back on the phone number on file before anything is restored.</p>
<p><a class="btn light" href="{{ route('login') }}">Back to sign in</a></p>
</div>
@endsection
