@extends('ra.layout')
@section('title','Supplier Catalogue Stock Updates')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W42 / WHOLESALE SUPPLIER</div><h1>Supplier Stock Updates</h1>
<p style="color:#64748b">Update quantities <b>reported for buyer catalogue visibility only</b>. This is not a POS warehouse balance, reservation, stock receipt or dispatch. Do not use it as proof of physical availability.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@if($errors->any())<div class="notice error">{{$errors->first()}}</div>@endif
<h2>Approved products</h2>
@forelse($products as $p)<section class="card" style="margin:14px 0"><h3>{{$p->name}}</h3><p>SKU {{$p->sku}} · Current reported qty <b>{{$p->available_quantity}}</b> · MOQ {{$p->min_order_quantity}}</p>
<form method="POST" action="{{route('ra.wholesale.stock.update',$p->id)}}">@csrf
<input type="hidden" name="expected_quantity" value="{{$p->available_quantity}}">
<div class="form-grid"><label>New reported quantity<input type="number" name="available_quantity" min="0" max="1000000" required value="{{$p->available_quantity}}"></label><label>Reason for update<input type="text" name="reason" minlength="8" maxlength="300" required placeholder="Supplier count checked on site"></label></div>
<button class="btn btn-primary" type="submit">Save reported quantity</button></form></section>
@empty<section class="card">No approved supplier listings. Get catalogue approval first.</section>@endforelse
{{$products->links()}}
<h2>Recent quantity changes</h2><section class="card">@forelse($history as $a)<div style="padding:10px;border-bottom:1px solid #e2e8f0"><b>{{$a->sku}}</b> · {{$a->previous_quantity}} → {{$a->new_quantity}} · {{$a->created_at}}<p>{{$a->reason}}</p></div>@empty<p>No changes yet.</p>@endforelse</section></div>
@endsection
