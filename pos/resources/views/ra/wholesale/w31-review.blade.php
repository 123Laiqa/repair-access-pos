@extends('ra.layout')
@section('title','Wholesale Price Tier Reviews')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W31 / SUPERADMIN</div><h1>Wholesale Pricing Reviews</h1><p style="color:#64748b">Review supplier-reported volume discounts. Approved tiers are informational only. No VAT calculation, checkout, orders or stock reservation.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif @if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@forelse($tiers as $t)<section class="card" style="margin:15px 0"><h2>#{{$t->id}} · {{$t->product_name}}</h2><p>Supplier: {{$t->supplier_shop}} · SKU {{$t->sku}} · Status: <b>{{ucfirst($t->status)}}</b></p><p>Base: £{{number_format($t->base_price,2)}} (MOQ {{$t->base_moq}}) · Tier: <b>{{$t->min_quantity}}+ units at £{{number_format($t->unit_price,2)}}/unit</b></p>
@if($t->status==='pending')<form method="POST" action="{{route('ra.wholesale.tiers.decide',$t->id)}}">@csrf<label>Review note (required)<textarea name="review_note" maxlength="1000" rows="2" required></textarea></label><div style="display:flex;gap:10px;margin-top:12px"><button class="btn btn-primary" name="decision" value="approved">Approve tier</button><button class="btn" name="decision" value="rejected">Reject tier</button></div></form>@elseif($t->review_note)<p>Review note: {{$t->review_note}}</p>@endif</section>@empty<section class="card">No pricing tiers submitted yet.</section>@endforelse {{$tiers->links()}}</div>
@endsection
