@extends('ra.mfa._shell')
@section('title','Sign in again')
@section('body')
<h1>Sign in again</h1>
<p>This customer account requires a fresh password sign-in. A previous session or remembered device cannot complete the handover. If your temporary password has expired, contact authorised support.</p>
<form method="POST" action="{{ route('ra.logout') }}">@csrf<button class="btn">Sign out</button></form>
@endsection
