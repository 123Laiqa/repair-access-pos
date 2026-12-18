@extends('ra.comms.public_layout')
@section('title', 'Pay '.$shop->name)
@section('body')
<div class="card"><div class="muted">{{ $shop->name }}</div><h1>{{ $link->description }}</h1><h2>£{{ number_format($link->amount_pence/100,2) }}</h2>
@if($link->status==='paid')<p><strong>Paid. Thank you.</strong></p>
@elseif($link->status==='cancelled' || $link->expires_at <= now())<p>This payment link is no longer open. Please contact the shop.</p>
@elseif(($checked ?? null)==='paying')<p>We’re still waiting for the payment to be confirmed. If you paid, you don’t need to pay again.</p>
@else
<form method="POST" action="{{ route('ra.public.pay.start', $token) }}">@csrf<button class="btn primary" type="submit">Pay £{{ number_format($link->amount_pence/100,2) }}</button></form>
<p class="muted">You’ll pay securely with your card on the next page.</p>
@foreach(($methods ?? []) as $m => $label)<form method="POST" action="{{ route('ra.public.pay.start', $token) }}">@csrf<input type="hidden" name="method" value="{{ $m }}"><button class="btn soft" type="submit">{{ $label }}</button></form>@endforeach
@endif</div>
@endsection
