@extends('ra.layout')
@section('title','Wholesale Payment Terms Oversight')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W45 / SUPERADMIN</div><h1>Wholesale Payment Terms Oversight</h1><p style="color:#64748b">Read-only audit of nonbinding supplier proposals and buyer acknowledgements. These are NOT VAT invoices, paid orders, credit approvals, receipts, settlements or financial ledger entries.</p>
@forelse($orders as $o)<section class="card" style="margin:14px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2><p>Buyer {{$o->buyer_name}} · Supplier {{$o->supplier_name}} · Qty {{$o->quantity}} · <b>{{$o->terms_status}}</b></p><p>Method: {{str_replace('_',' ',$o->payment_method)}} · Timing: {{str_replace('_',' ',$o->payment_timing)}}</p><p>Supplier note: {{$o->supplier_note}}</p>@if($o->buyer_note)<p>Buyer note: {{$o->buyer_note}}</p>@endif</section>
@empty<section class="card">No proposals recorded yet.</section>@endforelse {{$orders->links()}}</div>
@endsection