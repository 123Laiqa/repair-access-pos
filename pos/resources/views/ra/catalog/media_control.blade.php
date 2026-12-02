@php $photo=$media->get($kind.':'.$entity->id); @endphp
<div style="margin-top:6px">
@if(!$photo && isset($masterImages) && ($default=$masterImages->get($entity->master_id ?? 0)))
<img src="{{ $default->image_url }}" loading="lazy" alt="{{ $default->name }}" style="width:78px;height:78px;object-fit:contain">
@include('ra.catalog.master_credit',['node'=>$default])
@endif
@if($photo)
<a href="{{ route('ra.catalog2.image.show',[$kind,$entity->id]) }}" target="_blank" rel="noopener"><img src="{{ route('ra.catalog2.image.show',[$kind,$entity->id]) }}" alt="{{ $photo->alt_text ?: 'Catalogue image' }}" style="width:78px;height:78px;object-fit:contain;border-radius:8px" loading="lazy"></a>
@endif
<details><summary>{{ $photo?'Change image':'Add image' }}</summary>
<form method="POST" enctype="multipart/form-data" action="{{ route('ra.catalog2.image.save',[$kind,$entity->id]) }}">@csrf
<label>JPG, PNG or WebP (max 3MB)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
<button class="btn small" type="submit">Save image</button></form>
@if($photo)<form method="POST" action="{{ route('ra.catalog2.image.remove',[$kind,$entity->id]) }}" onsubmit="return confirm('Remove this image?')">@csrf @method('DELETE')<button type="submit" class="btn light small">{{ ($entity->master_id ?? null) ? 'Use catalogue image' : 'Remove image' }}</button></form>@endif
</details>
</div>
