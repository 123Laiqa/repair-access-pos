@extends('ra.layout')
@section('title','Trade Invoice Drafts')
@section('topbar','Trade finance · Drafts')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T17 / PHASE 4B</div><h1>Internal invoice drafts</h1><p class="sub">Internal review only. No official invoice number, VAT document, payment request or sending.</p></div><a class="btn light" href="{{ route('ra.trade.finance.preview') }}">Invoice previews</a></div>
<div class="card"><h2>Provider-to-shop invoice records</h2><div class="table-wrap"><table><thead><tr><th>Draft</th><th>Job</th><th>Status</th><th>Subtotal before unconfigured VAT</th><th>Action</th></tr></thead><tbody>
@forelse($drafts as $d)<tr><td>#{{ $d->id }}</td><td>#{{ $d->job_id }} — {{ $d->repair_name }}</td><td>{{ ucfirst($d->status) }}</td><td>£{{ number_format($d->subtotal_pence / 100,2) }}</td><td><a href="{{ route('ra.trade.finance.drafts.show',$d->id) }}">Review</a></td></tr>
@empty<tr><td colspan="5">No invoice records yet. Open an eligible completed job from invoice previews to create an internal draft.</td></tr>@endforelse
</tbody></table></div>{{ $drafts->links() }}</div>
@endsection
