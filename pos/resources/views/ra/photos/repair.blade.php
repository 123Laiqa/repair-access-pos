@extends('ra.layout')
@section('title','Device photos')
@section('topbar','Device photos')
@section('content')
<div class="page-head"><div><div class="eyebrow">REPAIR RA-R{{ $repair->id }}</div><h1>Device photos</h1>
<p class="muted">{{ $repair->device_brand }} {{ $repair->device_model }} · {{ $customer->name ?? 'Customer' }}</p></div>
<a class="btn light" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($repair->id)) }}">Back to repair</a></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

<div class="card"><h2>Add photos</h2>
<p class="muted">Record the device's condition: scratches, cracks, dents and the screen when it is switched on. Photos are private to your shop. Location details are removed when a photo is saved.</p>
<form method="POST" action="{{ route('ra.photos.store', $repair->id) }}" enctype="multipart/form-data">@csrf
<label>Photos (up to 10 at a time)<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" capture="environment" multiple required></label>
<label>When<select name="stage">@foreach(\App\Services\RaRepairPhotos::STAGES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
<label>Note (optional)<input type="text" name="caption" maxlength="200" placeholder="For example: crack top-left corner"></label>
<button class="btn" type="submit">Add photos</button></form></div>

@foreach(\App\Services\RaRepairPhotos::STAGES as $stage => $label)
@php
$group = $photos->where('stage', $stage);
@endphp
@if($group->isNotEmpty())
<div class="card"><h2>{{ $label }} ({{ $group->count() }})</h2>
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px">
@foreach($group as $p)
<figure style="margin:0"><a href="{{ route('ra.photos.show', [$repair->id, $p->id]) }}" target="_blank" rel="noopener"><img src="{{ route('ra.photos.show', [$repair->id, $p->id]) }}" alt="{{ $p->caption ?: $label.' photo' }}" loading="lazy" style="width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px"></a>
<figcaption class="muted" style="font-size:12px">{{ $p->caption }}<br>{{ \Carbon\Carbon::parse($p->created_at)->format('d M Y H:i') }} · {{ $p->uploader ?? 'Staff' }}</figcaption>
@if($canRemove)<form method="POST" action="{{ route('ra.photos.destroy', [$repair->id, $p->id]) }}">@csrf @method('DELETE')
<input type="text" name="reason" required minlength="3" maxlength="200" placeholder="Reason for removing"><button class="btn light" type="submit">Remove</button></form>@endif
</figure>
@endforeach
</div></div>
@endif
@endforeach
@if($photos->isEmpty())<div class="card"><p class="muted">No photos yet.</p></div>@endif
@endsection
