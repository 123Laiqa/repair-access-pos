@extends('ra.layout')
@section('title','Repair evidence diagnostic #'.$repair->id)
@section('topbar','Repair evidence diagnostic')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Repair evidence diagnostic</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><a class="btn light" href="{{ route('ra.repairs.show', $repair->id) }}">Repair ticket</a></div>
<div class="notice"><b>PAYMENT NOT CERTIFIED — CUSTOMER HANDOVER LOCKED (W84).</b> This page checks internal evidence only. It does not prove bank or payment-provider settlement, confirm a balance, or authorize device release.</div>
<div class="card"><h2>Evidence checks</h2><p><b>Evidence diagnostics:</b> {{ $diagnostic['evidence_checks_passed'] ? 'No configured evidence blockers detected (NOT payment clearance)' : 'Blockers detected' }}</p><p><b>Payment settlement:</b> NOT CERTIFIED</p><p><b>Customer handover:</b> LOCKED — HTTP 423 policy</p></div>
<div class="card"><h2>Invoice and reviewed evidence</h2><p><b>Issued invoice ID:</b> {{ $diagnostic['invoice_id'] ?? 'Not available' }}</p><p><b>Issued invoice gross:</b> £{{ number_format($diagnostic['invoice_gross_pence']/100, 2) }}</p><p><b>Independently reviewed receipt evidence:</b> £{{ number_format($diagnostic['reviewed_evidence_pence']/100, 2) }}</p><p class="tiny">These amounts are documentary evidence only. Outstanding balance and actual settlement are not certified.</p></div>
<div class="card"><h2>Evidence blockers ({{ count($diagnostic['blockers']) }})</h2>
@if(count($diagnostic['blockers']))<div class="table-wrap"><table><thead><tr><th>Code</th></tr></thead><tbody>@foreach($diagnostic['blockers'] as $code)<tr><td><code>{{ $code }}</code></td></tr>@endforeach</tbody></table></div>
@else<p>No blockers detected by the configured evidence checks. W84 remains locked and payment remains unverified.</p>@endif
</div>
@endsection
