@extends('ra.layout')
@section('title','Wholesale Supplier Disputes')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W33 / SUPPLIER</div><h1>Supplier Dispute Responses</h1><p style="color:#64748b">Manual response to buyer issues. No inventory, refund, invoice or shipment state changes.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif @if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@forelse($rows as $o)@if($o->dispute_id)<section class="card" style="margin:15px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2><p>Buyer: {{$o->buyer_name}} · Dispute: <b>{{str_replace('_',' ',ucfirst($o->dispute_status))}}</b></p><p>Reason: {{$o->reason}} · {{$o->buyer_note}}</p>@if($o->supplier_note)<p>Your response: {{$o->supplier_note}}</p>@endif @if($o->admin_note)<p>Superadmin: {{$o->admin_note}}</p>@endif
@if($o->dispute_status==='open')<form method="POST" action="{{route('ra.wholesale.disputes.respond',$o->dispute_id)}}">@csrf<label>Supplier response<textarea name="supplier_note" rows="3" minlength="5" maxlength="2000" required></textarea></label><button class="btn btn-primary">Record response</button></form>@endif</section>@endif @empty<section class="card">No accepted enquiries.</section>@endforelse {{$rows->links()}}</div>
@endsection
