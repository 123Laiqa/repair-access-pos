@extends('ra.layout')
@section('title','Repair Review Hub')
@section('topbar','Repair review hub')
@section('content')
<div class="page-head"><div><div class="eyebrow">RETAIL REPAIRS</div><h1>Repair Review Hub</h1><p class="muted">Choose a repair to open lifecycle, QC, payment evidence or financial review. These links do not change any records.</p></div></div>
<div class="card"><h2>Find a repair</h2>
<form method="GET" action="{{ route('ra.w91.repair_review.index') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
<label style="flex:1;min-width:180px">Repair ID <input type="number" min="1" name="repair_id" value="{{ $needle }}" placeholder="e.g. 7" /></label>
<button class="btn primary" type="submit">Find repair</button><a class="btn light" href="{{ route('ra.w91.repair_review.index') }}">Show recent</a>
</form></div>
<div class="card"><h2>Recent permitted repairs</h2>
<div style="overflow-x:auto"><table class="table" style="width:100%"><thead><tr><th>Repair</th><th>Branch</th><th>Status</th><th>Quote</th><th>Open</th></tr></thead><tbody>
@forelse($repairs as $repair)
<tr><td>#{{ $repair->id }}</td><td>#{{ $repair->ra_branch_id }}</td><td>{{ ucfirst((string)$repair->status) }}</td><td>£{{ number_format(((int)$repair->quote_pence)/100,2) }}</td>
<td style="min-width:270px">
<a href="{{ route('ra.repairs.show',$repair->id) }}">Ticket</a> ·
@if(\Illuminate\Support\Facades\Route::has('ra.repair_lifecycle.show'))<a href="{{ route('ra.repair_lifecycle.show',$repair->id) }}">Lifecycle</a> · @endif
@if(\Illuminate\Support\Facades\Route::has('ra.w82.qc.show'))<a href="{{ route('ra.w82.qc.show',$repair->id) }}">QC</a> · @endif
@if(\Illuminate\Support\Facades\Route::has('ra.w86.repair_settlement.show'))<a href="{{ route('ra.w86.repair_settlement.show',$repair->id) }}">Payment</a> · @endif
@if(\Illuminate\Support\Facades\Route::has('ra.w89.repair_sale_link.show'))<a href="{{ route('ra.w89.repair_sale_link.show',$repair->id) }}">Sale link</a> · @endif
<a href="{{ route('ra.w93.repair_settlement_blockers.show',$repair->id) }}">Settlement blockers</a> · 
<a href="{{ route('ra.w94.repair_invoice_draft.show',$repair->id) }}">Invoice draft</a> · 
@if(\Illuminate\Support\Facades\Route::has('ra.w95.receipt_review.show'))<a href="{{ route('ra.w95.receipt_review.show',$repair->id) }}">Receipt review</a> · @endif
@if(\Illuminate\Support\Facades\Route::has('ra.w96.reversals.show'))<a href="{{ route('ra.w96.reversals.show',$repair->id) }}">Reversal evidence</a> · @endif
@if(\Illuminate\Support\Facades\Route::has('ra.w99.quote_decision.show'))<a href="{{ route('ra.w99.quote_decision.show',$repair->id) }}">Quote decision</a> · @endif
@if(\Illuminate\Support\Facades\Route::has('ra.w97.evidence_reconciliation.show'))<a href="{{ route('ra.w97.evidence_reconciliation.show',$repair->id) }}">Net evidence</a> · @endif
@if(\Illuminate\Support\Facades\Route::has('ra.w103.custody.index'))<a href="{{ route('ra.w103.custody.index',$repair->id) }}">Internal custody</a> · <a href="{{ route('ra.w104.loaner.index',$repair->id) }}">Courtesy loaner</a> · <a href="{{ route('ra.w106.storage.repair',$repair->id) }}">Storage position</a> · <a href="{{ route('ra.w106.storage.index') }}">Storage bins</a> · <a href="{{ route('ra.w105.assets.index') }}">Loaner assets</a> ·  · @endif
@if(\Illuminate\Support\Facades\Route::has('ra.w90.repair_financial_review.show'))<a href="{{ route('ra.w90.repair_financial_review.show',$repair->id) }}">Financial review</a>@endif
</td></tr>
@empty<tr><td colspan="5">No matching repairs in your permitted active branches.</td></tr>@endforelse
</tbody></table></div>
<p class="muted">W84 handover remains locked. A completed repair or sale link is not proof of settlement.</p></div>
@endsection
