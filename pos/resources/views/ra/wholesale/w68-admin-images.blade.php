@extends('ra.layout')
@section('title','Wholesale Image Moderation')
@section('content')
<div style="max-width:1120px;margin:auto"><div class="eyebrow">W68 / SUPERADMIN</div><h1>Wholesale product image reviews</h1>
<p>Only manually approved photos can appear on buyer product pages. Supplier/catalogue status restrictions remain enforced.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@forelse($images as $i)<section class="card" style="margin:14px 0;padding:20px;display:flex;flex-wrap:wrap;gap:20px;align-items:start">
<img src="{{route('ra.wholesale.images.file',$i->id)}}" alt="Submitted image for {{ $i->product_name }}" style="width:160px;height:150px;object-fit:contain;border:1px solid #dbeafe;border-radius:10px">
<div style="flex:1;min-width:280px"><strong>{{ $i->product_name }}</strong> · {{ $i->sku }}<p style="color:#64748b">Supplier: {{ $i->supplier_name }} · Product: {{ $i->product_status }} · Photo: {{ $i->status }} · {{ $i->created_at }}</p>
@if($i->status==='pending')<form method="POST" action="{{route('ra.wholesale.images.decide',$i->id)}}">@csrf
<label>Review note (required) <input name="note" required minlength="5" maxlength="800" placeholder="Approved: clear product photo" style="width:100%"></label>
<div style="display:flex;gap:9px;margin-top:10px"><button class="btn" name="decision" value="approved" type="submit">Approve image</button><button class="btn" name="decision" value="rejected" type="submit">Reject image</button></div></form>
@else<p>Review: {{ $i->review_note ?: '—' }}</p>@endif</div>
</section>@empty<section class="card">No image submissions yet.</section>@endforelse
{{ $images->links() }}
</div>
@endsection
