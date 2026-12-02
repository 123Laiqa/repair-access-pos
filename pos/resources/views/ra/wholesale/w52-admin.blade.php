@extends('ra.layout')
@section('content')
<div style="max-width:1040px;margin:0 auto;padding:24px">
 <p style="color:#2279ee;font-size:12px;font-weight:700;letter-spacing:1px">W52 / SUPERADMIN</p>
 <h1>Goods Receipt Readiness Oversight</h1>
 <p>Read-only overview of already-linked wholesale inspection lines. This is NOT a goods receipt or evidence of physical delivery.</p>
 @forelse($rows as $row)
 <section style="background:white;border:1px solid #dbe7f4;border-radius:16px;padding:22px;margin-top:16px">
 <h3>{{ $row->po_reference }} · {{ $row->sku }}</h3>
 <p>Buyer shop #{{ $row->buyer_shop_id }} · Branch #{{ $row->ra_branch_id }} · Inspection #{{ $row->inspection_id }} · Link #{{ $row->link_id }}</p>
 <p>Ordered {{ $row->ordered_qty }} · Received {{ $row->received_qty }} · Remaining {{ $row->remaining_qty }}</p>
 <p><strong>{{ $row->eligible ? 'Manual readiness checks passed' : 'Review required' }}</strong> — {{ $row->reason }}</p>
 </section>
 @empty
 <p style="background:white;padding:20px;border-radius:14px">No inspection-to-PO links available.</p>
 @endforelse
 <p>Superadmin cannot post receipts from this page. Native Goods Receiving remains shop/branch-authorized.</p>
</div>
@endsection
