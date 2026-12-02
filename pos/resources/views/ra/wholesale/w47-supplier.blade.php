@extends('ra.layout')
@section('title','Wholesale Reconciliation Visibility')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W47 / READ ONLY</div><h1>Reconciliation Case Visibility</h1><p style="color:#64748b">Administrative evidence status, not a paid/settled transaction. External references are unverified. No financial entry, invoice, payout or VAT movement occurs.</p>
@forelse($rows as $o)<section class="card" style="margin:14px 0"><h2>Enquiry #{{$o->order_id}} · {{$o->product_name}}</h2><p>Buyer {{$o->buyer_name}} · Supplier {{$o->supplier_name}}</p><p>Case #{{$o->case_id}} · <b>{{str_replace('_',' ',$o->case_status)}}</b></p><p>Indicative base £{{$o->indicative_base}} · Proposed fee £{{$o->indicative_fee}}</p>@if($o->external_reference)<p>Unverified external reference: {{$o->external_reference}}</p>@endif<p>Case status is administrative only; not proof of payment or settlement.</p></section>@empty<section class="card">No reconciliation case visible for your shop.</section>@endforelse {{$rows->links()}}</div>
@endsection
