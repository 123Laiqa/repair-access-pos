@extends('ra.layout')
@section('title','Wholesale Supplier Reviews')
@section('content')
<div style="max-width:1120px;margin:auto">
 <div class="eyebrow">W26 / SUPERADMIN</div><h1>Wholesale Supplier Applications</h1>
 <p style="color:#64748b">Review applications manually. Approval is a recorded eligibility decision only; no seller shopfront, product listing or payment is activated.</p>
 @if(session('success'))<div class="notice success">{{ session('success') }}</div>@endif
 @if(session('error'))<div class="notice error">{{ session('error') }}</div>@endif
 @forelse($apps as $app)
 <section class="card" style="margin:16px 0">
 <h2 style="font-size:18px">#{{ $app->id }} · {{ $app->business_name }}</h2>
 <p>Shop: {{ $app->shop_name ?? 'Unknown' }} · Status: <b>{{ ucfirst($app->status) }}</b></p>
 <p>Registration: {{ $app->business_registration ?: 'Not supplied' }} · Contact: {{ $app->contact_email }}</p>
 <p>Products: {{ $app->products_offered }}</p>
 @if($app->status==='pending')
 <form method="POST" action="{{ route('ra.wholesale.admin.decide',$app->id) }}">@csrf
 <label>Decision note (required) <textarea name="review_note" required maxlength="1000" rows="2"></textarea></label>
 <div style="display:flex;gap:10px;margin-top:12px;flex-wrap:wrap">
 <button class="btn btn-primary" name="decision" value="approved" type="submit">Approve application</button>
 <button class="btn" name="decision" value="rejected" type="submit">Reject application</button>
 </div></form>
 @elseif($app->review_note)<p>Review note: {{ $app->review_note }}</p>@endif
 </section>
 @empty
 <section class="card" style="margin-top:20px">No supplier applications yet.</section>
 @endforelse
 {{ $apps->links() }}
</div>
@endsection
