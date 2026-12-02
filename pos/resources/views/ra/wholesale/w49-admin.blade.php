@extends('ra.layout')
@section('title','Wholesale GRN Handoff Oversight')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W49 / SUPERADMIN</div><h1>Wholesale Purchase Order Handoff Oversight</h1><p style="color:#64748b">Read-only map from buyer inspection to submitted shop PO line. Links are preparation only; not a warehouse GRN, stock posting, tax record or paid purchase.</p>
@forelse($rows as $i)<section class="card" style="margin:14px 0"><h2>Inspection #{{$i->inspection_id}} · Enquiry #{{$i->order_request_id}}</h2><p>Buyer shop #{{$i->buyer_shop_id}} · Supplier {{$i->wholesale_supplier}} · SKU {{$i->supplier_sku}} · Qty {{$i->counted_quantity}}</p><p><b>PO {{$i->po_reference}} · Line #{{$i->po_line_id}}</b> · linked for manual GRN</p></section>@empty<section class="card">No buyer-to-PO line links yet.</section>@endforelse
<h2>Recent audit</h2>@forelse($events as $e)<section class="card" style="margin:9px 0">Link #{{$e->link_id}} · {{$e->action}} · User #{{$e->user_id}} · {{$e->created_at}}<p>{{$e->note}}</p></section>@empty<p>No events yet.</p>@endforelse</div>
@endsection
