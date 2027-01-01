@extends('ra.layout')
@php $title = ['types' => 'Device types', 'brands' => 'Brands', 'models' => 'Models'][$kind]; @endphp
@section('title', $title)
@section('topbar', $title)
@section('content')
@include('ra.prices._style')
@include('ra.prices._manage_style')
<div class="pp pm" id="pm">
<div class="pp-top"><a class="pp-back" href="{{ $back }}">&lsaquo; Back to prices</a><h1>{{ $title }}</h1>
<div class="pp-end pm-end">
@if($kind !== 'types')<select id="pmType" aria-label="Device type"></select>@endif
@if($kind === 'models')<select id="pmBrand" class="pp-m" aria-label="Brand"></select>@endif
<button type="button" class="pp-go" id="pmSave">Save</button></div></div>
@if($kind !== 'models')<p class="pp-note" style="text-align:left;margin:0 0 16px">{{ $kind === 'types' ? 'Tick what your shop works with.' : 'Tick the brands you want to show.' }}</p>@endif
@if($kind !== 'types')
@include('ra.catalog.cards', ['context' => 'manage'])
@endif
<div id="pmBody"></div>
<div class="pp-say" id="ppSay" role="alert"></div>
<dialog id="pmDlg" aria-label="{{ $title }}"></dialog>
</div>
@php $boot = ['data' => $data, 'csrf' => csrf_token(), 'base' => url('/pos/prices/manage'), 'typeSave' => route('ra.catalog2.type.save'), 'brandSave' => route('ra.catalog2.brand.save'), 'modelSave' => route('ra.catalog2.model.save'), 'photo' => url('/pos/catalog-manager/images/model')]; @endphp
<script type="application/json" id="pmData">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
<script src="{{ asset('js/ra-prices-manage.js') }}?v={{ @filemtime(public_path('js/ra-prices-manage.js')) }}" defer></script>
@endsection
