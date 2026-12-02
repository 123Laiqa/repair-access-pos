@extends('ra.layout')
@section('content')
<div style="max-width:1040px;margin:0 auto;padding:24px">
 <p style="color:#2279ee;font-size:12px;font-weight:700;letter-spacing:1px">W52 / BUYER</p>
 <h1>Goods Receipt Readiness</h1>
 <p>This page performs read-only checks on linked inspections and native purchase order receipt quantities. It does NOT receive goods, adjust stock, create VAT records, or initiate payment.</p>
 @forelse($rows as $row)
 <section style="background:white;border:1px solid #dbe7f4;border-radius:16px;padding:22px;margin-top:16px">
  <h3>{{ $row->po_reference }} · {{ $row->product_name }}</h3>
  <p>Branch: {{ $row->branch_name }} · SKU {{ $row->sku }} · Inspection #{{ $row->inspection_id }} · Link #{{ $row->link_id }}</p>
  <p>Ordered <strong>{{ $row->ordered_qty }}</strong> · Already received <strong>{{ $row->received_qty }}</strong> · Remaining <strong>{{ $row->remaining_qty }}</strong></p>
  <p>Serialized: <strong>{{ $row->serialized ? 'Yes (unique serial/IMEI required per unit)' : 'No' }}</strong></p>
  <p style="font-weight:700;color:{{ $row->eligible ? '#166534' : '#9a3412' }}">{{ $row->eligible ? 'Readiness: eligible for separate manual verification' : 'Readiness: review required' }}</p>
  <p>{{ $row->reason }}</p>
  @if($row->eligible)
  <p><a href="{{ route('ra.grn.show',$row->po_id) }}" style="color:#1767cf;font-weight:700">Open native Goods Receiving — stock will change ONLY if you separately confirm receipt</a></p>
  @endif
 </section>
 @empty
 <p style="background:white;border-radius:14px;padding:20px">No linked inspections found. Complete the W49 PO-line handoff first.</p>
 @endforelse
 <p style="margin-top:20px"><strong>Safety:</strong> Never record a receipt unless goods have physically arrived, branch and product were independently checked, and any IMEI/serial details are authentic. Do not use QA dummy products to post real stock.</p>
</div>
@endsection
