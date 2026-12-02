@extends('ra.layout')
@section('title','Repair financial evidence #'.$repair->id)
@section('topbar','Repair financial evidence')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Repair financial reconciliation evidence</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><a class="btn light" href="{{ route('ra.w89.repair_sale_link.show',$repair->id) }}">Sale link review</a></div>
<div class="notice"><b>PAYMENT NOT VERIFIED — HANDOVER HOLD.</b> This is an evidence report, not a repair payment allocation or an authorization to release the device. The W84 server-side handover block remains unchanged.</div>
@if(!$ready)
<div class="card"><h2>W89 mapping schema not available</h2><p>No sale/payment linkage or balance can be calculated.</p></div>
@elseif(!$link)
<div class="card"><h2>No documented sale link for this repair</h2><p>No sale has been independently linked to this repair. No paid, outstanding-balance or settlement conclusion can be made. Please do not link an unrelated customer sale.</p></div>
@elseif(!$sale)
<div class="card"><h2>Linked sale mismatch</h2><p>Cannot verify the same shop, branch and customer for the referenced sale. Financial data withheld; handover remains blocked.</p></div>
@else
<div class="card"><h2>Documented mapping (not proof of payment)</h2><p><b>Repair:</b> #RA-R{{ $repair->id }} | <b>Sale:</b> #{{ $sale->id }}</p><p><b>Evidence reference:</b> {{ $link->evidence_reference }}</p><p><b>Reviewed by user ID:</b> {{ $link->linked_by }}</p><p><b>Sale status:</b> {{ $sale->status }}</p><p><b>Original repair quote:</b> £{{ number_format($repair->quote_pence/100,2) }}</p></div>
<div class="card"><h2>Sale and payment evidence</h2>
<p><b>Sale total:</b> £{{ number_format($sale->total_pence/100,2) }}</p>
<p><b>Sale paid_pence field:</b> £{{ number_format($sale->paid_pence/100,2) }} <small>(stored POS value; not independently verified as repair payment)</small></p>
<p><b>Payment ledger entries:</b> {{ $paymentRows->count() }} | <b>Gross recorded amount:</b> £{{ number_format($paymentTotal/100,2) }}</p>
<p><b>Refund entries:</b> {{ $refundRows->count() }} | <b>Completed refund amount:</b> £{{ number_format($completedRefundTotal/100,2) }}</p>
<p><b>Returns:</b> {{ $returnRows->count() }} | <b>VOID records:</b> {{ $voidRows->count() }}</p>
<p><b>Credit notes:</b> {{ $creditRows->count() }} | <b>Credit note gross:</b> £{{ number_format($creditTotal/100,2) }}</p>
</div>
@if($refundRows->isNotEmpty())
<div class="card"><h2>Refund statuses</h2><table><thead><tr><th>Refund ID</th><th>Status</th><th>Amount</th></tr></thead><tbody>@foreach($refundRows as $r)<tr><td>#{{ $r->id }}</td><td>{{ $r->status }}</td><td>£{{ number_format($r->amount_pence/100,2) }}</td></tr>@endforeach</tbody></table></div>
@endif
@if($returnRows->isNotEmpty() || $voidRows->isNotEmpty())
<div class="card"><h2>Return / VOID conflicts</h2><p>@foreach($returnRows as $r) Return #{{ $r->id }} — {{ $r->status }}; @endforeach @foreach($voidRows as $v) VOID #{{ $v->id }} — {{ $v->status }}; @endforeach</p><p>Manual investigation required. No automatic settlement clearance.</p></div>
@endif
@endif
@if(count($warnings))<div class="card"><h2>Missing or inconsistent evidence</h2>@foreach($warnings as $w)<p>{{ $w }}</p>@endforeach</div>@endif
<div class="card"><h2>Reconciliation decision: NOT VERIFIED</h2><p><b>Repair amount allocated:</b> UNKNOWN. <b>Outstanding repair balance:</b> UNKNOWN — not £0.00. <b>Device handover:</b> HOLD.</p><p>Payment receipts and sale totals may describe other goods or charges. Refunds and credit notes can represent the same underlying event and must not be double-subtracted. A documented repair-specific allocation, settlement policy, second-person QC and customer identity evidence are still required.</p><p>Read-only report. No customer, repair, payment, stock or handover write action is offered.</p></div>
<div class="card"><h2>Why is settlement on HOLD?</h2><p>Review explicit reconciliation blockers. No repair payment is allocated or marked paid.</p><a class="btn light" href="{{ route('ra.w93.repair_settlement_blockers.show',$repair->id) }}">Review settlement blockers</a></div>
@endsection
