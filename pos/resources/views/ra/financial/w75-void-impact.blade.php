@extends('ra.layout')
@section('title', 'W75 Sale VOID Impact Review')
@section('topbar', 'VOID impact review')
@section('content')
<div class="pagehead"><div>
  <div class="eyebrow">W75 / POS FINANCE / OWNER ONLY / READ-ONLY</div>
  <h1>Sale #{{ $sale->id }} — VOID Impact Review</h1>
  <p class="sub">Shop #{{ $sale->ra_shop_id }} · Branch #{{ $sale->ra_branch_id }} · Sale status: {{ $sale->status }} · £{{ number_format($sale->total_pence / 100, 2) }}</p>
</div><a class="btn light" href="{{ route('ra.financial.void-readiness') }}">Back to VOID requests</a></div>
<div class="notice" style="background:#fff6dc;color:#654700;border-color:#f0dfac">
  <strong>Not an approval or reversal.</strong> This page does not refund money, change inventory, free IMEIs, alter sale status, change VAT or issue credit notes. A diagnostic screen is not authorization to reverse a live transaction.
</div>
<div class="card"><h3>Return / refund conflict detail</h3><p>Read-only status, amounts and credit-note reconciliation before any VOID.</p><a class="btn light" href="{{ route('ra.financial.conflicts', $sale->id) }}">Open W76 financial conflict review</a></div>
<div class="card"><h3>Request and payment</h3>
  <p>VOID request: <strong>{{ $void?->status ?? 'none' }}</strong> @if($void) (#{{ $void->id }}) @endif · Returns: {{ $returnCount }} · Refunds: {{ $refundCount }}</p>
  <p>Recorded payment methods: {{ implode(', ', $paymentMethods) ?: 'none' }} · Total paid (recorded): £{{ number_format($sale->paid_pence / 100,2) }}</p>
  <p>Contains serialized line: {{ $hasSerialized ? 'Yes — linked serial ownership checked' : 'No' }}. No external settlement has been verified.</p>
</div>
<div class="card"><h3>Stock ledger consistency</h3><div class="table-wrap"><table><thead><tr><th>Product</th><th>Sold units</th><th>Sale ledger delta</th><th>Current branch stock</th><th>Prior reversal</th></tr></thead><tbody>
@forelse($stockRows as $row)
<tr><td>#{{ $row['product'] }}</td><td>{{ $row['sold_qty'] }}</td><td>{{ $row['sale_ledger_change'] }}</td><td>{{ $row['current_branch_qty'] ?? 'Missing' }}</td><td>{{ $row['prior_reverse_movement'] ? 'Possible' : 'Not detected' }}</td></tr>
@empty <tr><td colspan="5">No sale lines found.</td></tr> @endforelse
</tbody></table></div></div>
<div class="card"><h3>Cash sessions spanning the sale</h3>
@forelse($cashSessions as $session)<p>#{{ $session->id }} — {{ $session->status }} ({{ $session->opened_at }})</p>
@empty <p>No cash session found spanning the sale.</p> @endforelse</div>
<div class="card"><h3>Mandatory review before any reversal</h3>
<ul>@foreach($warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul>
<p><strong>Status: REVIEW REQUIRED.</strong> W75 intentionally has no reversal button and never silently treats a clean stock ledger as settled or refunded.</p></div>
@endsection
