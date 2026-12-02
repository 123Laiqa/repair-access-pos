@extends('ra.layout')
@section('title','Wholesale Order Oversight')
@section('content')
<div style="max-width:1150px;margin:auto"><div class="eyebrow">W28 / SUPERADMIN</div><h1>Wholesale Order Oversight</h1>
<p style="color:#64748b">Read-only platform oversight. These are non-binding supplier enquiries, not processed sales, invoiced orders, shipments, financial ledgers or payouts.</p>
<section class="card"><h2>Latest enquiries</h2>
@forelse($orders as $o)<div style="border-top:1px solid #e2e8f0;padding:13px 0"><b>#{{$o->id}} · {{$o->product_name}}</b> · {{ucfirst($o->status)}}<p style="color:#64748b">Buyer: {{$o->buyer_name}} · Supplier: {{$o->supplier_name}} · Qty {{$o->quantity}} · Indicative £{{number_format((float)$o->indicative_total,2)}}</p>
@if($o->supplier_note)<p>Response: {{$o->supplier_note}}</p>@endif</div>
@empty<p>No wholesale enquiries yet.</p>@endforelse
{{$orders->links()}}</section></div>
@endsection
