@extends('ra.layout')
@section('title', 'Choose from master catalogue')
@section('topbar', 'Choose from master catalogue')
@section('content')
@php
    $labels = ['type' => 'Device types', 'brand' => 'Brands', 'model' => 'Models'];
    $tabs = ['type' => 'types', 'brand' => 'brands', 'model' => 'models'];
    $canEdit = in_array(auth()->user()->ra_role, ['owner', 'manager'], true);
@endphp
<h1>Choose from master catalogue</h1>
<nav class="actions" aria-label="Catalogue sections">
    @foreach($labels as $key => $label)
        <a class="btn {{ $kind === $key ? '' : 'light' }}" href="{{ route('ra.master.available', ['pick' => $key]) }}" @if($kind === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <a href="{{ route('ra.catalog2.library', ['section' => $tabs[$kind]]) }}">Manage or create your own</a>
</nav>
@if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
<form method="GET" class="card master-find">
    <input type="hidden" name="pick" value="{{ $kind }}">
    @if($kind !== 'type')
        <label>Device type <select name="device_type" onchange="if (this.form.elements.brand) this.form.elements.brand.value = ''; this.form.requestSubmit()">
            <option value="">All</option>
            @foreach($types as $t)<option value="{{ $t->id }}" @selected($typeId === (int) $t->id)>{{ $t->name }}</option>@endforeach
        </select></label>
    @endif
    @if($kind === 'model')
        <label>Brand <select name="brand" onchange="this.form.requestSubmit()">
            <option value="">All</option>
            @foreach($brandList->pluck('name')->unique() as $b)<option @selected($brandName === $b)>{{ $b }}</option>@endforeach
        </select></label>
    @endif
    <label class="master-word">Search {{ strtolower($labels[$kind]) }} <input type="search" name="q" maxlength="150" value="{{ request('q') }}"></label>
    <button class="btn" type="submit">Search</button>
</form>
<style>
    .master-find { display:flex; flex-wrap:wrap; gap:.75rem; align-items:end; }
    .master-find label { flex:0 1 13rem; min-width:0; margin:0; } .master-find .master-word { flex:1 1 14rem; }
    .master-find select, .master-find input { width:100%; }
    .master-picker { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(100%, 17rem),1fr)); gap:1rem; }
    .master-picker .card { margin:0; min-width:0; overflow-wrap:anywhere; }
    .master-options { display:flex; flex-wrap:wrap; gap:.75rem; border:0; margin:.75rem 0; padding:0; }
    .master-options label { display:flex; align-items:center; gap:.35rem; }
    .master-options img, .master-cover { object-fit:contain; border-radius:.3rem; background:#edf3f8; }
</style>
<div class="master-picker">
    @forelse($entries as $entry)
        @php
            $gallery = json_decode($entry->gallery ?? '[]', true) ?: [];
            $parent = $parents->get($entry->parent_id);
            $grandparent = $parent ? $parents->get($parent->parent_id) : null;
            $top = $grandparent ? $parents->get($grandparent->parent_id) : null;
        @endphp
        <article class="card">
            @if($entry->image_url)
                <img class="master-cover" src="{{ $entry->image_url }}" alt="" width="80" height="65" loading="lazy">
            @endif
            <h2>{{ $entry->name }}</h2>
            @if($parent)<p>{{ collect([$top?->name, $grandparent?->name, $parent->name])->filter()->implode(' › ') }}</p>@endif
            @if($entry->local_id)
                <p>In your catalogue as <strong>{{ $entry->local_name }}</strong>.</p>
                <a href="{{ route('ra.catalog2.library', ['section' => $tabs[$kind]]) }}">Edit in your catalogue</a>
            @endif
            @if($canEdit && (!$entry->local_id || $gallery))
                <form method="POST" action="{{ route('ra.master.enable', $entry->id) }}">
                    @csrf
                    <input type="hidden" name="pick" value="{{ $kind }}">
                    @if($gallery)
                        <fieldset class="master-options">
                            <legend>Image</legend>
                            <label><input type="radio" name="gallery_image" value="" checked> {{ $entry->local_id ? 'Keep current' : 'Use default' }}</label>
                            @foreach($gallery as $index => $photo)
                                <label title="{{ $photo['credit'] ?? '' }}"><input type="radio" name="gallery_image" value="{{ $index }}"><img src="{{ Storage::disk('public')->url($photo['path']) }}" alt="Image {{ $index + 1 }}" width="48" height="48" loading="lazy"></label>
                            @endforeach
                        </fieldset>
                    @endif
                    <button class="btn" type="submit">{{ $entry->local_id ? 'Save image choice' : 'Add to my catalogue' }}</button>
                </form>
            @endif
        </article>
    @empty
        <p>No published {{ strtolower($labels[$kind]) }} match your search.</p>
    @endforelse
</div>
{{ $entries->links() }}
@endsection
