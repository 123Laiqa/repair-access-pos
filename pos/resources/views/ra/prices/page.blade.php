@extends('ra.layout')
@section('title', 'Prices')
@section('topbar', 'Prices')
@section('content')
@include('ra.prices._style')
@php
    $keep = array_filter(['type' => $data['type'], 'brand' => $data['brand'], 'q' => $q]);
    $url = fn (array $x, ?string $t = null) => route('ra.prices', ['tab' => $t ?? $tab] + $x);
@endphp
<div class="pp" id="pp">
<div class="pp-top"><h1>Prices</h1>
<nav class="pp-tabs" aria-label="Prices">
<a href="{{ $url($keep, 'repairs') }}" @if($tab === 'repairs') aria-current="page" @endif>Repairs</a>
<a href="{{ $url($keep, 'buy') }}" @if($tab === 'buy') aria-current="page" @endif>Buy<small>Customers buy from you</small></a>
<a href="{{ $url($keep, 'sell') }}" @if($tab === 'sell') aria-current="page" @endif>Sell<small>Customers sell to you</small></a>
@if($accessories)<a href="{{ $accessories }}">Accessories</a>@endif
</nav>
<div class="pp-end">
@if($drive)<a class="pp-drive {{ $drive }} pp-d" href="{{ route('ra.google-drive') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 19a5 5 0 0 1-.6-9.96 6.5 6.5 0 0 1 12.2 1.5A4.3 4.3 0 0 1 17.7 19Z"/></svg>{{ $drive === 'on' ? 'In your Google Drive' : 'Connect Google Drive' }}</a>@endif
<form class="pp-find {{ $q !== '' ? 'has' : '' }}" method="GET" action="{{ route('ra.prices', ['tab' => $tab]) }}" role="search"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6"/><path d="m13 13 5 5"/></svg><input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="Search" aria-label="Search any model"></form>
</div></div>
@if($tab === 'repairs')<p class="pp-note pp-m">Buy: customers buy from you. Sell: customers sell to you.</p>@endif
@include('ra.catalog.cards', ['context' => 'prices'])
<div class="pp-bar">
<select id="ppType" aria-label="Device type"></select><select id="ppBrand" aria-label="Brand"></select><select id="ppModel" aria-label="Model"></select>
@if($manage)<a class="pp-man pp-d" href="{{ \App\Services\Prices\RaPriceModels::ready() ? route('ra.prices.manage', array_filter(['kind' => 'models', 'tab' => $tab, 'type' => $data['type'], 'brand' => $data['brand']])) : route('ra.catalog2.library', ['section' => 'models', 'type' => $data['type'], 'brand' => $data['brand']]) }}"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M7 5h10M7 10h10M7 15h10M3 5h.01M3 10h.01M3 15h.01"/></svg>Manage models</a>@endif
<div class="pp-end">
@if($tab !== 'repairs' && $owner)<button type="button" class="pp-text" id="ppEdit"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 13.5 3 10.7 10.8 3l2.2 2.2L5.300 13Z"/></svg>{{ $tab === 'buy' ? 'Edit grades' : 'Edit conditions' }}</button>@endif
<nav class="pp-seg" aria-label="View">
<a href="{{ $url($keep + ['view' => 'table'] + ($data['model'] ? ['model' => $data['model']] : [])) }}" @if($data['view'] === 'table') aria-current="true" @endif><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="2" y="2.500" width="12" height="11" rx="2"/><path d="M2 6.500h12M6.500 6.500v7"/></svg>Table</a>
<a href="{{ $url($keep + ['view' => 'suggested'] + ($data['model'] ? ['model' => $data['model']] : [])) }}" @if($data['view'] === 'suggested') aria-current="true" @endif><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 13V9M8 13V3M13 13V6"/></svg>Suggested prices</a>
</nav></div></div>
@if($tab === 'buy')<div class="pp-line buy"><b>Buy</b> Customers are buying from you <span>These are the prices they pay you.</span></div>@endif
@if($tab === 'sell')<div class="pp-line sell"><b>Sell</b> Customers are selling to you <span>These are the prices you pay them.</span></div>@endif
<div id="ppBody" class="pp-card"><p style="padding:26px" class="pp-none">Loading your prices…</p></div>
<div id="ppPages"></div>
@if($data['missing'])<p class="pp-hint">You also have {{ $data['missing'] }} {{ $data['missing'] === 1 ? 'device' : 'devices' }} for sale under another grade name. {{ $data['missing'] === 1 ? 'It keeps its price.' : 'They keep their prices.' }} Add a column with that name to see {{ $data['missing'] === 1 ? 'it' : 'them' }} here.</p>@endif
@if($tab === 'buy' && \App\Http\Controllers\RaPriceStockController::on(auth()->user()))<p class="pp-hint">Your website shows a phone once it is in stock. <a href="{{ route('ra.price-stock', array_filter(['tab' => 'devices', 'brand' => $data['brand']])) }}">Add phones to your stock</a></p>@endif
<p class="pp-hint" id="ppOwn" hidden>Type your own prices. Each model shows on your website once it has one.</p>
<div class="pp-pill" id="ppPill" role="status" hidden><span></span><a class="go" href="{{ route('ra.prices.check', ['tab' => $tab]) }}">Check and go live</a></div>
<div class="pp-say" id="ppSay" role="alert"></div>
<dialog id="ppDlg" aria-label="Prices"></dialog>
<noscript><p class="pp-hint">This page needs JavaScript to show your prices.</p></noscript>
</div>
@php $boot = ['data' => $data, 'owner' => $owner, 'csrf' => csrf_token(), 'base' => route('ra.prices', ['tab' => $tab]), 'post' => url('/pos/prices/'.$tab), 'search' => url('/pos/prices/search/'.$tab), 'addModel' => route('ra.catalog2.model.save'), 'manage' => \App\Services\Prices\RaPriceModels::ready() ? url('/pos/prices/manage') : '']; @endphp
<script type="application/json" id="ppData">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
<script src="{{ asset('js/ra-price-search.js') }}?v={{ @filemtime(public_path('js/ra-price-search.js')) }}" defer></script>
<script src="{{ asset('js/ra-prices.js') }}?v={{ @filemtime(public_path('js/ra-prices.js')) }}" defer></script>
@endsection
