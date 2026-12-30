@extends('ra.layout')
@section('title', 'Prices')
@section('topbar', 'Prices')
@section('content')
@include('ra.prices._style')
@include('ra.prices._accessory_style')
<style>
.pp .pa-tag{font-size:12.5px;font-weight:600;border-radius:99px;padding:4px 11px;background:#e4f0fd;color:#1162c0;white-space:nowrap}.pp .pa-tag.any{background:#eef2f7;color:var(--m)}
.pp-t td.nm{white-space:normal;min-width:180px}.pp-t th small{display:block;font-weight:500;color:var(--m);font-size:13px}.pp-t td.pr,.pp-t th.pr{text-align:right;padding-right:24px}
.pa-many{display:block;font-size:12px;color:var(--m);font-weight:550;margin-top:2px}.pa-out{font-size:12.5px;color:#8a5a00;font-weight:600;white-space:nowrap}
.pp dialog.pa{width:min(940px,calc(100vw - 24px));padding:0;overflow:hidden}.pa-two{display:grid;grid-template-columns:360px 1fr;min-height:560px;max-height:88vh}.pa-l{padding:34px 22px 24px;border-right:1px solid #e8eef5;overflow:auto}.pa-l h2{margin:0 8px 18px!important}.pa-r{padding:34px 34px 28px;display:flex;flex-direction:column;overflow:auto}
.pa-l .one{display:flex;align-items:center;gap:4px;border-radius:14px;border:1px solid transparent;margin-bottom:4px}.pa-l .one>button:first-child{flex:1;display:flex;justify-content:space-between;gap:10px;align-items:center;border:0;background:none;text-align:left;font-size:16px;font-weight:600;color:var(--d);min-height:52px;padding:4px 12px;min-width:0}.pa-l .one.on{background:#eef5fd;border-color:var(--b)}
.pp dialog .pa-goes{display:grid;grid-template-columns:repeat(3,1fr);width:100%;margin-bottom:20px}.pa-goes label{margin:0!important;text-align:center;border-radius:99px;min-height:46px;display:grid!important;place-items:center;color:var(--m)!important;cursor:pointer;padding:0 6px;line-height:1.15}.pa-goes input{position:absolute;opacity:0}.pa-goes label:has(:checked){background:#fff;color:var(--d)!important;box-shadow:0 2px 8px #1e44761c}.pa-goes label:has(:focus-visible){outline:2px solid var(--b)}
.pa-subs{display:flex;flex-wrap:wrap;gap:9px;margin-bottom:18px}.pa-subs span{display:inline-flex;align-items:center;border:1px solid #cfdeec;border-radius:13px;background:#fff}.pa-subs span:focus-within{border-color:var(--b);box-shadow:0 0 0 1px var(--b)}.pp dialog .pa-subs input{border:0!important;box-shadow:none!important;outline:0!important;background:none!important;font-weight:650;font-size:15px;min-height:44px;height:44px;padding:0 0 0 15px;margin:0;color:var(--d);width:auto;field-sizing:content;min-width:70px;max-width:230px}.pa-subs span button{border:0;background:none;color:var(--m);width:40px;height:44px;display:grid;place-items:center}
.pa-r .pp-go{margin-top:auto}.pa-mod{max-height:300px;overflow:auto;border:1px solid #dbe6f2;border-radius:14px;padding:6px 14px;margin-bottom:16px}.pp dialog .pa-mod label{display:flex;gap:10px;align-items:center;min-height:40px;margin:0;font-weight:550}.pa-mod b{display:block;margin:10px 0 2px;font-size:13.5px;color:var(--m)}.pa-mod input{width:19px;height:19px;min-height:0;margin:0;accent-color:var(--b)}
@media(max-width:800px){.pa-two{grid-template-columns:1fr;max-height:86vh;overflow:auto;min-height:0}.pa-l,.pa-r{overflow:visible;padding:26px 18px 12px;border:0}.pa-r{border-top:1px solid #e8eef5;padding-bottom:26px}.pp dialog.pa{padding:0}.pp-bar .pa-drop{flex:1 1 100%}.pa-drop .pa-pl{width:100%}.pa-cats{width:100%!important}.pp-bar .pa-pl:not(#paCat){flex:1 1 auto;min-width:0}.pp-bar .pa-pl select{width:100%;max-width:none}.pp-c .r .nm small{display:block;color:var(--m);font-size:13px}}
.pa-drop{position:relative}.pp button.pa-pl{padding:0 15px;gap:9px;font-size:14.5px;cursor:pointer}.pa-pl i{font-style:normal}.pa-pl b{font-size:15px;font-weight:650;color:var(--d);flex:1;text-align:left}.pa-cats{position:absolute;z-index:950;top:calc(100% + 8px);left:0;width:330px;max-height:min(640px,72vh);overflow:auto;background:#fff;border-radius:20px;box-shadow:0 18px 50px #0b1f3b33,0 0 0 1px #dbe6f2;padding:12px}.pa-cats p,.pa-h{color:#1162c0;font-weight:650;font-size:14px;margin:4px 10px 6px!important;letter-spacing:0}.pa-h{margin-top:14px!important}.pa-cats button{display:flex;gap:14px;align-items:center;width:100%;border:0;background:none;border-radius:14px;padding:4px 10px;min-height:54px;font-size:16px;font-weight:600;color:var(--d);text-align:left}.pa-cats button span:nth-child(2){flex:1}.pa-cats button:hover,.pa-cats [aria-selected=true]{background:#eef5fd}.pa-cats>button>svg:last-child:not(.pa-ic){color:#1162c0}.pa-cats hr{border:0;border-top:1px solid #e3ebf4;margin:9px 8px}.pa-cats .new{color:#1162c0}.pa-cats .new .pp-plus{width:44px;height:44px;border-radius:12px}
</style>
@includeWhen(!empty($data['more']), 'ra.prices._accessory_types_style')
@php
    $view = fn (string $v) => route('ra.prices.accessories', array_filter(['cat' => $data['mode'] === 'loose' ? 'none' : $data['cat'], 'sub' => $data['sub'], 'brand' => $data['brand'], 'model' => $data['model'], 'type' => empty($data['more']) ? 0 : $data['type'], 'add' => $data['add'] ?? '', 'q' => $q, 'view' => $v]));
    $url = fn (string $t) => route('ra.prices', ['tab' => $t] + array_filter(['type' => $data['type'], 'brand' => $data['brand']]));
@endphp
<div class="pp" id="pp">
<div class="pp-top"><h1>Prices</h1>
<nav class="pp-tabs" aria-label="Prices">
<a href="{{ $url('repairs') }}">Repairs</a>
<a href="{{ $url('buy') }}">Buy<small>Customers buy from you</small></a>
<a href="{{ $url('sell') }}">Sell<small>Customers sell to you</small></a>
<a href="{{ route('ra.prices.accessories') }}" aria-current="page">Accessories</a>
</nav>
<div class="pp-end">
@if($drive)<a class="pp-drive {{ $drive }} pp-d" href="{{ route('ra.google-drive') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 19a5 5 0 0 1-.6-9.96 6.5 6.5 0 0 1 12.2 1.5A4.3 4.3 0 0 1 17.7 19Z"/></svg>{{ $drive === 'on' ? 'In your Google Drive' : 'Connect Google Drive' }}</a>@endif
<form class="pp-find {{ $q !== '' ? 'has' : '' }}" method="GET" action="{{ route('ra.prices.accessories') }}" role="search"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6"/><path d="m13 13 5 5"/></svg><input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="Search" aria-label="Search your accessories"></form>
</div></div>
@if($data['cats'])
<div class="pp-bar{{ !empty($data['more']) && in_array($data['mode'], ['box', 'any'], true) && $data['sub'] ? ' pt-pair' : '' }}">
<div class="pa-drop"><button type="button" class="pa-pl on" id="paCat" aria-haspopup="listbox" aria-expanded="false" aria-label="Category"><i>Category</i><b></b><svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m3 5.500 5 5 5-5"/></svg></button><div class="pa-cats" id="paCats" role="listbox" aria-label="Categories" hidden></div></div>
<label class="pa-pl" id="paSubP"><span>Subcategory</span><select id="paSub" aria-label="Subcategory"></select></label><select id="paType" aria-label="Device type" hidden></select><select id="paBrand" aria-label="Brand" hidden></select><select id="paModel" aria-label="Model" hidden></select>
@if(\App\Services\Prices\RaFindAccessories::ready())<a class="pp-man" href="{{ route('ra.prices.accessories.find', array_filter(['brand' => $data['mode'] === 'model' ? $data['brand'] : 0, 'model' => $data['model']])) }}"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6"/><path d="m13 13 5 5"/></svg>Find accessories</a>@endif
<div class="pp-end"><button type="button" class="pp-text" id="paEdit"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 13.5 3 10.7 10.8 3l2.2 2.2L5.300 13Z"/></svg>Edit categories</button>
<nav class="pp-seg" aria-label="View">
<a href="{{ $view('table') }}" @if($data['view'] === 'table') aria-current="true" @endif><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="2" y="2.500" width="12" height="11" rx="2"/><path d="M2 6.500h12M6.500 6.500v7"/></svg>Table</a>
<a href="{{ $view('suggested') }}" @if($data['view'] === 'suggested') aria-current="true" @endif><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 13V9M8 13V3M13 13V6"/></svg>Suggested prices</a>
</nav></div></div>
@if(!empty($data['more']))<div id="paSort" hidden></div>@endif
<div id="ppBody" class="pp-card"><p style="padding:26px" class="pp-none">Loading your prices…</p></div>
<div id="ppPages"></div>
<p class="pp-hint"><span id="paHint"></span>@if(\App\Http\Controllers\RaPriceStockController::on(auth()->user())) Your website shows an accessory once it is in stock. <a href="{{ route('ra.price-stock', array_filter(['tab' => 'accessories', 'cat' => $data['cat'], 'brand' => $data['brand']])) }}">Set how many you have</a>@endif</p>
@else
<div class="pp-card" style="padding:34px 30px"><h2 style="font-size:22px;margin:0 0 8px;color:var(--d)">Start with these categories</h2><p class="pp-none" style="font-size:15px;margin:0 0 16px">You can rename, add or remove any of them.</p>
<p style="display:flex;flex-wrap:wrap;gap:9px;margin:0 0 22px">@foreach(empty($data['more']) ? array_column(config('ra_price_page.accessories'), 0) : array_keys(array_filter(\App\Services\Prices\RaAccessoryKinds::usual(), fn ($c) => $c['when'] === 'start')) as $n)<span class="pa-tag">{{ $n }}</span>@endforeach</p>
<form method="POST" action="{{ route('ra.prices.accessories.start') }}">@csrf<button class="pp-go">Use these categories</button></form>@if($data['loose'])<p class="pp-none" style="margin:14px 0 0">Your {{ $data['loose'] }} accessories are put into them by name. Prices stay the same, and the ones you publish show on your website in these categories.</p>@endif</div>
@endif
<div class="pp-pill" id="ppPill" role="status" hidden><span></span><a class="go" href="{{ route('ra.prices.accessories.check') }}">Check and go live</a></div>
<div class="pp-say" id="ppSay" role="alert"></div>
<dialog id="ppDlg" aria-label="Accessories"></dialog>
</div>
@if($data['cats'])
@php $boot = ['data' => $data, 'csrf' => csrf_token(), 'base' => route('ra.prices.accessories'), 'search' => url('/pos/prices/search/accessories'), 'models' => $models, 'addModel' => \App\Services\Prices\RaPriceModels::ready() ? url('/pos/prices/manage/models') : '', 'plugs' => array_keys(\App\Services\Prices\RaPriceAccessories::PLUGS)]; @endphp
<script type="application/json" id="ppData">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
@foreach(['ra-accessory-icons', 'ra-price-search'] as $js)<script src="{{ asset("js/$js.js") }}?v={{ @filemtime(public_path("js/$js.js")) }}" defer></script>
@endforeach
<script src="{{ asset('js/ra-prices-accessories.js') }}?v={{ @filemtime(public_path('js/ra-prices-accessories.js')) }}" defer></script>
@endif
@endsection
