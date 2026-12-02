@extends('ra.layout')
@section('title','Repair #'.$repair->id.' reversal evidence')
@section('topbar','Repair receipt reversals')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Receipt refund & reversal evidence</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><a class="btn light" href="{{ route('ra.w95.receipt_review.show',$repair->id) }}">Receipt review</a></div>
<div class="notice"><b>NOT A FINANCIAL REFUND OR SETTLEMENT CERTIFICATE — HANDOVER HOLD.</b> This is a two-Owner audit of documented refund, chargeback or receipt-correction evidence. It does not send money, change W95 original receipts, certify outstanding balance or alter W84 HTTP 423 protection.</div>

<?php if(session('success')): ?>
<div class="notice">{{ session('success') }}</div>
<?php endif; ?>


<?php if($errors->any()): ?>
<div class="card"><b>Action refused</b><ul>
<?php foreach($errors->all() as $message): ?>
<li>{{ $message }}</li>
<?php endforeach; ?>
</ul></div>
<?php endif; ?>


<?php if(!$ready): ?>
<div class="card"><h2>W96 migration pending</h2><p>No evidence can be posted until the targeted W96 MySQL migration is reviewed, backed up and run.</p></div>

<?php else: ?>

<div class="card"><h2>Verified W95 receipts available for review</h2>

<?php if(!$receipts->count()): ?>
<p>No verified W95 receipt evidence. No refund or reversal can be recorded. Do not create test customer transactions.</p>

<?php else: ?>

<table><thead><tr><th>Receipt ID</th><th>Evidence ref</th><th>Amount</th><th>Review state</th></tr></thead><tbody>
<?php foreach($receipts as $receipt): ?>
<tr><td>#{{ $receipt->id }}</td><td>{{ $receipt->evidence_reference }}</td><td>£{{ number_format(((int)$receipt->amount_pence)/100,2) }}</td><td>{{ $reversals->firstWhere('ra_repair_receipt_review_id',$receipt->id)->status ?? 'No reversal case' }}</td></tr>
<?php endforeach; ?>
</tbody></table>

<?php endif; ?>
</div>

<?php if(auth()->user()->ra_role==='owner' && $receipts->count()): ?>

<div class="card"><h2>Record genuine reversal evidence — pending second Owner review</h2><p>Only submit if an actual refund/chargeback/correction has independent external evidence. Each verified receipt permits one reversal case; no partial refunds in W96.</p>
<form method="POST" action="{{ route('ra.w96.reversals.request',$repair->id) }}">
{!! csrf_field() !!}

<label>Original verified receipt<select name="receipt_id" required><option value="">Select real receipt</option>
<?php foreach($receipts as $receipt): ?>

<?php if(!$reversals->contains('ra_repair_receipt_review_id',$receipt->id)): ?>
<option value="{{ $receipt->id }}">#{{ $receipt->id }} — £{{ number_format(((int)$receipt->amount_pence)/100,2) }} ({{ $receipt->evidence_reference }})</option>
<?php endif; ?>

<?php endforeach; ?>
</select></label>
<label>Evidence type<select name="reversal_type" required><option value="refund_evidence">Externally evidenced full refund</option><option value="chargeback_evidence">Externally evidenced chargeback</option><option value="correction_evidence">Original receipt entry correction</option></select></label>
<label>External reversal evidence reference<input name="evidence_reference" required minlength="5" maxlength="160"></label>
<label>Reason (20 characters minimum)<textarea name="reason" required minlength="20" maxlength="2000"></textarea></label>
<label><input type="checkbox" name="ack" value="1" required> I independently checked real external evidence. This is NOT an actual money movement.</label>
<p><button class="btn" type="submit">Submit reversal evidence for independent review</button></p></form></div>

<?php endif; ?>

<div class="card"><h2>Reversal evidence audit log</h2>

<?php if(!$reversals->count()): ?>
<p>No reversal evidence recorded.</p>
<?php else: ?>

<table><thead><tr><th>Evidence ref</th><th>Original receipt</th><th>Amount</th><th>Type</th><th>Status</th><th>Second Owner</th></tr></thead><tbody>
<?php foreach($reversals as $row): ?>
<tr><td>{{ $row->evidence_reference }}</td><td>#{{ $row->ra_repair_receipt_review_id }}</td><td>£{{ number_format(((int)$row->amount_pence)/100,2) }}</td><td>{{ $row->reversal_type }}</td><td>{{ $row->status }}</td><td>

<?php if($row->status==='pending_review' && auth()->user()->ra_role==='owner' && (int)$row->requested_by !== (int)auth()->id()): ?>


<?php foreach(['approve_evidence'=>'Approve evidence','reject'=>'Reject evidence'] as $value=>$label): ?>
<form method="POST" action="{{ route('ra.w96.reversals.review',[$repair->id,$row->id]) }}">
{!! csrf_field() !!}
<input type="hidden" name="decision" value="{{ $value }}"><label>Independent review reason<input name="review_note" required minlength="15" maxlength="255"></label><label><input type="checkbox" name="ack" value="1" required> I independently reviewed external evidence</label><button type="submit" class="btn">{{ $label }}</button></form>
<?php endforeach; ?>


<?php else: ?>

{{ $row->reviewed_at ? 'Reviewed' : '—' }}

<?php endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table>

<?php endif; ?>
</div>

<?php endif; ?>

<div class="card"><h2>Unresolved settlement requirements</h2><p>Refund gateway/bank execution, partial refunds, posted credits, final net settlement, customer identity, QC second-person approval and actual handover HTTP423 acceptance remain incomplete. This module never changes a verified W95 receipt or W84 handover policy.</p></div>
@endsection
