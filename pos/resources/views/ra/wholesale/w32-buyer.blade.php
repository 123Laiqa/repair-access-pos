@extends('ra.layout')
@section('title','Wholesale Buyer Handover')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W32 / BUYER</div><h1>Wholesale Handover Tracking</h1>
<p style="color:#64748b">Supplier-reported progress on accepted enquiries. Tracking references are not independently verified. Buyer receipt confirmation is not a warehouse goods receipt or stock posting.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@forelse($orders as $o)<section class="card" style="margin:15px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2><p>Supplier: {{$o->supplier_name}} · Qty {{$o->quantity}} · Handover: <b>{{ucfirst($o->handoff_status ?? 'Not started')}}</b></p>
@if($o->carrier)<p>Supplier-reported carrier: {{$o->carrier}} · Reference: {{$o->tracking_reference}}</p>@endif
@if($o->supplier_note)<p>Supplier note: {{$o->supplier_note}}</p>@endif
@if($o->handoff_status==='dispatched')<form action="{{route('ra.wholesale.handoffs.confirm',$o->id)}}" method="POST">@csrf<button class="btn btn-primary">Confirm physical receipt</button></form>@endif
@if($o->handoff_status==='received')<p>Receipt confirmed by buyer. This does not update stock or finance.</p>@endif
</section>@empty<section class="card">No accepted wholesale enquiries to track.</section>@endforelse
{{$orders->links()}}</div>
@endsection
