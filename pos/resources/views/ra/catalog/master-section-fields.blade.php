<form class="catalogue-fields" action="{{ route('ra.master.save') }}" method="POST" enctype="multipart/form-data">
    @csrf
    @php
    $restore = $errors->any() && (int) old('id') === (int) ($entry->id ?? 0);
@endphp
    <input type="hidden" name="kind" value="{{ $section }}">
    @if($entry)
        <input type="hidden" name="id" value="{{ $entry->id }}">
    @endif
    @if($entry || $section === 'type')
        <input type="hidden" name="parent_id" value="{{ $entry->parent_id ?? 0 }}">
    @else
        <label>{{ $section === 'brand' ? 'Device Type' : 'Brand or series' }}
            <select name="parent_id" required>
                <option value="">Select</option>
                @foreach($parents as $option)
                    @php
                        $optionBrand = $option->kind === 'series' ? $nodes->get($option->parent_id) : $option;
                        $optionType = $optionBrand ? $types->get($optionBrand->parent_id) : null;
                    @endphp
                    <option value="{{ $option->id }}" @selected($restore ? (int) old('parent_id') === (int) $option->id : ($section === 'brand' ? $typeId === (int) $option->id : $brandId === (int) $option->id))>{{ $optionType ? $optionType->name.' › ' : '' }}{{ $option->kind === 'series' && $optionBrand ? $optionBrand->name.' › ' : '' }}{{ $option->name }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label>Name <input name="name" maxlength="150" required value="{{ $restore ? old('name') : ($entry->name ?? '') }}"></label>
    <label>Display order <input name="sort_order" type="number" min="1" max="999999" required value="{{ $restore ? old('sort_order') : ($entry->sort_order ?? 100) }}"></label>
    <label>Image <input name="image" type="file" accept="image/png,image/jpeg,image/webp"></label>
    <label>Photo credit and reuse permission <input name="credit" maxlength="400" value="{{ $restore ? old('credit') : ($entry->credit ?? '') }}"></label>
    <label>Source link <input name="source_url" type="url" maxlength="1500" value="{{ $restore ? old('source_url') : ($entry->source_url ?? '') }}"></label>
    @php
        $gallery = json_decode($entry->gallery ?? '[]', true) ?: [];
    @endphp
    @if($gallery)
        <div aria-label="Gallery photos" style="display:flex;flex-wrap:wrap;gap:.5rem">
            @foreach($gallery as $photo)
                <img src="{{ Storage::disk('public')->url($photo['path']) }}" alt="" width="52" height="52" loading="lazy" style="object-fit:contain" title="{{ $photo['credit'] ?? '' }}">
            @endforeach
        </div>
    @endif
    <label>Add gallery images <input name="gallery_images[]" type="file" accept="image/png,image/jpeg,image/webp" multiple></label>
    <small>Add up to four images with the same credit at a time. Each entry can have up to 20 gallery images.</small>
    <label>Gallery photo credit and reuse permission <input name="gallery_credit" maxlength="400" value="{{ $restore ? old('gallery_credit') : '' }}"></label>
    <label>Gallery source link <input name="gallery_source" type="url" maxlength="1500" value="{{ $restore ? old('gallery_source') : '' }}"></label>
    <button class="btn" type="submit">Save</button>
</form>
