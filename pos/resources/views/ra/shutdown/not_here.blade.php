@extends('ra.layout')
@section('title','Shut down my POS')
@section('content')
<h1>Your POS is still open</h1>
@if($owner)
<p>Shutting down is not switched on for your shop yet, so nothing has changed. Contact support if you need your POS closed.</p>
@else
<p>Only the shop's owner can shut the POS down. Nothing has changed. Ask the owner to sign in with their own account.</p>
@endif
<p><a class="btn" href="{{ route('ra.home') }}">Back to my POS</a></p>
@endsection
