@extends('ra.layout')
@section('title','Wholesale Review Moderation')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W43 / SUPERADMIN</div><h1>Supplier Feedback Moderation</h1><p style="color:#64748b">Moderate feedback tied to buyer-confirmed Received wholesale enquiries. This is not transaction-verified purchase feedback. Avoid publishing personal data, unsupported accusations or spam.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@if($errors->any())<div class="notice error">{{implode(' ', $errors->all())}}</div>@endif
@forelse($reviews as $v)<section class="card" style="margin:14px 0"><h2>#{{$v->order_request_id}} · {{$v->product_name}} · {{$v->rating}} / 5</h2><p>Buyer {{$v->buyer_name}} · Supplier {{$v->supplier_name}} · Status: <b>{{ucfirst($v->status)}}</b></p><p>{{$v->feedback}}</p>
@if($v->status==='pending')<form method="POST" action="{{route('ra.wholesale.reviews.moderate',$v->id)}}">@csrf
<label>Decision<select name="decision" required><option value="approved">Approve for supplier visibility</option><option value="hidden">Hide</option><option value="rejected">Reject</option></select></label>
<label>Internal moderation note<textarea name="moderator_note" rows="2" minlength="8" maxlength="700" required placeholder="Document why this decision was taken"></textarea></label><button type="submit" class="btn btn-primary">Record decision</button></form>
@else<p>Moderation note: {{$v->moderator_note}} · Reviewed by user #{{$v->moderated_by}}</p>@endif</section>
@empty<section class="card">No feedback submitted.</section>@endforelse {{$reviews->links()}}</div>
@endsection
