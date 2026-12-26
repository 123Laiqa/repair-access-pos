@extends('ra.mfa._shell')
@section('title', 'Two-step sign-in')
@section('body')
<h1>Two-step sign-in is on</h1>
<p class="sub">You don't need to set it up again. When you sign in, use the code from your newest "Repair Access" entry in your authenticator app.</p>
<a class="btn" style="display:grid;place-items:center;text-decoration:none" href="{{ route('ra.home') }}">Go to the POS</a>
<p class="sub" style="margin-top:22px">New phone, or a different app? <a href="{{ route('ra.mfa.setup', ['change' => 1]) }}">Change your authenticator</a>. The old entry stops working once the new one is on.</p>
@endsection
