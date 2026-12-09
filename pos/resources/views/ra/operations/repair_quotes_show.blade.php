@extends('ra.layout')
@section('content')
<h1>Repair RA-R{{ $ticket->id }} — Quotes</h1>
<p>{{ $ticket->device_brand }} {{ $ticket->device_model }} — Customer {{ $ticket->customer_name }} — Current accepted quote £{{ number_format($ticket->quote_pence/100,2) }}</p>
@if(session('message'))
<p style="color:green">{{ session('message') }}</p>
@endif
@if($errors->any())
<div style="color:#c33">{{ $errors->first() }}</div>
@endif
<div class="card" style="padding:20px;margin:16px 0"><h3>New quote / revision</h3>
<form method="POST" action="{{ route('ra.repair_quotes.create', \App\Support\RaRepairSlug::key($ticket->id)) }}">@csrf
<label>Price in GBP <input name="price" required placeholder="45.00" inputmode="decimal"></label>
<label>Description <textarea name="description" required maxlength="3000" placeholder="Parts, labour and scope"></textarea></label>
<label>Valid through (optional, UK date) <input type="date" name="valid_until" value="{{ old('valid_until') }}" min="{{ \App\Support\RaQuoteValidity::today() }}"></label>
@if($emailOnIssue && filter_var(trim((string)$ticket->customer_email), FILTER_VALIDATE_EMAIL))
<p>Issuing this quotation emails the price, description and validity date to <strong>{{ $ticket->customer_email }}</strong>.</p>
<input type="hidden" name="expected_recipient" value="{{ trim($ticket->customer_email) }}">
<input type="hidden" name="issue_request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<button type="submit" name="quote_action" value="issue">Issue quotation and email customer</button>
@elseif($emailOnIssue)
<p>Add a valid email address to this repair's customer record to issue the quotation by email.</p>
@endif
<button type="submit" name="quote_action" value="save">Save revision</button></form></div>
<div class="card" style="padding:20px"><h3>Quote history</h3>
@forelse($quotes as $q)
<div style="padding:12px 0;border-bottom:1px solid #ddd">
<strong>Version {{ $q->version }} — £{{ number_format($q->amount_pence/100,2) }} — {{ ucfirst(str_replace('_',' ',$q->decision_status)) }}</strong>
@if($q->valid_until)<p>Valid through {{ $q->valid_until }} (UK).</p>@endif
<p>{{ $q->description }}</p>
<p><a href="{{ route('ra.quote_email.show', [$ticket->id, $q->version]) }}">Preview / send this quote by email (owner)</a></p>
@if($q->decision_note)
<p>Decision: {{ $q->decision_note }} ({{ $q->decision_source }})</p>
@endif
@if($q->decision_status==='awaiting_decision' && $loop->first)
<form method="POST" action="{{ route('ra.repair_quotes.decide',[$ticket->id,$q->version]) }}">@csrf
<label>Customer decision <select name="decision" required><option value="approved">Approved</option><option value="rejected">Rejected</option></select></label>
<label>Confirmation source <select name="decision_source" required><option value="in_person">In person</option><option value="telephone">Telephone</option><option value="email">Email</option><option value="other">Other</option></select></label>
<label>Reason / customer confirmation record <textarea name="decision_note" required maxlength="1500"></textarea></label><button type="submit">Record decision</button></form>
@endif
</div>
@empty<p>No quote revisions yet. Existing repair quote remains unchanged until an approved revision.</p>@endforelse
</div>
<p><a href="{{ route('ra.repair_quotes.index') }}">All repair quotes</a> · <a href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($ticket->id)) }}">Repair ticket</a></p>
@endsection
