@extends('ra.layout')
@section('title', 'Master catalogue')
@section('topbar', 'Master catalogue & gallery')
@section('content')
<style>
    .catalogue-tabs, .catalogue-filters { display:flex; flex-wrap:wrap; align-items:end; gap:.75rem; margin-block:1rem; }
    .catalogue-tabs [aria-current="page"] { outline:2px solid currentColor; outline-offset:2px; }
    .catalogue-filters label, .catalogue-fields label { display:grid; gap:.3rem; }
    .catalogue-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(100%, 13rem),1fr)); gap:1rem; margin-block:1rem; }
    .catalogue-grid .catalogue-card { min-width:0; margin:0; padding:1rem; overflow-wrap:anywhere; }
    .catalogue-card h2 { font-size:1rem; margin:.75rem 0 .25rem; }
    .catalogue-card p { margin:.25rem 0 .5rem; }
    .catalogue-image { position:relative; display:grid; width:100%; height:8rem; place-items:center; border-radius:.65rem; background:#edf3f8; }
    .catalogue-image img { position:absolute; inset:0; width:100%; height:100%; object-fit:contain; border-radius:inherit; background:inherit; }
    .catalogue-image img[hidden] { display:none; }
    .catalogue-icon { display:block; width:3.4rem; height:2.3rem; border:3px solid #617994; border-radius:.3rem; position:relative; }
    .catalogue-icon::after { content:''; display:block; position:absolute; left:50%; transform:translateX(-50%); bottom:-.35rem; width:3.8rem; height:.15rem; border-radius:1rem; background:#617994; }
    .catalogue-icon-phone, .catalogue-icon-tablet { width:1.8rem; height:3rem; border-radius:.45rem; }
    .catalogue-icon-tablet { width:2.8rem; height:3.4rem; }
    .catalogue-icon-phone::after, .catalogue-icon-tablet::after { width:.35rem; bottom:.2rem; }
    .catalogue-fields { display:grid; gap:.65rem; margin:.75rem 0; }
    .catalogue-fields input, .catalogue-fields select { width:100%; min-width:0; }
    .catalogue-card summary, .catalogue-add summary { cursor:pointer; }
    .catalogue-card form + form { margin-top:.65rem; }
</style>
<h1>Master catalogue &amp; gallery</h1>
<nav class="catalogue-tabs" aria-label="Catalogue sections">
    @foreach($sections as $key => $label)
        <a class="btn" href="{{ route('ra.master.manage', ['section' => $key] + ($key !== 'type' && $typeId ? ['device_type' => $typeId] : [])) }}" @if($section === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <a href="{{ route('ra.master.manage', ['section' => 'all']) }}">Manage series and all entries</a>
    @if(\App\Services\RaPriceDrafts::enabled())<a class="btn soft" href="{{ route('ra.price-drafts') }}">Price drafts</a> <a class="btn soft" href="{{ route('ra.admin.stock-preview') }}">Stock preview</a>@endif
    @if(\App\Services\RaStockDrafts::enabled())<a class="btn soft" href="{{ route('ra.stock-drafts') }}">Stock drafts</a>@endif
    @if(\Illuminate\Support\Facades\Schema::hasTable('ra_condition_words'))<a class="btn soft" href="{{ route('ra.admin.device-prices') }}">Buy and sell prices</a>@endif
    @if(\App\Services\DevicePricing\RaReferencePrices::enabled())<a class="btn soft" href="{{ route('ra.reference-prices') }}">Device details &amp; reference prices</a>@endif
</nav>
@if($errors->any())
    <p role="alert">{{ $errors->first() }}</p>
@endif
<form class="catalogue-filters" method="GET" action="{{ route('ra.master.manage') }}" aria-label="Filter catalogue">
    <input type="hidden" name="section" value="{{ $section }}">
    @if($section !== 'type')
        <label>Device Type
            <select name="device_type" onchange="if (this.form.elements.brand) this.form.elements.brand.value = ''; this.form.requestSubmit()">
                <option value="">All Device Types</option>
                @foreach($types as $type)
                    <option value="{{ $type->id }}" @selected($typeId === (int) $type->id)>{{ $type->name }}</option>
                @endforeach
            </select>
        </label>
    @endif
    @if($section === 'model')
        <label>Brand
            <select name="brand" onchange="this.form.requestSubmit()">
                <option value="">All Brands</option>
                @foreach($brands as $brand)
                    <option value="{{ $brand->id }}" @selected($brandId === (int) $brand->id)>{{ $brand->name }}{{ $typeId ? '' : ' · '.($types->get($brand->parent_id)->name ?? '') }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label>Search {{ strtolower($sections[$section]) }} <input type="search" name="q" maxlength="150" value="{{ request('q') }}"></label>
    <button class="btn" type="submit">Apply</button>
</form>
@php
    $singular = ['type' => 'device type', 'brand' => 'brand', 'model' => 'model'][$section];
@endphp
@if($section === 'type' || $parents->isNotEmpty())
    <details class="card catalogue-add" @if($errors->any() && !old('id')) open @endif>
        <summary>Add {{ $singular }}</summary>
        @include('ra.catalog.master-section-fields', ['entry' => null])
    </details>
@endif
<p>{{ number_format($entries->total()) }} {{ strtolower($sections[$section]) }}</p>
<div class="catalogue-grid">
    @forelse($entries as $node)
        @php
            $parent = $nodes->get($node->parent_id);
            $brandNode = $parent && $parent->kind === 'series' ? $nodes->get($parent->parent_id) : $parent;
            $device = match ($section) {
                'type' => $node,
                'brand' => $parent,
                'model' => $brandNode ? $nodes->get($brandNode->parent_id) : null,
            };
            $deviceName = strtolower($device->name ?? '');
            $icon = str_contains($deviceName, 'tablet') || str_contains($deviceName, 'ipad') ? 'tablet'
                : (str_contains($deviceName, 'phone') || str_contains($deviceName, 'mobile') ? 'phone' : 'other');
        @endphp
        <article class="card catalogue-card">
            <div class="catalogue-image">
                <span class="catalogue-icon catalogue-icon-{{ $icon }}" aria-hidden="true"></span>
                @if($node->image_url)
                    <img src="{{ $node->image_url }}" alt="" loading="lazy" onerror="this.hidden=true">
                @endif
            </div>
            <h2>{{ $node->name }}</h2>
            @if($section !== 'type' && $device)
                <p>{{ $device->name }}@if($section === 'model' && $brandNode) · {{ $brandNode->name }}@endif @if($parent && $parent->kind === 'series') · {{ $parent->name }}@endif</p>
            @endif
            @include('ra.catalog.master_credit')
            @if($section !== 'model')
                <p><a href="{{ route('ra.master.manage', $section === 'type' ? ['section' => 'brand', 'device_type' => $node->id] : ['section' => 'model', 'device_type' => $node->parent_id, 'brand' => $node->id]) }}">{{ $section === 'type' ? 'View brands' : 'View models' }}</a></p>
            @endif
            <details @if($errors->any() && (int) old('id') === (int) $node->id) open @endif>
                <summary aria-label="Edit {{ $node->name }}">Edit</summary>
                @include('ra.catalog.master-section-fields', ['entry' => $node])
            </details>
            @if($node->published)
                <small>Published</small>
            @else
                <form method="POST" action="{{ route('ra.master.publish', $node->id) }}">@csrf
                    <button class="btn" type="submit">Publish</button>
                </form>
            @endif
        </article>
    @empty
        <p>No {{ strtolower($sections[$section]) }} match your filters.</p>
    @endforelse
</div>
{{ $entries->links() }}
@endsection
