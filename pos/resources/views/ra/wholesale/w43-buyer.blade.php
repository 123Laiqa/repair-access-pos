@extends('ra.layout')
@section('title','Wholesale Buyer Feedback')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W43 / BUYER</div><h1>Supplier Feedback</h1><p style="color:#64748b">Submit feedback only after supplier-reported handover is marked Received. A Received enquiry is not proof of a paid purchase. Reviews are private until Superadmin approval.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@if($errors->any())<div class="notice error">{{implode(' ', $errors->all())}}</div>@endif
@forelse($orders as $o)<section class="card" style="margin:14px 0"><h2>#{{$o->id}} · {{$o->product_name}}</h2><p>Supplier: {{$o->supplier_name}} · SKU {{$o->sku}} · Handover: Received</p>
@if($o->review_id)<p><b>Your feedback:</b> {{$o->rating}}/5 · Status {{ucfirst($o->status)}}</p><p>{{$o->feedback}}</p>
@else<form method="POST" action="{{route('ra.wholesale.reviews.submit',$o->id)}}">@csrf
<label>Rating<select name="rating" required><option value="">Select</option>@for($i=5;$i>=1;$i--)<option value="{{$i}}" @selected(old('rating')==$i)>{{$i}} / 5</option>@endfor</select></label>
<label>Feedback<textarea name="feedback" rows="3" minlength="15" maxlength="1500" required placeholder="Describe item condition, communication and handover experience">{{old('feedback')}}</textarea></label><button class="btn btn-primary" type="submit">Submit for moderation</button></form>@endif</section>
@empty<section class="card">No Received wholesale enquiries eligible for feedback.</section>@endforelse {{$orders->links()}}</div>
@endsection
