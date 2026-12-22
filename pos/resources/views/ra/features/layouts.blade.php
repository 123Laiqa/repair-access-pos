@extends('ra.layout')
@section('title', 'POS layout')
@section('topbar', 'POS layout')
@section('content')
<style>
.ly-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:14px;align-items:start;margin-top:18px}
.ly-card{border:1px solid #d6e0ea;border-radius:16px;background:#fff;padding:18px;margin:0}.ly-card.on{border-color:#2583eb;box-shadow:inset 0 0 0 1px #2583eb}
.ly-card h2{margin:0;font-size:18px;display:flex;justify-content:space-between;gap:10px;align-items:center}.ly-card p{margin:6px 0 12px;font-size:14px;color:#33475b}
.ly-now{font-size:12px;font-weight:700;color:#0f4f94;background:#eaf4ff;border-radius:8px;padding:4px 9px;white-space:nowrap}
.ly-menu{list-style:none;margin:0 0 14px;padding:10px;background:#f4f7fb;border-radius:12px;display:grid;gap:4px}.ly-menu li{background:#fff;border-radius:8px;padding:7px 11px;font-size:13.5px;font-weight:600;color:#122c49}
.ly-card fieldset{border:0;margin:0 0 14px;padding:0}.ly-card legend{font-weight:700;font-size:13.5px;padding:0;margin-bottom:6px}.ly-card fieldset label{display:flex;gap:8px;align-items:center;font-size:14px;font-weight:500;padding:5px 0}
.ly-card fieldset input{width:18px;height:18px;min-height:0;flex:0 0 18px;margin:0;padding:0}
.ly-card .btn{width:100%;justify-content:center}
</style>
<h1>POS layout</h1>
<p class="sub">Pick the menu your team works from. Stock, prices and sales stay as they are.@if($full) Your shop uses the full sidebar now; picking a layout switches it to the short one.@endif</p>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="ly-grid">
@foreach($cards as $key => $c)
@php $on = $key === $current; @endphp
<section class="ly-card {{ $on ? 'on' : '' }}" aria-label="{{ $c['name'] }}">
<h2>{{ $c['name'] }} @if($on)<span class="ly-now">In use</span>@endif</h2>
<p>{{ $c['for'] }}</p>
<ol class="ly-menu" aria-label="Menu">@foreach($c['menu'] as $m)<li>{{ $m }}</li>@endforeach</ol>
@if(!$on || $full)
<form method="POST" action="{{ route('ra.layouts.choose') }}">@csrf<input type="hidden" name="layout" value="{{ $key }}">
@if($c['on'])<fieldset><legend>Also switches on</legend>@foreach($c['on'] as $f => $n)<label><input type="checkbox" name="features[]" value="{{ $f }}" checked> {{ $n }}</label>@endforeach</fieldset>@endif
<button class="btn" type="submit">Use {{ $c['name'] }}</button></form>
@endif
</section>
@endforeach
</div>
<p class="muted" style="margin-top:18px">Changing layout never switches a feature off. You can do that in <a href="{{ route('ra.features.shop') }}">Plugins</a>.</p>
@endsection
