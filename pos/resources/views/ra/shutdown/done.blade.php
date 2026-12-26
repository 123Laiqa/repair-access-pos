@extends('ra.layout')
@section('title','POS shut down')
@section('content')
<h1>Your POS is shut down</h1>
<p>Everyone has been signed out. Nothing has been deleted.</p>
<p>To reopen it, use the backup code you already have, or your owner sign-in.</p>
<p><a class="btn" href="{{ route('ra.reopen') }}">Reopen my POS</a></p>
@endsection
