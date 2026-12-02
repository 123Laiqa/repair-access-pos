@extends('ra.layout')
@section('title','Wholesale Product Reviews')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W27 / SUPERADMIN</div><h1>Wholesale Product Reviews</h1>
<p style="color:#64748b">Approve/reject descriptions and supplier-reported quantity. Approval makes an item visible in the read-only shop-owner catalogue, not available for checkout, reservations, orders or payouts.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@forelse($products as $p)<section class="card" style="margin:15px 0">
<h2 style="font-size:18px">#{{$p->id}} · {{$p->name}} ({{$p->sku}})</h2>
<p>Supplier: {{$p->supplier_shop}} · Status: <b>{{ucfirst($p->status)}}</b></p>
<p>Category: {{$p->category}} · Price: £{{number_format((float)$p->unit_price,2)}} · MOQ: {{$p->min_order_quantity}} · Reported qty: {{$p->available_quantity}} · Lead days: {{$p->lead_time_days}}</p>
<p>{{ $p->description }}</p>
@if($p->status==='pending')<form method="POST" action="{{route('ra.wholesale.catalogue.decide',$p->id)}}">@csrf
<label>Decision note (required) <textarea name="review_note" maxlength="1000" required rows="2"></textarea></label>
<div style="display:flex;gap:10px;margin-top:12px;flex-wrap:wrap"><button class="btn btn-primary" name="decision" value="approved">Approve listing</button><button class="btn" name="decision" value="rejected">Reject listing</button></div></form>
@elseif($p->review_note)<p>Review note: {{$p->review_note}}</p>@endif
</section>@empty<section class="card">No products submitted.</section>@endforelse
{{ $products->links() }}
</div>
@endsection
