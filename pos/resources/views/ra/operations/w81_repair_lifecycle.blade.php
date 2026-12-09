@extends('ra.layout')
@section('title','Repair lifecycle #'.$repair->id)
@section('topbar','Repair lifecycle')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Retail repair · #RA-R{{ $repair->id }}</div><h1>Repair lifecycle overview</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }} · {{ $branch->name ?? 'Branch' }}</p></div><div class="actions"><a class="btn light" href="{{ route('ra.repairs') }}">All repairs</a><a class="btn soft" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($repair->id)) }}">Ticket details</a></div></div>
@if($closed)<div class="notice">This ticket has a closed status: <b>{{ $repair->status }}</b>. The checklist below is evidence-based; closed status does not itself prove QC or handover.</div>@endif
<div class="grid two">
<div class="card"><h2>Current ticket</h2><p><b>Status:</b> {{ ucwords(str_replace('_',' ',$repair->status)) }}</p><p><b>Customer:</b> {{ $customer->name ?? 'Unknown' }}</p><p><b>Fault:</b> {{ $repair->fault }}</p><p><b>Technician:</b> {{ $technician ?? 'Unassigned' }}</p><p><b>Due:</b> {{ $repair->due_date ?? 'Not set' }}</p></div>
<div class="card"><h2>Next actions</h2><p class="sub">Existing, permission-checked module screens:</p><div class="actions" style="display:flex;flex-wrap:wrap;gap:10px"><a class="btn light" href="{{ route('ra.repair_diag.show', \App\Support\RaRepairSlug::key($repair->id)) }}">Diagnostics</a><a class="btn light" href="{{ route('ra.repair.parts_invoice', \App\Support\RaRepairSlug::key($repair->id)) }}">Parts / invoice</a><a class="btn light" href="{{ route('ra.repair_board') }}">Technician board</a><a class="btn light" href="{{ route('ra.w82.qc.show', $repair->id) }}">QC &amp; handover</a><a class="btn light" href="{{ route('ra.w86.repair_settlement.show', $repair->id) }}">Payment evidence</a>@if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))<a class="btn light" href="{{ route('ra.repair_quotes.show', \App\Support\RaRepairSlug::key($repair->id)) }}">Quote &amp; approval</a>
@if(\App\Support\RaShopFeatures::allows((int)$repair->ra_shop_id,'retail-repairs'))
<a class="btn light" href="{{ route('ra.w99.quote_decision.show',$repair->id) }}">Quote consent evidence</a>
<a class="btn light" href="{{ route('ra.w94.repair_invoice_draft.show',$repair->id) }}">Invoice draft</a>
@if(auth()->user()->ra_role==='owner')<a class="btn light" href="{{ route('ra.w109.invoice.show',$repair->id) }}">Issue / view invoice</a>@endif
<a class="btn light" href="{{ route('ra.w95.receipt_review.show',$repair->id) }}">Receipt evidence</a>
<a class="btn light" href="{{ route('ra.w110.allocations.show',$repair->id) }}">Invoice allocations</a>
<a class="btn light" href="{{ route('ra.w108.identity.show',$repair->id) }}">Collection identity</a>
@endif
@endif</div><p class="tiny" style="margin-top:14px">No write actions on this page. Follow existing authorization and approval processes.</p></div>
</div>
<div class="card"><h2>Customer-to-technician journey</h2><div class="table-wrap"><table><thead><tr><th>Stage</th><th>Evidence</th><th>Result</th></tr></thead><tbody>@foreach($checkpoints as $c)<tr><td><b>{{ $c['label'] }}</b></td><td>{{ $c['detail'] }}</td><td>{{ $c['done'] ? 'Recorded' : 'Pending / review' }}</td></tr>@endforeach</tbody></table></div><p class="tiny">Parts can legitimately be zero. A quote may be unnecessary for certain jobs; these are review signals, not automatic blockers. QC and collection require separately validated records.</p></div>
<div class="card"><h2>Recent repair events</h2><div class="table-wrap"><table><thead><tr><th>Time</th><th>From</th><th>To</th><th>Notes</th></tr></thead><tbody>@forelse($events as $e)<tr><td>{{ $e->created_at }}</td><td>{{ $e->old_status ?: '—' }}</td><td>{{ $e->new_status ?: '—' }}</td><td>{{ $e->note }}</td></tr>@empty<tr><td colspan="4">No repair events recorded</td></tr>@endforelse</tbody></table></div></div>
@endsection
