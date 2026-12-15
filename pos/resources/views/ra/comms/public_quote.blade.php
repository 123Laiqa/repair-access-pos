@extends('ra.comms.public_layout')
@section('title', 'Quote for repair '.$reference)
@section('body')
<div class="card"><div class="muted">{{ $shop->name }}</div><h1>{{ $device }}</h1><div class="muted">Repair {{ $reference }}</div></div>
@if($quote && $quote['status']==='awaiting_decision')
<div class="card"><h2>Your quote: £{{ number_format($quote['amount_pence']/100,2) }}</h2><p>{{ $quote['description'] }}</p>
@if($quote['valid_until'])<p class="muted">Valid until {{ \Carbon\Carbon::parse($quote['valid_until'])->format('j M Y') }}</p>@endif
<form method="POST" action="{{ route('ra.public.quote.decide', $token) }}">@csrf
<label>Message to the shop (optional)<br><textarea name="note" maxlength="500" rows="3"></textarea></label>
<p><button class="btn primary" name="decision" value="approved" type="submit">Approve £{{ number_format($quote['amount_pence']/100,2) }}</button>
<button class="btn light" name="decision" value="rejected" type="submit">Decline</button></p></form></div>
@else
<div class="card"><h2>This quote can’t be answered here</h2><p>It was already answered, replaced by a newer quote or has expired. Please contact the shop.</p></div>
@endif
@endsection
