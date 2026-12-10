@extends('ra.site.layout')
@section('title','Check your email')
@section('content')
<div class="form-card">
    @include('ra.site._progress', ['step' => 2])
    <h1>Check your email</h1>
    @if($signup)
        <p>We sent a link to <b>{{ $signup->email }}</b>. Open it to confirm your email and carry on setting up <b>{{ $signup->shop_name }}</b>.</p>
    @else
        <p>We sent you a link. Open it to confirm your email and carry on.</p>
    @endif
    <p class="small">The link works for {{ config('ra_trial.token_ttl_hours') }} hours. You can close this page and come back to the link later. Your details are saved.</p>
    @if($testLink)
        <div class="notice test" role="note"><b>Test site:</b> emails are not sent here. Use this link instead:<br><a id="test-verify-link" href="{{ $testLink }}">Confirm my email</a></div>
    @endif
    <p class="small">Wrong email, or no email arrived? <a href="{{ route('ra.trial.form') }}">Start again</a> with the same details. We will send a new link.</p>
</div>
@endsection
