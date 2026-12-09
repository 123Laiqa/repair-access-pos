@extends('ra.layout')
@section('content')
<h1>Send Repair Quote — {{ $snapshot['reference'] }} v{{ $snapshot['version'] }}</h1>
<div class="card" style="padding:20px;margin:16px 0">
    <h3>Customer quote email preview</h3>
    <p><strong>To:</strong> {{ $snapshot['to'] ?: 'Customer email missing' }}</p>
    <p><strong>Subject:</strong> {{ trim(($snapshot['template']['subject_prefix'] ?? '').' Repair quotation '.$snapshot['reference'].' (version '.$snapshot['version'].')') }}</p>
    @if(($snapshot['template']['message'] ?? '') !== '')
    <p style="white-space:pre-line"><strong>Message from your shop:</strong> {{ $snapshot['template']['message'] }}</p>
    @endif
    <p><strong>Customer:</strong> {{ $snapshot['customer_name'] }}</p>
    <p><strong>Device:</strong> {{ $snapshot['device'] }}</p>
    <p><strong>Amount:</strong> £{{ number_format($snapshot['amount_pence'] / 100, 2) }}</p>
    <p><strong>Scope:</strong> {{ $snapshot['description'] }}</p>
    <p><strong>Valid through:</strong> {{ $snapshot['valid_until'] ?: 'No expiry specified' }}</p>
    <p>This email is a quotation only. It is not an invoice, confirmed payment, automatic approval or repair release.</p>
</div>
@if(session('message'))<p role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($canSend)
<div class="card" style="padding:20px">
    <form method="POST" action="{{ route('ra.quote_email.send', [$context['repair']->id, $snapshot['version']]) }}">
        @csrf
        <input type="hidden" name="preview_hash" value="{{ $previewHash }}">
        <label><input type="checkbox" name="confirm_send" value="1" required> I confirm the customer email and quote details are correct. Send one real email.</label>
        <p><button type="submit">Send quote email</button></p>
    </form>
</div>
@elseif(!($snapshot['template']['enabled'] ?? true))
<p>Repair quote email is paused for this shop.</p>
@else
<p><strong>Sending unavailable:</strong> Check customer email, latest quote status/expiry, and previous delivery history.</p>
@endif
<div class="card" style="padding:20px;margin-top:16px">
<h3>Delivery history</h3>
@forelse($history as $h)
    <p>Attempt #{{ $h->id }} — {{ $h->status }} — {{ $h->recipient_email }} — {{ $h->created_at }}. SMTP accepted does not prove inbox delivery.</p>
@empty
    <p>No prior quote email attempts.</p>
@endforelse
</div>
<p><a href="{{ route('ra.repair_quotes.show', $context['repair']->id) }}">Back to quote</a></p>
@endsection
