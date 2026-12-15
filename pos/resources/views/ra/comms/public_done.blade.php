@extends('ra.comms.public_layout')
@section('title', 'Repair '.$reference)
@section('body')
<div class="card"><div class="muted">{{ $shop->name }}</div><h1>{{ $device }}</h1>
@switch($result)
@case('approved')<p><strong>Thank you. You approved the quote.</strong> The shop will carry on with your repair.</p>@break
@case('rejected')<p><strong>You declined the quote.</strong> The shop will contact you about collecting your device.</p>@break
@case('expired')<p>This quote has expired. Please contact the shop for a new one.</p>@break
@default<p>This quote was already answered or replaced. Please contact the shop.</p>
@endswitch
<p class="muted">{{ $branch->name }}@if($branch->phone) · {{ $branch->phone }}@endif</p></div>
@endsection
