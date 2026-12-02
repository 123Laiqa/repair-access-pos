@extends('ra.layout')
@section('title','Repair financial evidence reconciliation')
@section('topbar','Repair evidence reconciliation')
@section('content')
<div class="page-head"><div><div class="eyebrow">RETAIL REPAIR #{{ $r->id }}</div><h1>Repair receipt & reversal evidence reconciliation</h1><p class="muted">Read-only source evidence, not a customer payment certificate.</p></div></div>
<div class="card" style="border-color:#fdba74"><h2>NOT FINANCIALLY CLEARED — HANDOVER HOLD</h2><p>All totals below represent independently reviewed <b>internal evidence</b> only. Real bank/acquirer reconciliation, partial refunds, ledger posting, VAT/credit notes and W84 customer handover approval are NOT implemented here. This report cannot post money or unlock handover.</p></div>
<div class="card"><h2>Evidence-only totals</h2><p><b>Repair quote:</b> £{{ number_format(((int)$r->quote_pence)/100,2) }}</p>
<p><b>Verified receipt evidence:</b> £{{ number_format($verified/100,2) }}</p>
<p><b>Independently reviewed full reversal evidence:</b> £{{ number_format($reviewedReverse/100,2) }}</p>
<p><b>Net reviewed evidence (NOT paid balance):</b> £{{ number_format($net/100,2) }}</p>
<p><b>Pending receipt evidence:</b> £{{ number_format($pending/100,2) }}</p>
<p><b>Pending reversal evidence:</b> £{{ number_format($disputed/100,2) }}</p>
<p><b>Actual outstanding repair balance:</b> UNKNOWN — not £0.00.</p>
</div>
<div class="card"><h2>Safety blockers ({{ count($issues) }})</h2><table class="table"><thead><tr><th>#</th><th>Review requirement</th></tr></thead><tbody>
<?php foreach($issues as $i=>$issue): ?>
<tr><td>{{ $i+1 }}</td><td>{{ $issue }}</td></tr>
<?php endforeach; ?>
</tbody></table></div>
<div class="card"><h2>Review links</h2>
<a class="btn light" href="{{ route('ra.w94.repair_invoice_draft.show',$r->id) }}">Invoice draft</a>
<a class="btn light" href="{{ route('ra.w95.receipt_review.show',$r->id) }}">Receipt review</a>
<a class="btn light" href="{{ route('ra.w96.reversals.show',$r->id) }}">Reversal evidence</a>
<a class="btn light" href="{{ route('ra.w91.repair_review.index') }}">Repair Review Hub</a></div>
@endsection
