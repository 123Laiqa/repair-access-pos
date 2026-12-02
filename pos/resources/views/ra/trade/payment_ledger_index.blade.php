@extends('ra.layout')
@section('title','Trade Payment Ledger')
@section('topbar','Trade finance · Payment ledger')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T17 / PHASE 5A</div><h1>Trade payment ledger</h1><p class="sub">Read-only overview. No payment recording, collection, allocation or invoice issuance.</p></div><a href="{{ route('ra.trade.finance.drafts') }}" class="btn light">Invoice drafts</a></div>
<div class="notice">Draft totals are provisional before VAT and are <strong>not amounts due</strong>. Only legally issued invoices may have an outstanding balance.</div>
<div class="card"><h2>Invoice records</h2>
<form method="GET" action="{{ route('ra.trade.finance.ledger') }}" class="actions" style="margin-bottom:15px"><label for="ledger-status">Status</label><select id="ledger-status" name="status" style="max-width:220px"><option value="all" @selected($filter==='all')>All</option><option value="draft" @selected($filter==='draft')>Draft</option><option value="issued" @selected($filter==='issued')>Issued / part paid</option><option value="paid" @selected($filter==='paid')>Paid</option><option value="void" @selected($filter==='void')>Void / cancelled</option></select><button type="submit" class="btn">Filter</button></form>
<div class="table-wrap"><table><thead><tr><th>Record</th><th>Job</th><th>Status</th><th>Provisional / invoice total</th><th>Recorded payments</th><th>Outstanding</th><th>Action</th></tr></thead><tbody>
@forelse($invoices as $i)
@php
$validIssued = $i->invoice_number !== null && $i->issued_at !== null && in_array($i->status,['issued','partially_paid','paid'],true);
$recorded = (int)$i->recorded_pence;
$balance = $validIssued ? max(0,(int)$i->total_pence-$recorded) : null;
@endphp
<tr><td>#{{ $i->id }}<div class="table-sub">{{ str_replace('_',' ', $i->invoice_type) }}</div></td><td>#{{ $i->job_id }} — {{ $i->repair_name }}</td><td>{{ ucwords(str_replace('_',' ',$i->status)) }}</td><td>£{{ number_format(($validIssued ? $i->total_pence : $i->subtotal_pence)/100,2) }}<div class="table-sub">{{ $validIssued ? 'Issued total' : 'Provisional only' }}</div></td><td>£{{ number_format($recorded/100,2) }} @if($recorded > 0 && !$validIssued)<div class="table-sub" style="color:#a53333">Review: payment on non-issued record</div>@endif</td><td>{{ $balance === null ? 'Not payable' : '£'.number_format($balance/100,2) }}</td><td><a href="{{ route('ra.trade.finance.ledger.show',$i->id) }}">Inspect</a></td></tr>
@empty<tr><td colspan="7">No invoice records for this filter.</td></tr>@endforelse
</tbody></table></div>{{ $invoices->links() }}</div>
@endsection
