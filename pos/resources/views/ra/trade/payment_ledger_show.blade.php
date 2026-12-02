@extends('ra.layout')
@section('title','Trade Payment Ledger Record')
@section('topbar','Trade finance · Payment audit')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T17 / READ ONLY</div><h1>Invoice record #{{ $invoice->id }} — payment history</h1><p class="sub">No payment can be posted from this screen.</p></div><a class="btn light" href="{{ route('ra.trade.finance.ledger') }}">All records</a></div>
@php
$validIssued = $invoice->invoice_number !== null && $invoice->issued_at !== null && in_array($invoice->status,['issued','partially_paid','paid'],true);
$recorded = (int)$invoice->recorded_pence;
$balance = $validIssued ? max(0,(int)$invoice->total_pence-$recorded) : null;
@endphp
@if(!$validIssued)<div class="notice error">NOT ISSUED / NOT PAYABLE. This record has no valid issued invoice reference, issuance date and status combination. Amounts are provisional; VAT is not established.</div>@endif
<div class="card"><h2>Record summary</h2><p><strong>Trade job:</strong> #{{ $invoice->job_id }} — {{ $invoice->repair_name }}</p><p><strong>Type:</strong> {{ str_replace('_',' ',$invoice->invoice_type) }} · <strong>Status:</strong> {{ $invoice->status }}</p><p><strong>Invoice number:</strong> {{ $invoice->invoice_number ?? 'Not allocated' }} · <strong>Issued:</strong> {{ $invoice->issued_at ?? 'No' }}</p><p><strong>{{ $validIssued ? 'Issued total' : 'Provisional subtotal before unconfigured VAT' }}:</strong> £{{ number_format(($validIssued ? $invoice->total_pence : $invoice->subtotal_pence)/100,2) }}</p><p><strong>Recorded payment entries:</strong> £{{ number_format($recorded/100,2) }}</p><p><strong>Outstanding:</strong> {{ $balance === null ? 'Not payable' : '£'.number_format($balance/100,2) }}</p>
@if($validIssued && $recorded>(int)$invoice->total_pence)<p class="notice error">Recorded payments exceed issued total. Manual reconciliation required.</p>@endif
@if($recorded !== (int)$invoice->paid_pence)<p class="notice error">Recorded payments and invoice paid snapshot differ; review before further operations.</p>@endif
</div>
<div class="card"><h2>Recorded payments (audit only)</h2><div class="table-wrap"><table><thead><tr><th>ID</th><th>Payment date</th><th>Amount</th><th>Method</th><th>Reference</th><th>Recorded by</th></tr></thead><tbody>@forelse($payments as $p)<tr><td>#{{ $p->id }}</td><td>{{ $p->paid_at }}</td><td>£{{ number_format($p->amount_pence/100,2) }}</td><td>{{ $p->payment_method }}</td><td>{{ $p->reference ?? '—' }}</td><td>{{ $p->recorded_by }}</td></tr>@empty<tr><td colspan="6">No payments recorded.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Finance audit events</h2><div class="table-wrap"><table><thead><tr><th>When</th><th>Action</th><th>Actor ID</th></tr></thead><tbody>@forelse($audit as $a)<tr><td>{{ $a->created_at }}</td><td>{{ $a->action }}</td><td>{{ $a->actor_id ?? 'System' }}</td></tr>@empty<tr><td colspan="3">No audit records.</td></tr>@endforelse</tbody></table></div></div>
@endsection
