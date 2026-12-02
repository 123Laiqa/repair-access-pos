@extends('ra.layout')
@section('title','Wholesale Intake Draft Oversight')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W34 / SUPERADMIN</div><h1>Wholesale Intake Draft Oversight</h1><p style="color:#64748b">Read-only; buyer intake drafts are not warehouse goods receipt records and do not increase inventory, serial/IMEI counts, or accounting balances.</p>
@forelse($rows as $o)@if($o->draft_id)<section class="card" style="margin:15px 0"><h2>Draft #{{$o->draft_id}} · {{$o->product_name}}</h2><p>Buyer: {{$o->buyer_name}} · Supplier: {{$o->supplier_name}} · Order enquiry #{{$o->id}} · Quantity {{$o->draft_quantity}} · SKU {{$o->supplier_sku}}</p><p>Note: {{$o->intake_note}}</p></section>@endif @empty<section class="card">No buyer-confirmed enquiries found.</section>@endforelse {{$rows->links()}}</div>
@endsection
