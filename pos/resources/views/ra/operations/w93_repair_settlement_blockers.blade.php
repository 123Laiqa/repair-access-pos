@extends('ra.layout')
@section('title','Repair settlement blockers #'.$repair->id)
@section('topbar','Repair settlement readiness')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Repair settlement blockers</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><a class="btn light" href="{{ route('ra.w90.repair_financial_review.show',$repair->id) }}">Financial evidence</a></div>
<div class="notice"><b>PAYMENT NOT VERIFIED — CUSTOMER HANDOVER HOLD.</b> This read-only diagnostic shows why settlement cannot be certified. It cannot mark a repair paid, allocate money, or release a device.</div>
<div class="card"><h2>Repair and documented sale</h2><p><b>Repair quote:</b> £{{ number_format(((int)$repair->quote_pence)/100,2) }}</p><p><b>W89 mapping:</b> {{ $link ? 'Documented (not payment proof)' : 'Not recorded' }}</p>
@if($sale)
<p><b>Sale #:</b> {{ $sale->id }} · <b>Sale status:</b> {{ $sale->status }}</p>
<p><b>Sale total:</b> £{{ number_format($details['sale_total_pence']/100,2) }} · <b>Stored sale paid:</b> £{{ number_format($details['stored_paid_pence']/100,2) }}</p>
@if(isset($details['payment_entries_pence']))<p><b>Payment entries total:</b> £{{ number_format($details['payment_entries_pence']/100,2) }} <small>(not assigned to repair)</small></p>@endif
@if(isset($details['product_line_count']))<p><b>POS product lines:</b> {{ $details['product_line_count'] }}</p>@endif
@else<p>No verified same-shop, same-branch, same-customer sale is available; sale financial figures are withheld.</p>@endif
</div>
<div class="card"><h2>Settlement blockers ({{ count($blockers) }})</h2><table><thead><tr><th>Code</th><th>Reason</th></tr></thead><tbody>@foreach($blockers as $b)<tr><td><code>{{ $b['code'] }}</code></td><td>{{ $b['description'] }}</td></tr>@endforeach</tbody></table></div>
<div class="card"><h2>Decision: NOT VERIFIED</h2><p><b>Allocated repair amount:</b> UNKNOWN. <b>Outstanding repair balance:</b> UNKNOWN. <b>Handover:</b> HOLD.</p><p>For accurate clearance, Repair Access needs its own auditable repair invoice/charge, payment allocation ledger and reconciliation rules that prevent POS product receipts, returns and credit notes from being misapplied. W84 remains locked until separate policies are implemented and accepted.</p></div>
<div class="card"><h2>Repair charge snapshot</h2><p>Create/review an optional internal unapproved draft only. Never treats sale receipts as repair payments.</p><a class="btn light" href="{{ route('ra.w94.repair_invoice_draft.show',$repair->id) }}">Review invoice draft</a></div>
@endsection
