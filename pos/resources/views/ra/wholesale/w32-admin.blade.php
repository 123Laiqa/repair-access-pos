@extends('ra.layout')
@section('title','Wholesale Handover Oversight')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W32 / SUPERADMIN</div><h1>Wholesale Handover Oversight</h1>
<p style="color:#64748b">Read-only visibility of supplier-reported handovers for accepted enquiries. No shipment validation, accounting entries, stock movements or payments performed.</p>
@forelse($orders as $o)<section class="card" style="margin:15px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2>
<p>Buyer: {{$o->buyer_name}} · Supplier: {{$o->supplier_name}} · Qty {{$o->quantity}} · Handover: <b>{{ucfirst($o->handoff_status ?? 'Not started')}}</b></p>
@if($o->carrier)<p>Reported carrier: {{$o->carrier}} · Reference: {{$o->tracking_reference}}</p>@endif
@if($o->supplier_note)<p>Supplier note: {{$o->supplier_note}}</p>@endif
</section>@empty<section class="card">No accepted wholesale enquiries to oversee.</section>@endforelse
{{$orders->links()}}</div>
@endsection
