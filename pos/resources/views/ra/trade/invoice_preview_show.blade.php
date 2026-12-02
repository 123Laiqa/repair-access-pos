@extends('ra.layout')
@section('title','Trade Invoice Preview')
@section('topbar','Trade finance · Preview')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T17 / READ-ONLY PREVIEW</div><h1>Trade job #{{ $job->id }} financial preview</h1><p class="sub">Not an invoice, not a payment request, and not a VAT document.</p></div><a class="btn light" href="{{ route('ra.trade.finance.preview') }}">All previews</a></div>
<div class="card"><h2>Provider → Sending shop (draft estimate only)</h2>
<p><strong>Provider:</strong> {{ $job->provider_name }}<br><strong>Sending shop:</strong> {{ $job->sender_name ?? 'Unknown' }}<br><strong>Job:</strong> {{ $job->device_type }} — {{ $job->repair_name }}<br><strong>Status:</strong> {{ ucwords(str_replace('_',' ',$job->status)) }}</p>
<p><strong>Repair amount:</strong> {{ $repair === null ? 'Not quoted' : '£'.number_format($repair/100,2) }}<br><strong>Delivery charge:</strong> £{{ number_format($delivery/100,2) }}<br><strong>Subtotal (excluding unconfigured VAT):</strong> {{ $serviceTotal === null ? 'Unavailable' : '£'.number_format($serviceTotal/100,2) }}</p>
<p class="muted">VAT/issuer legal details have not been configured; no final invoice total is claimed.</p></div>
<div class="card"><h2>Repair Access → Provider (commission estimate only)</h2>
<p><strong>Commission basis:</strong> {{ $repair === null ? 'Unavailable' : '£'.number_format($repair/100,2) }} repair only; delivery excluded<br><strong>Job completion:</strong> {{ $asOf ?? 'Not completed' }}<br><strong>Applicable historical rate:</strong> {{ $rule ? number_format($rule->rate_basis_points/100,2).'% (rule #'.$rule->id.')' : 'Not configured for job completion date' }}<br><strong>Estimated commission (before any applicable VAT):</strong> {{ $commission === null ? 'Unavailable' : '£'.number_format($commission/100,2) }}</p>
@if(!$isCompleted)<p class="muted">Not completed: no commission becomes due from this preview.</p>@elseif(!$rule)<p class="muted">No effective rate existed at completion. A future rate cannot be silently backdated onto this job.</p>@endif
<p class="muted">This preview never inserts a commission snapshot or invoice.</p></div>
<div class="card"><h2>Issuance safeguards</h2><p>Invoice issuance is not enabled. Before Phase 4: confirm legal issuer identity, VAT rules and number sequence; authorise each invoice explicitly.</p>
@if($existingInvoices->count())<p><strong>Existing invoice records:</strong> @foreach($existingInvoices as $inv) #{{ $inv->id }} ({{ $inv->invoice_type }}, {{ $inv->status }}) @endforeach</p>@endif
@if($existingCommission)<p><strong>Existing commission record:</strong> #{{ $existingCommission->id }} ({{ $existingCommission->status }})</p>@endif
</div>
<div class="card"><h2>Internal invoice drafts (Phase 4B)</h2><p>Superadmin only. Draft records are NOT legally issued invoices and have no invoice number or VAT calculation.</p>
<a class="btn light" href="{{ route('ra.trade.finance.drafts') }}">Review existing drafts</a>
@if($isCompleted && $repair !== null && $delivery >= 0 && !$existingInvoices->where('invoice_type','provider_to_sender')->count())
<form method="POST" action="{{ route('ra.trade.finance.drafts.store',$job->id) }}" style="margin-top:15px">@csrf
<label class="check-row"><input type="checkbox" name="confirm_draft" value="1" required style="width:auto;min-height:auto"> I understand this creates an INTERNAL, unissued draft only; it is not a VAT document.</label>
<button class="btn" type="submit">Create internal draft for completed job #{{ $job->id }}</button></form>
@elseif($existingInvoices->where('invoice_type','provider_to_sender')->count())<p class="muted">An invoice record already exists for this job and type. No duplicate can be created.</p>
@else<p class="muted">Draft creation is available only for completed jobs with saved repair and delivery amounts.</p>@endif
</div>
@endsection
