@extends('ra.layout')
@section('title','Wholesale Fee Estimates')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W46 / SUPERADMIN</div><h1>Wholesale Fee Estimate Review</h1><p style="color:#64748b">Nonposting internal estimate from an accepted nonbinding enquiry. Reviewed does not mean charged, paid, invoiced, earned or settled. Indicative amounts only. No VAT calculation.</p>
@forelse($orders as $o)<section class="card" style="margin:14px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2><p>Buyer {{$o->buyer_name}} · Supplier {{$o->supplier_name}} · Indicative £{{number_format((float)$o->indicative_total,2)}}</p>
@if($o->fee_id)<p><b>Estimate #{{$o->fee_id}} · {{ucfirst($o->fee_status)}}</b></p><p>Base £{{$o->indicative_base}} · Rate {{number_format($o->rate_basis_points/100,2)}}% · Indicative fee £{{$o->indicative_fee}}</p><p>Internal note: {{$o->note}}</p>
@if($o->fee_status==='draft')<form method="POST" action="{{route('ra.wholesale.fees.decide',$o->fee_id)}}">@csrf <label>Review note (required)<textarea name="note" required minlength="10" maxlength="600" class="form-control" style="width:100%"></textarea></label><button name="decision" value="reviewed" class="btn btn-primary">Mark reviewed (not paid)</button> <button name="decision" value="voided" class="btn">Void estimate</button></form>@endif
@else<form method="POST" action="{{route('ra.wholesale.fees.create',$o->id)}}">@csrf <label>Illustrative fee rate (basis points, 100 = 1%) <input type="number" name="rate_basis_points" min="0" max="2000" required value="250" class="form-control"></label><label>Explanation <textarea name="note" minlength="10" maxlength="600" required class="form-control" style="width:100%"></textarea></label><button class="btn btn-primary">Create fee estimate draft</button></form>@endif
</section>@empty<section class="card">No accepted enquiries currently eligible.</section>@endforelse {{$orders->links()}}
<h2>Recent audit events</h2>@forelse($events as $e)<section class="card" style="margin:10px 0">Estimate #{{$e->fee_estimate_id}} · {{$e->event_type}} · {{$e->from_status??'new'}} → {{$e->to_status}} · User #{{$e->actor_user_id}} · {{$e->created_at}} @if($e->note)<p>{{$e->note}}</p>@endif</section>@empty<p>No audit events.</p>@endforelse
</div>
@endsection
