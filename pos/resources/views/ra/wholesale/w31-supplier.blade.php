@extends('ra.layout')
@section('title','Wholesale Tier Pricing')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W31 / SUPPLIER PORTAL</div><h1>Wholesale Quantity Pricing</h1>
<p style="color:#64748b">Submit indicative volume discounts for manual Superadmin approval. No base price, VAT, checkout, stock or existing enquiries are changed.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
<section class="card"><h2>Submit a quantity-based discount</h2>
@if($products->isEmpty())<p>No approved supplier products available. Publish an approved listing first.</p>@else
<form method="POST" action="{{route('ra.wholesale.tiers.submit')}}">@csrf
<label>Approved product<select name="product_id" required><option value="">Select product</option>@foreach($products as $p)<option value="{{$p->id}}" @selected(old('product_id')==$p->id)>{{$p->name}} ({{$p->sku}}) · Base £{{number_format($p->unit_price,2)}} · MOQ {{$p->min_order_quantity}}</option>@endforeach</select></label>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px;margin-top:12px"><label>Discount starts at quantity<input type="number" name="min_quantity" min="2" max="100000" required value="{{old('min_quantity',5)}}"></label><label>Discounted price per unit (£)<input type="number" name="unit_price" step="0.01" min="0.01" required value="{{old('unit_price')}}"></label></div>
@error('product_id')<p style="color:#b91c1c">{{$message}}</p>@enderror @error('min_quantity')<p style="color:#b91c1c">{{$message}}</p>@enderror @error('unit_price')<p style="color:#b91c1c">{{$message}}</p>@enderror
<button class="btn btn-primary" style="margin-top:14px">Submit for review</button></form>@endif</section>
<section class="card" style="margin-top:16px"><h2>My submitted pricing tiers</h2>@forelse($tiers as $t)<p><b>{{$t->product_name}} ({{$t->sku}})</b> · From {{$t->min_quantity}} units · £{{number_format($t->unit_price,2)}}/unit · {{ucfirst($t->status)}} @if($t->review_note) · Note: {{$t->review_note}} @endif</p>@empty<p>No pricing tiers submitted.</p>@endforelse {{$tiers->links()}}</section></div>
@endsection
