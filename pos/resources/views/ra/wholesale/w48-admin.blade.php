@extends('ra.layout')
@section('title','Wholesale Intake Inspection Oversight')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W48 / SUPERADMIN</div><h1>Buyer Inspection Oversight</h1><p style="color:#64748b">Read-only manual buyer inspection observations. Counts are not independently verified warehouse receipts; no POS inventory movement, GRN, IMEI, VAT, payout or accounting entry.</p>
@forelse($rows as $o)<section class="card" style="margin:14px 0"><h2>Inspection #{{$o->inspection_id}} · {{$o->product_name}}</h2><p>Buyer {{$o->buyer_name}} · Supplier {{$o->supplier_name}} · Enquiry #{{$o->order_request_id}} · Draft #{{$o->draft_id}}</p><p><b>{{str_replace('_',' ',ucfirst($o->inspection_status))}}</b> · Expected {{$o->quantity}} · Counted {{$o->counted_quantity}} · {{str_replace('_',' ',$o->condition)}}</p><p>Note: {{$o->inspection_note}}</p></section>@empty<section class="card">No buyer inspection logs yet.</section>@endforelse {{$rows->links()}}
<h2>Recent inspection audit</h2>@forelse($events as $e)<section class="card" style="margin:10px 0">Inspection #{{$e->inspection_id}} · {{$e->event_type}} · User #{{$e->actor_user_id}} · {{$e->created_at}}<p>{{$e->note}}</p></section>@empty<p>No inspection events yet.</p>@endforelse</div>
@endsection
