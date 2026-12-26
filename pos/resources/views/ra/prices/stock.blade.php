@extends('ra.layout')
@section('title', 'Stock')
@section('topbar', 'Stock')
@section('content')
@include('ra.prices._style')
<style>
.pp .ps-br[hidden]{display:none}.pp .ps-n{display:inline-grid;place-items:center;min-width:56px;min-height:32px;border-radius:99px;background:#def5e6;color:#0c5a37;font-weight:700;border:0;font-size:15px;padding:0 12px}.pp .ps-n.z{background:#eef2f7;color:#5b6d84;font-weight:600}.pp .ps-add{border:0;border-radius:99px;background:#e8f2fd;color:#1162c0;font-weight:650;min-height:42px;padding:0 18px;display:inline-flex;gap:8px;align-items:center;font-size:15px}.pp-t td.pr{color:var(--m);font-weight:600}
.ps-step{display:inline-flex;align-items:center;background:#f1f6fc;border:2px solid transparent;border-radius:99px;padding:3px;height:48px}.ps-step:focus-within{border-color:var(--b);background:#fff}.ps-step.bad{border-color:#b3261e}.ps-step button{border:0;border-radius:50%;background:#fff;color:#1162c0;width:38px;height:38px;display:grid;place-items:center;font-size:20px;line-height:1}.pp .ps-step input{border:0!important;background:none!important;box-shadow:none!important;outline:0!important;width:66px;height:38px;min-height:0;text-align:center;font-weight:700;font-size:16px;color:var(--d);padding:0;margin:0}.pp .ps-step.z input{color:#5b6d84;font-weight:600}
.ps-chips{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 20px}.ps-chips span{background:#e4f0fd;color:#1258a8;border-radius:99px;padding:6px 14px;font-weight:650;font-size:14px}.ps-u{display:grid;grid-template-columns:1fr 150px;gap:8px;margin-bottom:10px}.pp dialog .ps-u .in,.pp dialog .ps-u select{margin:0;min-height:50px;width:100%}.ps-u .in.bad{border-color:#b3261e}.ps-uh{display:grid;grid-template-columns:1fr 150px;gap:8px;color:var(--m);font-size:14px;font-weight:600;margin-bottom:7px}
.ps-ask{background:#fff6dd;color:#6b4300;border-radius:14px;padding:12px 16px;margin:0 0 14px;font-weight:600}.ps-ask p{margin:0 0 4px}.pp select.on{border-color:var(--b)}.ps-br{display:flex;align-items:center;gap:9px;color:var(--m);font-size:14px}
@media(max-width:800px){.pp-c .r .g b{display:block;font-weight:650}.pp-c .r .g small{color:var(--m);font-size:14px}.pp .ps-add.i{width:46px;height:46px;padding:0;justify-content:center}.ps-br{width:100%}.ps-br select{flex:1!important;max-width:none}.ps-u,.ps-uh{grid-template-columns:1fr 124px}}
</style>
<div class="pp" id="pp">
<div class="pp-top"><h1>Stock</h1>
<nav class="pp-tabs" aria-label="Stock">
<a href="{{ route('ra.price-stock', ['tab' => 'devices', 'branch' => $data['branch']]) }}" @if($tab === 'devices') aria-current="page" @endif>Devices</a>
<a href="{{ route('ra.price-stock', ['tab' => 'accessories', 'branch' => $data['branch']]) }}" @if($tab === 'accessories') aria-current="page" @endif>Accessories</a>
</nav>
<div class="pp-end"><form class="pp-find {{ $q !== '' ? 'has' : '' }}" method="GET" action="{{ route('ra.price-stock', ['tab' => $tab]) }}" role="search"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6"/><path d="m13 13 5 5"/></svg><input type="hidden" name="branch" value="{{ $data['branch'] }}"><input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="Search" aria-label="Search your stock"></form></div></div>
<div class="pp-bar"><select id="psCat" aria-label="Category" hidden></select><select id="psSub" aria-label="Subcategory" hidden></select><select id="psType" aria-label="Device type" hidden></select><select id="psBrand" aria-label="Brand" hidden></select>
<div class="pp-end"><label class="ps-br" id="psBr" hidden>Branch <select id="psBranch"></select></label></div></div>
@if($tab === 'devices')<div class="pp-line buy"><b>Buy</b> Customers are buying from you <span>This is the stock they buy.</span></div>@endif
<div id="psBody" class="pp-card"><p style="padding:26px" class="pp-none">Loading your stock…</p></div>
<div id="psPages"></div>
<p class="pp-hint">@if($tab === 'devices')Models, memory, grades and prices come from the <a href="{{ route('ra.prices', ['tab' => 'buy', 'type' => $data['type'], 'brand' => $data['brand']]) }}">Prices page</a>.@else Type a number or tap + and −. It saves by itself. Prices come from the <a href="{{ route('ra.prices.accessories', array_filter(['cat' => $data['cat']])) }}">Prices page</a>.@endif
@if($data['waiting']) {{ $data['waiting'] === 1 ? 'One new price is' : $data['waiting'].' new prices are' }} waiting there; {{ $data['waiting'] === 1 ? 'it shows' : 'they show' }} here once you go live.@endif</p>
<div class="pp-say" id="ppSay" role="alert"></div>
<dialog id="ppDlg" aria-label="Stock"></dialog>
</div>
@php $boot = ['data' => $data, 'csrf' => csrf_token(), 'base' => route('ra.price-stock', ['tab' => $tab]), 'post' => url('/pos/stock/list'), 'inventory' => route('ra.inventory'), 'prices' => $tab === 'devices' ? route('ra.prices', ['tab' => 'buy', 'type' => $data['type'], 'brand' => $data['brand']]) : route('ra.prices.accessories')]; @endphp
<script type="application/json" id="ppData">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
<script src="{{ asset('js/ra-prices-stock.js') }}?v={{ @filemtime(public_path('js/ra-prices-stock.js')) }}" defer></script>
@endsection
