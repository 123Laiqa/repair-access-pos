@extends('ra.layout')
@section('title', 'Manage Features')
@section('topbar', 'Manage Features')
@section('content')
<style>
.mf-search{max-width:420px;margin:0 0 14px}.mf-group h2{margin:22px 0 10px}.mf-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px}
.mf-item{border:1px solid var(--stroke,#d6e0ea);border-radius:14px;padding:14px;background:#fff;display:flex;flex-direction:column;gap:6px}.mf-item h3{margin:0;font-size:16px}
.mf-state{display:inline-block;font-size:12px;font-weight:700;border-radius:8px;padding:2px 8px}.mf-state.on{background:#e6f6ee;color:#146b51}.mf-state.off{background:#f3e7e7;color:#8a2b2b}.mf-state.plan{background:#eef2f6;color:#4c5e6b}
.mf-meta{font-size:12px;color:#4c5e6b}.mf-item form{margin-top:auto}
</style>
<h1>Manage Features</h1>
<p class="sub">Turn shop modules and their navigation on or off. Disabled pages also refuse direct access. Records stay saved. Only the shop owner can change these.</p>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="mf-search"><label for="mf-q" class="sr-only">Search features</label><input id="mf-q" type="search" placeholder="Search features" autocomplete="off"></div>
@foreach(\App\Support\RaShopFeatures::GROUPS as $group => $keys)
<section class="mf-group" data-mf-group>
<h2>{{ $group }}</h2>
<div class="mf-list">
@foreach($keys as $key)@continue(!isset($features[$key]))
@php($f = $features[$key])
@php($deps = \App\Support\RaShopFeatures::DEPENDS[$key] ?? [])
<article class="mf-item" data-mf-item data-mf-text="{{ strtolower($group.' '.$f['name'].' '.$f['description']) }}">
<h3>{{ $f['name'] }} @if(!$f['entitled'])<span class="mf-state plan">Outside your plan</span>@else<span class="mf-state {{ $f['enabled'] ? 'on' : 'off' }}">{{ $f['enabled'] ? 'On' : 'Off' }}</span>@endif</h3>
<p>{{ $f['description'] }}</p>
@if($deps)<p class="mf-meta">Needs: {{ collect($deps)->map(fn ($d) => \App\Support\RaShopFeatures::DEFINITIONS[$d]['name'] . (($features[$d]['enabled'] ?? false) ? '' : ' (off)'))->join(', ') }}</p>@endif
@if(in_array($key, \App\Support\RaShopFeatures::WIND_DOWN, true))<p class="mf-meta">When off: no new jobs can start; existing jobs and history stay available to finish.</p>@endif
<p class="mf-meta">Changed by: shop owner</p>
@if($f['entitled'])
<form method="POST" action="{{ route('ra.features.preference', $key) }}">@csrf
<input type="hidden" name="enabled" value="{{ $f['enabled'] ? '0' : '1' }}">
<button class="btn {{ $f['enabled'] ? 'light' : '' }} small" aria-label="Turn {{ $f['enabled'] ? 'off' : 'on' }} {{ $f['name'] }}">Turn {{ $f['enabled'] ? 'off' : 'on' }}</button></form>
@if($key === 'royal-mail' && $f['enabled'])<a href="{{ route('ra.royal-mail.settings') }}">Manage Royal Mail connection</a>@endif
@if($key === 'website-customer-receipts' && $f['enabled'])<a href="{{ route('ra.website.customer-emails') }}">Manage customer emails</a>@endif
@if($key === 'website-merchandising' && $f['enabled'])<a href="{{ route('ra.website.home-sections') }}">Manage Buy homepage</a>@endif
@else<p class="mf-meta">Contact your platform administrator for access. Your saved preference is {{ $f['preferred'] ? 'on' : 'off' }}.</p>@endif
</article>
@endforeach
@if($group === 'Delivery')
@foreach($services as $s)
<article class="mf-item" data-mf-item data-mf-text="{{ strtolower('delivery '.$s['name']) }}"><h3>{{ $s['name'] }} <span class="mf-state {{ $s['on'] ? 'on' : 'off' }}">{{ $s['on'] ? 'Offered' : 'Not offered' }}</span></h3>
<p class="mf-meta">Set in: {{ $s['where'] }}</p>@if(Route::has('ra.website.settings.services') && str_contains($s['where'], 'Services'))<a href="{{ route('ra.website.settings.services') }}">Open Services &amp; charges</a>@endif</article>
@endforeach
@endif
</div></section>
@endforeach
<p class="tiny" id="mf-none" hidden>No features match your search.</p>
<script>
(()=>{const q=document.getElementById('mf-q');q.addEventListener('input',()=>{const v=q.value.trim().toLowerCase();let any=false;
document.querySelectorAll('[data-mf-group]').forEach(g=>{let shown=0;g.querySelectorAll('[data-mf-item]').forEach(i=>{const ok=!v||i.dataset.mfText.includes(v);i.hidden=!ok;if(ok)shown++;});g.hidden=!shown;if(shown)any=true;});
document.getElementById('mf-none').hidden=any;});})();
</script>
@endsection
