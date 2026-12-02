@extends('ra.layout')
@section('title','Wholesale Payment Terms Discussion')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W45 / BUYER</div><h1>Wholesale Payment Terms Discussion</h1><p style="color:#64748b">Supplier proposals for accepted enquiries. Acknowledgement only means you have seen the proposed terms; no order, VAT invoice, payment, credit agreement or liability is created.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif @if(session('error'))<div class="notice error">{{session('error')}}</div>@endif @if($errors->any())<div class="notice error">{{implode(' ', $errors->all())}}</div>@endif
@forelse($orders as $o)<section class="card" style="margin:14px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2><p>Supplier: {{$o->supplier_name}} · Qty {{$o->quantity}} · Indicative £{{number_format((float)$o->indicative_total,2)}} · Status: <b>{{$o->terms_status ?? 'Awaiting supplier proposal'}}</b></p>
@if($o->proposal_id)<p>Proposed method: {{str_replace('_',' ',$o->payment_method)}} · Proposed timing: {{str_replace('_',' ',$o->payment_timing)}}</p><p>{{$o->supplier_note}}</p>
@if($o->terms_status==='proposed')<form method="POST" action="{{route('ra.wholesale.terms.ack',$o->id)}}">@csrf<label>Buyer note<textarea name="buyer_note" rows="3" minlength="5" maxlength="700" required placeholder="Seen for discussion only — confirm details outside this platform"></textarea></label><button class="btn btn-primary" type="submit">Acknowledge viewing proposal</button></form>@else<p>Buyer acknowledgement: {{$o->buyer_note}}</p>@endif @endif</section>
@empty<section class="card">No accepted buyer enquiries yet.</section>@endforelse {{$orders->links()}}</div>
@endsection