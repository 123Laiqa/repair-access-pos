@extends('ra.layout')
@section('title','Supplier Product Listings')
@section('content')
<div style="max-width:1100px;margin:auto">
 <div class="eyebrow">W27 / WHOLESALE SUPPLIER PORTAL</div><h1>Supplier Product Listings</h1>
 <p style="color:#64748b">Submit product information for manual review. Listings are not live until approved. Quantities are <b>self-reported only</b>; no warehouse reservation, checkout, shipping or payment is connected.</p>
 @if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
 @if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
 @if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $e)<li>{{$e}}</li>@endforeach</ul></div>@endif
 <section class="card" style="margin:18px 0"><h2>Add product for approval</h2>
 <form method="POST" action="{{route('ra.wholesale.catalogue.store')}}">@csrf
 <div class="form-grid">
  <label>SKU <input name="sku" required maxlength="70" value="{{old('sku')}}" placeholder="PART-1001"></label>
  <label>Product title <input name="name" required maxlength="180" value="{{old('name')}}"></label>
  <label>Category <select name="category" required><option value="parts" @selected(old('category')==='parts')>Parts</option><option value="accessories" @selected(old('category')==='accessories')>Accessories</option></select></label>
  <label>Unit price (£), reference only <input type="number" step="0.01" min="0.01" max="999999.99" name="unit_price" required value="{{old('unit_price')}}"></label>
  <label>Minimum order quantity <input type="number" min="1" max="100000" name="min_order_quantity" required value="{{old('min_order_quantity',1)}}"></label>
  <label>Available quantity (self-reported) <input type="number" min="0" max="1000000" name="available_quantity" required value="{{old('available_quantity',0)}}"></label>
  <label>Lead time in days <input type="number" min="0" max="365" name="lead_time_days" required value="{{old('lead_time_days',2)}}"></label>
 </div>
 <label style="display:block;margin:12px 0">Description <textarea name="description" rows="3" maxlength="2000">{{old('description')}}</textarea></label>
 <button type="submit" class="btn btn-primary">Submit listing for review</button>
 </form></section>
 <section class="card"><h2>My submitted listings</h2>
 @forelse($products as $p)
 <div style="border-top:1px solid #e2e8f0;padding:14px 0"><b>{{ $p->name }}</b> ({{ $p->sku }}) · {{ucfirst($p->status)}}<div style="color:#64748b">{{ucfirst($p->category)}} · £{{number_format((float)$p->unit_price,2)}} · MOQ {{ $p->min_order_quantity }} · Reported qty {{ $p->available_quantity }}</div>@if($p->review_note)<p>Review: {{$p->review_note}}</p>@endif</div>
 @empty <p>No listings submitted.</p> @endforelse
 {{ $products->links() }}
 </section>
</div>
@endsection
