@extends('ra.layout')
@section('title','Wholesale Intake Drafts')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W34 / BUYER</div><h1>Wholesale Stock Intake Drafts</h1><p style="color:#64748b">Prepare a nonposting note for items marked Received. This does not create a Purchase Order, Goods Receipt, stock, serial/IMEI or VAT record. Independent warehouse verification and existing controlled GRN are still required.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif @if(session('error'))<div class="notice error">{{session('error')}}</div>@endif @if($errors->any())<div class="notice error">{{$errors->first()}}</div>@endif
@forelse($rows as $o)<section class="card" style="margin:15px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2><p>Supplier: {{$o->supplier_name}} · SKU {{$o->sku}} · Quantity {{$o->quantity}}</p>
@if($o->draft_id)<p><b>Draft #{{$o->draft_id}} · {{$o->draft_status}}</b></p><p>Intake note: {{$o->intake_note}}</p><p>Draft is not an inventory receipt.</p>
@else<form action="{{route('ra.wholesale.intake.store',$o->id)}}" method="POST">@csrf<label>Goods inspection / handoff notes<textarea name="intake_note" rows="3" minlength="8" maxlength="1000" required placeholder="Record what to verify before a separate stock intake"></textarea></label><button class="btn btn-primary">Create nonposting intake draft</button></form>@endif</section>@empty<section class="card">No buyer-confirmed wholesale received enquiries found.</section>@endforelse {{$rows->links()}}</div>
@endsection
