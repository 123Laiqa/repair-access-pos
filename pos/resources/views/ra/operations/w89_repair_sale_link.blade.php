@extends('ra.layout')
@section('title','Repair sale evidence #'.$repair->id)
@section('topbar','Repair sale evidence mapping')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Sale evidence mapping</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><a class="btn light" href="{{ route('ra.w86.repair_settlement.show',$repair->id) }}">Payment evidence</a></div>
<div class="notice"><b>Payment NOT VERIFIED — handover LOCKED.</b> This mapping is an Owner/Manager evidence assertion only, not a payment, invoice, proof of settlement, or outstanding-balance calculation.</div>
@if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
@if($errors->any())<div class="card"><p><b>Review blocked:</b> {{ $errors->first() }}</p></div>@endif
@if(!$ready)
<div class="card"><h2>W89 database migration pending</h2><p>Code deployed safely. No mapping form is available until targeted MySQL migration has been reviewed and applied. Existing W84 handover lock remains enabled.</p></div>
@elseif($link)
<div class="card"><h2>Recorded review evidence</h2><p><b>Sale:</b> #{{ $link->ra_sale_id }}</p><p><b>Evidence reference:</b> {{ $link->evidence_reference }}</p><p><b>Reason:</b> {{ $link->reason }}</p><p><b>Linked by user ID:</b> {{ $link->linked_by }}</p><p><b>Date:</b> {{ $link->created_at }}</p><p><b>Sale amount:</b> {{ $sale ? '£'.number_format($sale->total_pence/100,2) : 'Not available' }}</p><p><b>Sale state:</b> {{ $sale->status ?? 'Not available' }}</p><p><b>Settlement:</b> NOT VERIFIED (refunds, voids, payment settlement and charge allocation not yet reconciled)</p><p><b>Handover:</b> HOLD</p></div>
@else
<div class="card"><h2>Owner/Manager evidence review</h2><p>Enter a genuine sale ID only when you have independent documentation proving this sale was for this repair. Same customer, branch or matching amount alone is NOT sufficient.</p>
<form action="{{ route('ra.w89.repair_sale_link.store',$repair->id) }}" method="POST">@csrf
<p><label>Sale ID (real sale only)</label><input name="sale_id" type="number" min="1" required value="{{ old('sale_id') }}"></p>
<p><label>Receipt / evidence reference</label><input name="evidence_reference" maxlength="160" required value="{{ old('evidence_reference') }}"></p>
<p><label>Why this exact sale pays for this repair (20+ characters)</label><textarea name="reason" minlength="20" maxlength="2000" required>{{ old('reason') }}</textarea></p>
<p><label><input name="attest" type="checkbox" value="1" required> I reviewed independent supporting documentation. This does not certify payment or authorize handover.</label></p>
<button class="btn" type="submit">Record evidence link (NOT a payment)</button>
</form></div>
@endif
<div class="card"><h2>Financial safeguards pending</h2><p>Refund/return/VOID events, payment receipts, credit notes, customer authorization and QC must be reconciled before customer handover can ever be released. W84 HTTP 423 handover guard remains unchanged.</p></div>
<div class="card"><h2>Financial reconciliation evidence</h2><p>Inspect the documented sale, payment entries, refunds, returns, credit notes and VOID flags without declaring this repair paid or unlocking handover.</p><a class="btn light" href="{{ route('ra.w90.repair_financial_review.show',$repair->id) }}">Open read-only financial evidence</a></div>
@endsection
