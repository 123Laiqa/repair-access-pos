@extends('ra.layout')
@section('title', 'Page photos')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'photos'])
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif

<div class="card">
<h2>Page photos</h2>
<p class="ra-muted">Add up to {{ $max }} photos to each product and repair model. They show on its website page and tell Google what the page is about.
Use your own photos: product shots, or the device you repair. Don't use photos that show a customer's face or personal details.</p>
<form method="GET" action="{{ route('ra.seo.photos') }}" class="ra-actions">
<label>Show <select name="kind"><option value="product" @selected($kind === 'product')>Products</option><option value="model" @selected($kind === 'model')>Repair models</option></select></label>
<label>Search <input type="search" name="q" value="{{ $q }}" maxlength="80"></label>
<button class="btn">Show</button>
</form>
</div>

@forelse($rows as $r)
<div class="card">
<h3>{{ $r->name }}@if(!empty($r->sku)) <span class="ra-muted">· {{ $r->sku }}</span>@endif</h3>
@php($list = $photos->get($r->id, collect()))
@if($list->isNotEmpty())
<div style="display:flex;gap:8px;flex-wrap:wrap">
@foreach($list as $p)
<figure style="margin:0"><img src="{{ url('/website-media/'.$p->path) }}" alt="{{ $p->alt ?: $r->name }}" style="height:96px;border-radius:8px;border:1px solid #e5e7eb">
<form method="POST" action="{{ route('ra.seo.photos.remove', $p->id) }}">@csrf<button class="btn" aria-label="Remove photo of {{ $r->name }}">Remove</button></form></figure>
@endforeach
</div>
@endif
@if($list->count() < $max)
<form method="POST" action="{{ route('ra.seo.photos.add') }}" enctype="multipart/form-data" class="ra-actions">@csrf
<input type="hidden" name="subject" value="{{ $kind }}"><input type="hidden" name="subject_id" value="{{ $r->id }}">
<label>Photo <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label>
<label>Short description (optional) <input name="alt" maxlength="160" placeholder="e.g. {{ $r->name }} front"></label>
<button class="btn btn-primary">Add photo</button>
</form>
@endif
</div>
@empty
<div class="card"><p>Nothing matches. {{ $kind === 'product' ? 'Only active products published on the website are listed.' : 'Only active repair models are listed.' }}</p></div>
@endforelse
{{ $rows->links() }}
@endsection
