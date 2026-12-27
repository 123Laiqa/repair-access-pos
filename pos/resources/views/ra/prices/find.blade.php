@extends('ra.layout')
@section('title', 'Find accessories')
@section('topbar', 'Find accessories')
@section('content')
@include('ra.prices._style')
@include('ra.prices._manage_style')
@include('ra.prices._accessory_style')
<div class="pp pm pf" id="pp">
<div class="pp-top"><a class="pp-back" href="{{ $back }}">&lsaquo; Back to prices</a><h1>Find accessories</h1><div class="pp-end"><button type="button" class="pp-go pf-save" disabled>Save</button></div></div>
<div class="pp-bar pf-bar">
<label class="pa-pl"><span>Category</span><select id="pfCat" aria-label="Category"></select></label><label class="pa-pl"><span>Subcategory</span><select id="pfSub" aria-label="Subcategory"></select></label><label class="pa-pl"><span>Brand</span><select id="pfBrand" aria-label="Brand"></select></label><label class="pa-pl"><span>Model</span><select id="pfModel" aria-label="Model"></select></label>
<div class="pp-end"><div class="pp-find has pf-q" role="search"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6"/><path d="m13 13 5 5"/></svg><input type="search" id="pfQ" maxlength="60" placeholder="Search accessories" aria-label="Search accessories"></div></div></div>
<div class="pp-card" id="pfBody"><p style="padding:26px" class="pp-none">Loading…</p></div>
<p class="pp-hint">Ticked accessories show in your Accessories prices. Unticking hides them. Your saved prices and stock are kept.</p>
<div class="pf-foot"><button type="button" class="pp-go pf-save" disabled>Save</button></div>
<div class="pp-say" id="ppSay" role="alert"></div>
</div>
@php $boot = ['data' => $data, 'csrf' => csrf_token(), 'base' => route('ra.prices.accessories.find'), 'back' => $back, 'search' => url('/pos/prices/search/accessories')]; @endphp
<script type="application/json" id="pfData">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
@foreach(['ra-accessory-icons', 'ra-price-search', 'ra-price-find'] as $js)<script src="{{ asset("js/$js.js") }}?v={{ @filemtime(public_path("js/$js.js")) }}" defer></script>
@endforeach
@endsection
