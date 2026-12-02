@extends('ra.layout')
@section('title','Corporate Invoice Preparation')
@section('topbar','Corporate invoice preparation')
@section('content')
<div class="card"><a class="btn light" href="{{ route('ra.corporate.finance.register') }}">Corporate Finance Register (C17)</a></div>
<div class="pagehead"><div><div class="eyebrow">C16 / INTERNAL PREPARATION</div><h1>Invoice preparation — Batch #{{ $batch->id }}</h1><p class="sub">Not a VAT invoice, payment request, or posting to the accounting ledger.</p></div><a class="btn light" href="{{ route('ra.corporate.billing.review',$batch->id) }}">Back to review</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Approved draft</h2><p>Draft #{{ $draft->id }} · {{ strtoupper($draft->status) }} · {{ $draft->currency }}</p><p>{{ $draft->description }}</p><p>Excluding VAT: {{ number_format($draft->amount_ex_vat,2) }} · Indicative rate: {{ number_format($draft->vat_rate,2) }}%</p><div class="notice">VAT treatment and invoice identifiers must be verified by finance before any real invoice is issued.</div></div>
@if($prepared)
<div class="card"><h2>Prepared record (immutable)</h2><p><strong>{{ $prepared->internal_reference }}</strong> · {{ $prepared->status }}</p><p>Billing name: {{ $prepared->billing_name }}</p><p>Billing address: {{ $prepared->billing_address }}</p><p>Customer reference: {{ $prepared->customer_reference ?: '—' }}</p><p>{{ $prepared->currency }} {{ number_format($prepared->net_minor/100,2) }} net · {{ number_format($prepared->vat_minor/100,2) }} indicative VAT · {{ number_format($prepared->gross_minor/100,2) }} indicative total</p><p>Prepared by user #{{ $prepared->prepared_by }} on {{ $prepared->prepared_at }}</p><div class="notice">NOT ISSUED — no invoice number, email, VAT entry, or payment collection.</div></div>
@elseif($draft->status==='approved')
<div class="card"><h2>Prepare internal record</h2><form method="POST" action="{{ route('ra.corporate.invoice.preparation.store',$batch->id) }}">@csrf<label>Customer billing name</label><input name="billing_name" maxlength="180" value="{{ old('billing_name') }}" required><label>Billing address</label><textarea name="billing_address" maxlength="1500" required>{{ old('billing_address') }}</textarea><label>Customer reference (optional)</label><input name="customer_reference" maxlength="120" value="{{ old('customer_reference') }}"><label>Internal note (optional)</label><textarea name="internal_note" maxlength="2000">{{ old('internal_note') }}</textarea><button class="btn" type="submit">Create non-posting preparation</button></form></div>
@else<div class="notice">Draft must be approved in C15 by a different authorised user first.</div>@endif
@endsection
