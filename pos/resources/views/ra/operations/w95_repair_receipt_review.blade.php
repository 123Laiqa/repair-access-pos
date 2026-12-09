@extends('ra.layout')
@section('title','Repair #'.$repair->id.' receipt evidence')
@section('topbar','Repair receipt review')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Repair receipt register — two-person review</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><div class="actions"><a class="btn light" href="{{ route('ra.w94.repair_invoice_draft.show',$repair->id) }}">Invoice draft</a><a class="btn light" href="{{ route('ra.w110.allocations.show',$repair->id) }}">Invoice allocations</a></div></div>
<div class="notice">A cashier, manager or owner can record receipt evidence for their branch. A different owner checks that evidence before it can be allocated to an issued invoice.</div>
@if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
@if($errors->any())<div class="card"><b>Action refused</b><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
@if(!$ready)
<div class="card"><h2>Database migrations pending</h2><p>Run W94 migration first, then W95 only after fresh production backup and targeted SQL dry-run. No receipt entries can be written.</p></div>
@else
<div class="card"><h2>Charge evidence</h2><p>Repair quote: <b>£{{ number_format(((int)$repair->quote_pence)/100,2) }}</b></p>
@if(!$draft)<p>Create an invoice draft from the reviewed customer quote first. An owner who did not prepare the draft must authorize the charge.</p>
@else
<p>Internal W94 draft: <b>#{{ $draft->id }}</b> — £{{ number_format(((int)$draft->quote_snapshot_pence)/100,2) }}; state {{ $draft->status }}</p>
@if((int)$draft->quote_snapshot_pence !== (int)$repair->quote_pence)<p><b>QUOTE CHANGED — do not record or review receipts.</b></p>@endif
@if(!$authorization)
<p><b>Independent charge authorization: MISSING.</b> An owner other than the draft preparer must authorize the charge. The owner can then issue the invoice.</p>
@if(auth()->user()->ra_role==='owner' && (int)$draft->created_by !== (int)auth()->id() && (int)$draft->quote_snapshot_pence===(int)$repair->quote_pence)
<form method="POST" action="{{ route('ra.w95.receipt_review.authorize_charge',$repair->id) }}">@csrf<label><input type="checkbox" name="ack" value="1" required> I independently checked the real repair quote and authorize INTERNAL receipt evidence review; not an issued invoice or settlement.</label><p><button class="btn" type="submit">Authorize reviewed charge</button></p></form>
@endif
@else<p>Independent charge authorization #{{ $authorization->id }} recorded. Still not an issued customer invoice.</p>@endif
@endif
</div>
<div class="card"><h2>Receipt evidence (not certified settlement)</h2><p><b>Owner-reviewed receipt evidence:</b> £{{ number_format($verified/100,2) }} — NOT a final cleared balance.</p><p><b>Awaiting verification:</b> £{{ number_format($pending/100,2) }}</p><p>Refunds, reversals, cancellations and charge changes are not reconciled here. No payable/paid balance or customer handover is certified.</p></div>
@if($draft && $authorization && (auth()->user()->ra_role==='owner' || config('ra_financial.actions_enabled',false)) && (int)$draft->quote_snapshot_pence===(int)$repair->quote_pence)
<div class="card"><h2>Record genuine receipt for independent review</h2><p>A different owner reviews each receipt.</p><p>Never enter a POS product sale reference, fabricated receipt, test cash or assumed bank settlement. This records evidence as PENDING REVIEW only.</p>
<form method="POST" action="{{ route('ra.w95.receipt_review.record',$repair->id) }}">@csrf
<label>Amount in pence (e.g. 2500 = £25.00)<input name="amount_pence" type="number" required min="1" max="1000000000" value="{{ old('amount_pence') }}"></label>
<label>Payment method<select name="payment_method" required><option value="cash">Cash</option><option value="card">Card</option><option value="bank_transfer">Bank transfer</option><option value="other">Other</option></select></label>
<label>Unique real receipt/evidence reference<input name="evidence_reference" required minlength="5" maxlength="160" value="{{ old('evidence_reference') }}"></label>
<label><input type="checkbox" name="ack" value="1" required> I have independently checked real customer payment evidence and understand this is a pending review only.</label>
<p><button class="btn" type="submit">Record PENDING receipt evidence</button></p></form></div>
@endif
@if($entries->count())<div class="card"><h2>Receipt evidence review log</h2><table><thead><tr><th>Ref</th><th>Amount</th><th>Method</th><th>Status</th><th>Review</th></tr></thead><tbody>@foreach($entries as $entry)<tr><td>{{ $entry->evidence_reference }}</td><td>£{{ number_format(((int)$entry->amount_pence)/100,2) }}</td><td>{{ $entry->payment_method }}</td><td>{{ $entry->status }}</td><td>
@if($entry->status==='pending_review' && auth()->user()->ra_role==='owner' && (int)$entry->recorded_by !== (int)auth()->id())
@foreach(['verify'=>'Verify evidence','reject'=>'Reject evidence'] as $decision=>$label)<form method="POST" action="{{ route('ra.w95.receipt_review.review',[$repair->id,$entry->id]) }}">@csrf<input type="hidden" name="decision" value="{{ $decision }}"><label>Review note<input name="review_decision_note" maxlength="255"></label><label><input name="ack" value="1" type="checkbox" required> Independently reviewed source evidence</label><button class="btn" type="submit">{{ $label }}</button></form>@endforeach
@else—@endif
</td></tr>@endforeach</tbody></table></div>@endif
@endif
<div class="card"><h2>Repair collection progress</h2><p>After the owner reviews the receipt, allocate it to the issued invoice and request independent owner review. Collection also requires the repair, QC and recipient identity checks.</p>@if(auth()->user()->ra_role!=='cashier')<a class="btn light" href="{{ route('ra.w93.repair_settlement_blockers.show',$repair->id) }}">Settlement blockers</a>@endif</div>
@if(auth()->user()->ra_role!=='cashier')<div class="card"><h2>Refund / reversal evidence</h2><p>Independent two-Owner review of supporting refund or correction evidence. No money sent, balance settled or handover unlocked.</p><a class="btn light" href="{{ route('ra.w96.reversals.show',$repair->id) }}">Open reversal evidence</a></div>@endif
@endsection
