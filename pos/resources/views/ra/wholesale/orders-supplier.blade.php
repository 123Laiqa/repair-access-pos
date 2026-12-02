@extends('ra.layout')
@section('title','Wholesale Supplier Order Requests')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W28 / SUPPLIER PORTAL</div><h1>Incoming Wholesale Enquiries</h1>
<p style="color:#64748b">Accept/reject a request to communicate intent only. Acceptance does not create a sale, a shipping obligation, payment, stock hold or VAT invoice. Confirm stock, pricing and fulfilment separately outside this pilot.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@if($errors->any())<div class="notice error">{{$errors->first()}}</div>@endif
@forelse($orders as $o)<section class="card" style="margin:15px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2>
<p>Buyer: {{$o->buyer_name}} · Status: <b>{{ucfirst($o->status)}}</b></p>
<p>SKU {{$o->sku}} · Quantity {{$o->quantity}} · Indicative total £{{number_format((float)$o->indicative_total,2)}}</p>
@if($o->buyer_note)<p>Buyer: {{$o->buyer_note}}</p>@endif
@if($o->supplier_note)<p>Supplier note: {{$o->supplier_note}}</p>@endif
@if($o->status==='requested')<form method="POST" action="{{route('ra.wholesale.orders.decide',$o->id)}}">@csrf
<label>Decision note (required)<textarea name="supplier_note" rows="2" maxlength="1000" required></textarea></label>
<div style="display:flex;gap:10px;margin-top:12px"><button class="btn btn-primary" name="decision" value="accepted">Accept enquiry</button><button class="btn" name="decision" value="rejected">Reject enquiry</button></div></form>@endif
</section>@empty<section class="card">No incoming wholesale enquiries.</section>@endforelse
{{$orders->links()}}
</div>
@endsection
