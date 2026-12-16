@extends('ra.layout')
@section('title', 'Test payment')
@section('topbar', 'Website Management')
@section('content')
<div class="pagehead"><div><span class="eyebrow">Theme Store · staging</span><h1>Test payment</h1>
<p class="sub">This page stands in for the payment provider on staging. No card details are asked for and no money moves.</p></div></div>
<div class="card" id="test-pay" style="max-width:620px">
<dl><dt>Design</dt><dd>{{ $t['name'] ?? $o->theme_slug }} ({{ $o->version }})</dd>
@if($o->licence_pence > 0)<dt>Website licence</dt><dd>£{{ number_format($o->licence_pence / 100, 2) }}</dd>
@endif
<dt>Design price</dt><dd>£{{ number_format($o->theme_pence / 100, 2) }}</dd>
<dt>Total</dt><dd><b>£{{ number_format($o->total_pence / 100, 2) }}</b></dd>
<dt>Status</dt><dd>{{ $o->status }}@if($o->status === 'pending' && $o->hold_expires_at) · held until {{ \Illuminate\Support\Carbon::parse($o->hold_expires_at)->format('H:i') }}
@endif</dd></dl>
@if($o->status === 'pending')
<div class="actions">
<form method="POST" action="{{ route('ra.website.themes.test-pay.result', $o->provider_ref) }}">@csrf<input type="hidden" name="result" value="paid"><button class="btn">Pay (test)</button></form>
<form method="POST" action="{{ route('ra.website.themes.test-pay.result', $o->provider_ref) }}">@csrf<input type="hidden" name="result" value="failed"><button class="btn light">Fail payment (test)</button></form>
<form method="POST" action="{{ route('ra.website.themes.checkout.cancel', $o->provider_ref) }}">@csrf<button class="btn light">Cancel</button></form>
</div>
@else
<p><a class="btn light" href="{{ route('ra.website.themes') }}">Back to themes</a></p>
@endif
</div>
@endsection
