@extends('ra.layout')
@section('title','Wholesale Disputes')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W33 / BUYER</div><h1>Wholesale Returns & Disputes</h1><p style="color:#64748b">Manual dispute requests for received wholesale handovers. No refund, credit note, physical return label or stock update is generated.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif @if(session('error'))<div class="notice error">{{session('error')}}</div>@endif @if($errors->any())<div class="notice error">{{$errors->first()}}</div>@endif
@forelse($rows as $o)<section class="card" style="margin:15px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2><p>Supplier: {{$o->supplier_name}} · Quantity: {{$o->quantity}} · Handover: <b>{{ucfirst($o->handoff_status ?? 'Not started')}}</b></p>
@if($o->dispute_id)<p><b>Dispute status:</b> {{str_replace('_',' ',ucfirst($o->dispute_status))}} · Reason: {{$o->reason}}</p><p>Buyer: {{$o->buyer_note}}</p>@if($o->supplier_note)<p>Supplier: {{$o->supplier_note}}</p>@endif @if($o->admin_note)<p>Admin: {{$o->admin_note}}</p>@endif
@elseif($o->handoff_status==='received')<form method="POST" action="{{route('ra.wholesale.disputes.open',$o->id)}}">@csrf<label>Reason<select name="reason" required><option value="damaged">Damaged</option><option value="incorrect_item">Incorrect item</option><option value="not_as_described">Not as described</option><option value="missing_parts">Missing parts</option><option value="other">Other</option></select></label><label>Explain the issue<textarea name="buyer_note" rows="3" maxlength="2000" minlength="8" required></textarea></label><button class="btn btn-primary">Open manual dispute</button></form>
@else<p>Available only after buyer-confirmed received handover.</p>@endif</section>@empty<section class="card">No accepted wholesale enquiries found.</section>@endforelse {{$rows->links()}}</div>
@endsection
