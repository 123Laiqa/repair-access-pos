@extends('ra.layout')
@section('title', 'Delivery Methods')
@section('topbar', 'Delivery Methods')
@section('content')
<style>
.dhub{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:14px}
.dcard{position:relative;border:1px solid var(--stroke,#d6e0ea);border-radius:14px;background:#fff;padding:16px 16px 14px;display:flex;flex-direction:column;gap:8px}
.dcard.off{background:#f7f9fb}
.dcard-top{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}
.dcard-icon{font-size:24px;line-height:1}
.dcard h2{font-size:17px;margin:0}.dcard h2 a{color:inherit;text-decoration:none}.dcard h2 a:hover,.dcard h2 a:focus-visible{text-decoration:underline}
.dcard p{margin:0;color:#4c5e6b;font-size:14px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.dcard-foot{display:flex;justify-content:space-between;align-items:center;margin-top:auto;gap:8px}
.dcard-help{display:inline-grid;place-items:center;width:28px;height:28px;border-radius:50%;border:1px solid #c9d6e2;font-weight:800;text-decoration:none;color:#12568d}
.dcard-toggle button{border:1px solid #c9d6e2;border-radius:999px;padding:4px 12px;background:#fff;cursor:pointer;font-weight:700}
.dcard-toggle button[aria-pressed="true"]{background:#e6f6ee;border-color:#8fcdb3;color:#146b51}
.dcard-core{font-size:12px;color:#4c5e6b}
</style>
<div class="pagehead"><div><h1>Delivery Methods</h1><p class="sub">How your customers get their orders and repairs to and from you. Open a card to set it up, or press ? for a guide.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }} @if(session('features_link'))<a href="{{ route('ra.features.shop') }}">See all features in Manage Features</a>@endif</div>@endif
<div class="dhub">
@foreach($cards as $c)
<section class="dcard {{ $c['on'] ? '' : 'off' }}" aria-labelledby="dcard-{{ $c['slug'] }}">
  <div class="dcard-top"><span class="dcard-icon" aria-hidden="true">{{ $c['icon'] }}</span>
  @if($c['toggle'])
  <form class="dcard-toggle" method="POST" action="{{ route('ra.features.preference', $c['feature']) }}">@csrf
    <input type="hidden" name="enabled" value="{{ $c['on'] ? 0 : 1 }}"><input type="hidden" name="return" value="delivery-methods">
    <button type="submit" aria-pressed="{{ $c['on'] ? 'true' : 'false' }}" aria-label="{{ $c['title'] }}: {{ $c['on'] ? 'on, press to switch off' : 'off, press to switch on' }}">{{ $c['on'] ? 'On' : 'Off' }}</button>
  </form>
  @elseif(!$c['feature'])<span class="dcard-core">Always available</span>@endif
  </div>
  <h2 id="dcard-{{ $c['slug'] }}">@if($c['url'])<a href="{{ $c['url'] }}">{{ $c['title'] }}</a>@else{{ $c['title'] }}@endif</h2>
  <p>{{ $c['text'] }}</p>
  <div class="dcard-foot">@if($c['url'])<a class="btn small soft" href="{{ $c['url'] }}">Open</a>@else<span></span>@endif
  <a class="dcard-help" href="{{ route('ra.hub.delivery.guide', $c['slug']) }}" aria-label="Guide: {{ $c['title'] }}" title="Guide">?</a></div>
</section>
@endforeach
</div>
<p class="tiny">Switching a feature off keeps its records and settings. Features your shop depends on can't be switched off here.</p>
@endsection
