@extends('ra.layout')
@section('title','Wholesale Supplier Handover')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W32 / SUPPLIER PORTAL</div><h1>Wholesale Handover Updates</h1>
<p style="color:#64748b">Manual supplier-reported preparation and dispatch notes for accepted enquiries only. This is not a shipping integration or legal confirmation of fulfilment. No invoice, payment, stock hold or deduction occurs.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@if($errors->any())<div class="notice error">{{$errors->first()}}</div>@endif
@forelse($orders as $o)<section class="card" style="margin:15px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2>
<p>Buyer: {{$o->buyer_name}} · Qty: {{$o->quantity}} · Enquiry: Accepted · Handover: <b>{{ucfirst($o->handoff_status ?? 'Not started')}}</b></p>
@if($o->carrier)<p>Carrier (supplier reported): {{$o->carrier}} · Reference: {{$o->tracking_reference}}</p>@endif
@if($o->supplier_note)<p>Supplier note: {{$o->supplier_note}}</p>@endif
@if(!$o->handoff_status || $o->handoff_status==='preparing')
<form method="POST" action="{{route('ra.wholesale.handoffs.update',$o->id)}}">@csrf
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
<label>Carrier (required for dispatch)<input name="carrier" maxlength="100" placeholder="Carrier name"></label>
<label>Tracking / dispatch reference<input name="tracking_reference" maxlength="150" placeholder="Reference from carrier"></label>
</div><label>Supplier note (required)<textarea name="supplier_note" rows="2" maxlength="1000" required></textarea></label>
<div style="display:flex;gap:10px;margin-top:12px;flex-wrap:wrap"><button class="btn" name="action" value="preparing">Record preparing</button><button class="btn btn-primary" name="action" value="dispatched">Report dispatched</button></div></form>
@endif</section>@empty<section class="card">No accepted enquiries available for supplier handover.</section>@endforelse
{{$orders->links()}}</div>
@endsection
