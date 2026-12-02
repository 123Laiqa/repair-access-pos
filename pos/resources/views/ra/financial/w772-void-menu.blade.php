@extends('ra.layout')
@section('title', 'Clean Sale VOID Reviews')
@section('topbar', 'Clean Sale VOID Reviews')
@section('content')
<div class="pagehead"><div>
    <div class="eyebrow">W77.2 / POS FINANCE / OWNER ONLY / READ-ONLY</div>
    <h1>Clean Sale VOID Reviews</h1>
    <p class="sub">Select an eligible shop sale to inspect. Latest 50 sales from your active branches. No financial action occurs on this page.</p>
</div><a class="btn light" href="{{ route('ra.financial') }}">Back to Financial</a></div>
<div class="notice" style="background:#fff6dc;color:#654700;border-color:#f0dfac">This list is a review shortcut, not an authorization to VOID or refund. Production VOID submission remains disabled.</div>
<div class="card"><h2>Recent shop sales</h2>
@if($sales->isEmpty())
    <p class="muted">No sales found in your active shop branches.</p>
@else
<div class="table-wrap"><table><thead><tr><th>Sale</th><th>Branch</th><th>Status</th><th>Sale total</th><th>Date</th><th>Action</th></tr></thead><tbody>
@foreach($sales as $sale)
<tr><td>#{{ $sale->id }}</td><td>#{{ $sale->ra_branch_id }}</td><td>{{ $sale->status }}</td><td>£{{ number_format(((int)$sale->total_pence)/100,2) }}</td><td>{{ $sale->created_at ?? '—' }}</td>
<td><a class="btn small light" href="{{ route('ra.financial.clean-void', $sale->id) }}">Review eligibility</a></td></tr>
@endforeach
</tbody></table></div>
@endif
</div>
@endsection
