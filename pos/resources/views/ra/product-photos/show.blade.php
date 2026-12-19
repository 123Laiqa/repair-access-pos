@extends('ra.layout')
@section('title', 'Photos · '.$p->name)
@section('topbar', 'Item photos')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Stock</div><h1>{{ $p->name }}</h1><p class="sub">SKU {{ $p->sku }}@if($p->barcode) · barcode {{ $p->barcode }}@endif. Up to {{ config('ra_image_storage.max_per_product') }} photos.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Add a photo</h2>
<form method="POST" action="{{ route('ra.product-photos.store', $p->id) }}" enctype="multipart/form-data" class="form-grid">@csrf
<input type="hidden" name="camera" value="1">
<label>Take a photo with your phone, or choose one<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment" required></label>
<div><button class="btn" type="submit">Add photo</button></div></form>
<p class="tiny">JPG, PNG or WebP, under {{ round(config('ra_image_storage.max_bytes') / 1048576) }} MB.</p></div>
<div class="card"><h2>Photos ({{ count($photos) }})</h2>
<div style="display:flex;flex-wrap:wrap;gap:12px">
@forelse($photos as $ph)<div style="width:160px"><a href="{{ $ph->url }}" target="_blank" rel="noopener"><img src="{{ $ph->url }}?tr=w-320" alt="{{ $p->name }}" style="width:160px;height:160px;object-fit:cover;border-radius:8px"></a>
<div class="tiny">{{ ucfirst($ph->source) }} · {{ number_format($ph->size_bytes / 1024) }} KB</div>
@if(in_array(auth()->user()->ra_role, ['owner', 'manager'], true))<form method="POST" action="{{ route('ra.product-photos.delete', [$p->id, $ph->id]) }}" onsubmit="return confirm('Remove this photo?')">@csrf<button class="btn light small" type="submit">Remove</button></form>@endif
</div>@empty<p>No photos yet.</p>@endforelse
</div></div>
@endsection
