@extends('ra.layout')
@section('title','Supplier Feedback')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W43 / SUPPLIER</div><h1>Published Buyer Feedback</h1><p style="color:#64748b">Moderated feedback linked to a buyer-confirmed Received handover, not verified purchases or payments. Only approved reviews are visible here.</p>
@forelse($reviews as $v)<section class="card" style="margin:14px 0"><h2>{{$v->product_name}} · {{$v->rating}} / 5</h2><p>Buyer: {{$v->buyer_name}} · Enquiry #{{$v->order_request_id}}</p><p>{{$v->feedback}}</p></section>@empty<section class="card">No published feedback yet. Pending moderation is not visible.</section>@endforelse {{$reviews->links()}}</div>
@endsection
