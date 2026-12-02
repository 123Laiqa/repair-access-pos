@extends('ra.layout')
@section('title','W109 Repair Invoice Register')
@section('topbar','Repair invoice issuance')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Repair invoice issuance</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><a class="btn light" href="{{ route('ra.w94.repair_invoice_draft.show',$repair->id) }}">Invoice draft</a></div>
<div class="notice"><b>W84 CUSTOMER HANDOVER: HOLD.</b> This is an internal issued-invoice register, not a posted accounting ledger, payment receipt, verified VAT tax invoice, customer email or settlement certification. Validate legal invoice fields and VAT with your accountant before sending any tax invoice to a customer.</div>
@if(session('success'))<div class="notice">{{session('success')}}</div>@endif
@if($errors->any())<div class="card"><b>Invoice not issued</b><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if(!$ready)
<div class="card"><h2>W109 migration pending</h2><p>Read-only until the targeted MySQL table is installed.</p></div>
@elseif($invoice)
<div class="card"><h2>Issued register record — {{ $invoice->invoice_number }}</h2>
<p><b>Status:</b> {{ $invoice->status }} · <b>Issued:</b> {{ $invoice->issued_at }}</p>
<p><b>Customer snapshot:</b> {{ $invoice->customer_name_snapshot }} · <b>Repair:</b> {{ $invoice->repair_description_snapshot }}</p>
<p><b>Net:</b> £{{number_format($invoice->net_pence/100,2)}} · <b>VAT:</b> £{{number_format($invoice->vat_pence/100,2)}} · <b>Total:</b> £{{number_format($invoice->gross_pence/100,2)}} GBP</p>
<p><b>VAT treatment:</b> {{ $invoice->vat_treatment }} @if($invoice->vat_registration_number) · Registration {{ $invoice->vat_registration_number }} @endif</p>
<p>This record is immutable via W109. A later refund or cancellation needs a separately controlled credit-note flow. No payment or W84 release is inferred.</p>
</div>
@else
<div class="card"><h2>Issue one numbered invoice record</h2>
<p>Current quote £{{number_format($repair->quote_pence/100,2)}}. Required: latest independently verified customer quote approval (W99), Owner draft (W94), different Owner charge authorization (W95). An existing linked POS sale blocks duplicate invoicing.</p>
@if(!$eligible)<p><b>NOT ELIGIBLE:</b> Required approved source records are missing or inconsistent. No invoice can be issued.</p>
@elseif(auth()->user()->ra_role!=='owner')<p>Only a shop Owner may issue.</p>
@else
<form method="POST" action="{{route('ra.w109.invoice.issue',$repair->id)}}">@csrf
<div style="margin-bottom:14px"><label><b>VAT treatment (owner must independently verify)</b></label><select name="vat_treatment" required style="display:block;width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:8px"><option value="">Choose verified treatment</option><option value="standard_20">VAT registered — 20% inclusive standard-rated repair</option><option value="not_vat_registered">Shop not VAT registered — no VAT charged</option></select></div>
<div style="margin-bottom:14px"><label><b>VAT registration number (required for VAT registered)</b></label><input style="display:block;width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:8px" name="vat_registration_number" maxlength="32" value="{{old('vat_registration_number')}}"></div>
<div style="margin-bottom:14px"><label><b>Reason if shop is not VAT registered</b></label><input style="display:block;width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:8px" name="tax_reason" maxlength="240" value="{{old('tax_reason')}}"></div>
<label style="display:block;margin:16px 0"><input type="checkbox" name="ack" value="1" required> I verified the real quote, authorization, recipient and VAT treatment. I understand this creates an immutable invoice register entry; no payment or handover is certified.</label>
<button class="btn" type="submit">Issue numbered invoice record</button>
</form>
@endif</div>
@endif
<div class="card"><h2>Payment and collection remain separate</h2><p>W95 is evidence-only. W84 handover remains locked until independently reconciled finance, QC and identity checks are implemented and verified.</p><a class="btn light" href="{{route('ra.w95.receipt_review.show',$repair->id)}}">Receipt review</a></div>
@endsection
