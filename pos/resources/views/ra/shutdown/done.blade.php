@extends('ra.layout')
@section('title','POS shut down')
@section('content')
<h1>Your POS is shut down</h1>
<p>Everyone has been signed out. Nothing has been deleted.</p>
@if($code)
<p class="notice error">We could not email your passcode. Write it down now: it is shown only once.</p>
<p style="font:700 26px/1.3 ui-monospace,monospace;letter-spacing:.06em;user-select:all;overflow-wrap:anywhere">{{ $code }}</p>
@else
<p>We have emailed a passcode to you. Keep it private: it reopens your POS.</p>
@endif
<p><a class="btn" href="{{ route('ra.reopen') }}">Reopen my POS</a></p>
@endsection
