@extends('ra.layout')
@section('title', 'All pages')
@section('topbar', 'All pages')
@section('content')
<style>.ap-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(230px,100%),1fr));gap:4px 18px}.ap-grid a{display:flex;align-items:center;min-height:40px;padding:4px 8px;border-radius:8px;color:inherit;text-decoration:none;font-weight:600;overflow-wrap:anywhere}
.ap-grid a:hover,.ap-grid a:focus-visible{background:#e8f0f7;color:#12568d}.ap-grid a[hidden]{display:none}</style>
<div class="pagehead"><div><h1>All pages</h1><p class="sub">Every page you can open, {{ $count }} in all.</p></div></div>
<div class="field" style="max-width:460px"><label for="ap-find">Find a page</label><input id="ap-find" type="search" autocomplete="off" placeholder="{{ auth()->user()->ra_role === 'super_admin' ? 'e.g. Billing' : 'e.g. Return policy' }}"></div>
@foreach($groups as $group => $items)
<section class="card" data-ap-group><h2>{{ $group }}</h2><div class="ap-grid">
@foreach($items as $i)<a href="{{ $i['url'] }}" data-words="{{ mb_strtolower($i['label'].' '.$i['words'].' '.$group) }}">{{ $i['label'] }}</a>@endforeach
</div></section>
@endforeach
<p class="muted" id="ap-none" role="status" hidden>No page matches that.</p>
<script>(function(){var f=document.getElementById('ap-find');f.addEventListener('input',function(){var q=f.value.trim().toLowerCase().split(/\s+/),any=false;
document.querySelectorAll('[data-ap-group]').forEach(function(s){var n=0;s.querySelectorAll('a').forEach(function(a){var m=q.every(function(w){return a.dataset.words.indexOf(w)>-1});a.hidden=!m;if(m)n++});s.hidden=!n;if(n)any=true});
document.getElementById('ap-none').hidden=any})})();</script>
@endsection
