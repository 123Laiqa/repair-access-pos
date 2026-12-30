@extends('ra.layout')
@section('title', 'Sort your accessories')
@section('topbar', 'Prices')
@section('content')
@include('ra.prices._style')
@include('ra.prices._accessory_style')
<style>
.ps-top{display:flex;align-items:center;gap:12px 20px;flex-wrap:wrap}.ps-top .pp-go{margin-left:auto;min-width:200px}.pp .ps-b{display:inline-flex;gap:9px;align-items:center;min-height:48px;border:1px solid var(--l);background:#fff;border-radius:99px;padding:0 20px;font-weight:650}.ps-sub{color:var(--m);font-size:16px;margin:12px 0 18px}
.ps-two{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,4fr);gap:20px;align-items:start}.ps-two.one{grid-template-columns:minmax(0,640px)}.ps-h{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:17px 24px;border-bottom:1px solid #e8eef5}.ps-h h2{font-size:17px;margin:0;letter-spacing:-.01em;color:var(--d)}.ps-h span{color:var(--m);font-size:14.5px}
.ps-g summary{display:flex;gap:16px;align-items:center;padding:12px 22px;min-height:68px;cursor:pointer;list-style:none;font-size:16px;font-weight:650;box-sizing:border-box}.ps-g summary::-webkit-details-marker{display:none}.ps-g summary>span{flex:1}.ps-g summary>svg:last-child{color:var(--m);transition:transform .15s}.ps-g[open] summary>svg:last-child{transform:rotate(90deg)}.ps-g+.ps-g{border-top:1px solid #edf2f8}.ps-g ul{list-style:none;margin:0;padding:0 24px 14px 82px;color:var(--m);max-height:300px;overflow:auto}.ps-g li{padding:5px 0;overflow-wrap:anywhere}
.ps-a{display:grid;grid-template-columns:minmax(0,1fr) 212px 172px;gap:10px 12px;align-items:center;padding:11px 20px 11px 22px;border-bottom:1px solid #edf2f8}.ps-a:last-child{border:0}.ps-a b{font-size:16px;font-weight:650;overflow-wrap:anywhere}.pp .ps-a select{width:100%;max-width:none;min-width:0}.pp .ps-a select.no{color:#1162c0;border-color:var(--b)}
#ps.none .pp-go,#ps.none::after{display:none}.ps-ok{list-style:none;margin:16px 0 0;padding:18px 24px;background:#def5e6;border-radius:18px;font-weight:600}.ps-ok li{display:flex;gap:12px;align-items:center;padding:6px 0}.ps-ok svg{color:#12805a}.ps-m{display:none}
@media(max-width:1100px){.ps-two{grid-template-columns:minmax(0,1fr)}}
@media(max-width:800px){.pp .ps-top{flex-wrap:nowrap;order:0}.pp .ps-b{width:48px;height:48px;padding:0;justify-content:center;border:0;box-shadow:0 2px 8px #1e44761c;flex:none}.ps-b span,.ps-d{display:none}.ps-m{display:inline}.ps-sub{order:1}.ps-g summary{min-height:60px;padding:8px 16px}.ps-g ul{padding-left:76px}.ps-h{padding:15px 18px}.ps-a{grid-template-columns:minmax(0,1fr) minmax(0,1fr);padding:11px 14px 11px 18px}.ps-a.known .c{display:none}.ps-a .v{grid-column:2}.ps-top .pp-go{position:fixed;z-index:900;left:16px;right:16px;bottom:calc(14px + env(safe-area-inset-bottom));margin:0}#ps::after{content:"";position:fixed;z-index:899;left:0;right:0;bottom:0;height:calc(78px + env(safe-area-inset-bottom));background:#fff;border-top:1px solid var(--l)}}
</style>
<div class="pp" id="ps">
<div class="ps-top"><a class="ps-b" href="{{ route('ra.prices.accessories') }}" aria-label="Back to prices"><svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3.500 5.500 8l4.500 4.500"/></svg><span>Back to prices</span></a><h1><span class="ps-d">Sort your accessories</span><span class="ps-m">Sort accessories</span></h1><button type="button" class="pp-go" id="psGo" disabled></button></div>
<p class="ps-sub"><span class="ps-d">Check it first. Nothing moves until you press the button.</span><span class="ps-m">Nothing moves until you press the button. Your prices stay the same.</span></p>
<div id="psBody"></div>
<div class="pp-say" id="ppSay" role="alert"></div>
</div>
@php $boot = ['data' => $data, 'models' => $models, 'csrf' => csrf_token(), 'base' => route('ra.prices.accessories')]; @endphp
<script type="application/json" id="psData">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
@foreach(['ra-accessory-icons', 'ra-price-sort'] as $js)<script src="{{ asset("js/$js.js") }}?v={{ @filemtime(public_path("js/$js.js")) }}" defer></script>
@endforeach
@endsection
