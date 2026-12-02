@extends('ra.layout')
@section('title','Category Images')
@section('topbar','Category Images')
@section('content')
<div class="pagehead"><div><div class="eyebrow">CATALOGUE MANAGEMENT</div><h1>Category Images</h1><p class="sub">Upload an optional image for existing categories and subcategories. Category names and hierarchy remain unchanged.</p></div><a class="btn light" href="{{ route('ra.catalog2.home') }}">← Catalogue</a></div>
<div class="card"><div class="scroll"><table><thead><tr><th>Section</th><th>Category</th><th>Image</th></tr></thead><tbody>
@forelse($categories as $c)
<tr><td>{{ ucfirst($c->channel) }}</td><td>{{ $c->name }}</td><td>
@php $photo=$media->get($c->id); @endphp
@if($photo)<img src="{{ route('ra.catalog2.image.show',['category',$c->id]) }}" alt="{{ $photo->alt_text ?: $c->name }}" style="max-width:90px;max-height:90px;object-fit:contain" loading="lazy">@endif
<details><summary>{{ $photo?'Change image':'Upload image' }}</summary><form method="POST" enctype="multipart/form-data" action="{{ route('ra.catalog2.image.save',['category',$c->id]) }}">@csrf<label>JPG, PNG or WebP up to 3MB</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" required><label>Alternative text</label><input name="alt_text" maxlength="180"><button class="btn small">Save image</button></form>
@if($photo)<form method="POST" action="{{ route('ra.catalog2.image.remove',['category',$c->id]) }}" onsubmit="return confirm('Remove image?')">@csrf @method('DELETE')<button class="btn small light">Remove image</button></form>@endif
</details></td></tr>
@empty<tr><td colspan="3">No categories yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
