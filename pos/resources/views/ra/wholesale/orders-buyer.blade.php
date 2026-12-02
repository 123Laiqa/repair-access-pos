@extends('ra.layout')
@section('title','Wholesale Order Requests')
@section('content')
<div style="max-width:1100px;margin:auto">
<div class="eyebrow">W28 / WHOLESALE MARKETPLACE</div><h1>Wholesale Order Requests</h1>
<p style="color:#64748b">Send a <b>non-binding enquiry</b> to another approved supplier. No checkout, payment, VAT invoice, stock reservation, stock deduction or shipment occurs. Supplier pricing and quantities are unverified.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $e)<li>{{$e}}</li>@endforeach</ul></div>@endif
<section class="card" style="margin:18px 0"><h2>New order enquiry</h2>
@if($products->isEmpty())<p>No approved listings from other suppliers available. To test requests, an approved product from a <b>different shop</b> is required.</p>@else
<form method="POST" action="{{route('ra.wholesale.orders.store')}}">@csrf
<input type="hidden" name="request_key" value="{{\Illuminate\Support\Str::random(40)}}">
<div class="form-grid">
<label>Approved listing<select name="product_id" required><option value="">Select a product</option>@foreach($products as $p)<option value="{{$p->id}}" @selected(old('product_id')==$p->id)>{{$p->name}} ({{$p->sku}}) · {{$p->supplier_name}} · £{{number_format((float)$p->unit_price,2)}} · MOQ {{$p->min_order_quantity}} · Reported {{$p->available_quantity}}</option>@endforeach</select></label>
<label>Quantity<input type="number" name="quantity" min="1" max="100000" required value="{{old('quantity',1)}}"></label>
</div><label style="display:block;margin:14px 0">Message for supplier<textarea name="buyer_note" maxlength="1000" rows="3" placeholder="Delivery postcode, preferred timing or questions">{{old('buyer_note')}}</textarea></label>
<button class="btn btn-primary" type="submit">Send order enquiry</button>
</form>@endif</section>
<section class="card"><h2>My order enquiries</h2>
@forelse($orders as $o)
<div style="border-top:1px solid #e2e8f0;padding:15px 0"><b>#{{$o->id}} · {{$o->product_name}}</b> ({{$o->sku}}) · <b>{{ucfirst($o->status)}}</b>
<p style="color:#64748b">Supplier: {{$o->supplier_name}} · Quantity {{$o->quantity}} · Indicative total £{{number_format((float)$o->indicative_total,2)}} · {{ $o->created_at }}</p>
@if($o->buyer_note)<p>Request: {{$o->buyer_note}}</p>@endif
@if($o->supplier_note)<p>Supplier response: {{$o->supplier_note}}</p>@endif
@if($o->status==='requested')<form method="POST" action="{{route('ra.wholesale.orders.cancel',$o->id)}}">@csrf<button class="btn" type="submit">Cancel enquiry</button></form>@endif
</div>
@empty<p>No order enquiries yet.</p>@endforelse
{{$orders->links()}}
</section></div>
@endsection
