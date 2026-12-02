@extends('ra.layout')
@section('title','Trade Draft Review')
@section('topbar','Trade finance · Draft review')
@section('content')
<div class="pagehead"><div><div class="eyebrow">DRAFT ONLY / NOT ISSUED</div><h1>Internal trade draft #{{ $invoice->id }}</h1><p class="sub">No official invoice number. This is not a VAT invoice, bill, or payment request.</p></div><a class="btn light" href="{{ route('ra.trade.finance.drafts') }}">All drafts</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
<div class="card"><h2>Provider → Sending shop</h2><p><strong>Provider:</strong> {{ $invoice->provider_name }}<br><strong>Sending shop:</strong> {{ $invoice->sender_name }}<br><strong>Job:</strong> #{{ $invoice->job_id }} — {{ $invoice->device_type }} {{ $invoice->repair_name }}<br><strong>Record status:</strong> {{ ucfirst($invoice->status) }}<br><strong>Official invoice number:</strong> Not allocated</p>
<div class="table-wrap"><table><thead><tr><th>Type</th><th>Description</th><th>Provisional amount</th></tr></thead><tbody>@foreach($lines as $line)<tr><td>{{ ucfirst($line->line_type) }}</td><td>{{ $line->description }}</td><td>£{{ number_format($line->line_total_pence/100,2) }}</td></tr>@endforeach</tbody></table></div>
<p><strong>Subtotal before any applicable VAT: £{{ number_format($invoice->subtotal_pence/100,2) }}</strong></p><p class="muted">Tax treatment is unconfigured. Stored zero tax is a technical placeholder, NOT a determination of 0% VAT or a final payable total.</p></div>
<div class="card"><h2>Issuance checklist</h2><p>Issuer details: {{ $issuer ? $issuer->legal_name : 'Missing' }} — {{ $issuer && $issuer->verified_for_issue ? 'Verified' : 'Unverified' }}</p><p>Invoice numbering: disabled. VAT calculation: disabled. Sending/email: disabled. Payments: disabled.</p><p><strong>No "Issue" action is available in this release.</strong></p></div>
@endsection
