@extends('ra.layout')
@section('title', 'Repair prices')
@section('topbar', 'Repair prices')
@section('content')
@include('ra.repair-prices._style')
<style>
.rp-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:20px;margin:24px 0 14px}.rp .rp-b{position:relative;overflow:hidden;height:186px;padding:26px;font-size:21px;font-weight:700;letter-spacing:-.02em;color:var(--d)}.rp-b i{position:absolute;right:-34px;bottom:-60px;width:170px;height:170px;border-radius:50%}.rp-b svg{position:absolute;width:74px;right:22px;bottom:-44px;rotate:12deg}.rp-b svg.wide{width:110px;bottom:-8px;right:12px}
.rp .rp-m{display:flex;align-items:center;gap:18px;min-height:170px;font-size:17px;font-weight:700;color:var(--d);line-height:1.3}.rp-m svg.dev{width:54px;max-height:112px;flex:none}.rp-m .go{display:none}.rp-mid{text-align:center}.rp .rp-b:hover,.rp .rp-m:hover{box-shadow:0 14px 34px #1e447626}
@media(max-width:1000px){.rp-grid{grid-template-columns:repeat(3,1fr)}}
@media(max-width:800px){.rp-grid{grid-template-columns:1fr 1fr;gap:12px}.rp .rp-b{height:122px;padding:16px;font-size:18px}.rp-b svg{width:52px;right:14px;bottom:-34px}.rp-b svg.wide{width:78px}.rp-b i{width:116px;height:116px}.rp-grid.list{display:block;background:#fff;border-radius:22px;box-shadow:0 10px 30px #1e447612;padding:4px 18px}.rp .list .rp-m{box-shadow:none;border-radius:0;padding:12px 0;min-height:80px;border-bottom:1px solid var(--l)}.rp .list .rp-m:last-child{border:0}.list .dev{width:30px}.rp-m .go{display:block;margin-left:auto;width:14px;color:var(--m)}}
</style>
<div class="rp">
@if($brand !== '' || $q !== '')
<a class="rp-back" href="{{ route('ra.grid.repairs.find', ['type' => $type]) }}"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3 5 8l5 5"/></svg>Brands</a>
@else
<a class="rp-back" href="{{ route('ra.grid.repairs') }}"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3 5 8l5 5"/></svg>Price sheet</a>
@endif
<div class="rp-top"><h1>{{ $q !== '' ? 'Which one is it?' : ($brand === '' ? 'Which device is it?' : 'Which '.$brand.'?') }}</h1>@include('ra.repair-prices._search', ['to' => route('ra.grid.repairs.find')])</div>
@if($q === '' && $brand === '')
<nav class="rp-tabs" aria-label="Kind of device">@foreach($types as $k => $name)<a href="{{ route('ra.grid.repairs.find', ['type' => $k]) }}" @if($k === $type) aria-current="page" @endif>{{ $name }}</a>@endforeach</nav>
@if($brands->isEmpty())<p class="rp-card" style="margin-top:20px">There are no devices yet. Add them in <a href="{{ route('ra.catalog2.repairs') }}">Catalogue Management</a> first.</p>@endif
<div class="rp-grid">@foreach($brands as $n => $b)<a class="rp-card rp-b" href="{{ route('ra.grid.repairs.find', ['type' => $type, 'brand' => $b]) }}">{{ $b }}<i style="background:{{ ['#e3efff', '#fcece2', '#e2f2ed', '#eeebfd', '#fcf4dc', '#fceaee', '#e7edf5', '#e1f4fb'][$n % 8] }}"></i>@include('ra.repair-prices._device', ['n' => $n, 'type' => $type, 'dot' => $b !== 'iPhone', 'class' => in_array($type, ['laptop', 'console'], true) ? 'wide' : ''])</a>@endforeach</div>
@if($moreBrands)<p class="rp-mid"><a class="rp-link" href="{{ route('ra.grid.repairs.find', ['type' => $type, 'all' => 1]) }}">All other brands ›</a></p>@endif
@else
@if($models->isEmpty())<p class="rp-card">No model matches that. Check the spelling, or search for less of the name.</p>@else
<div class="rp-grid list">@foreach($models as $n => $m)<a class="rp-card rp-m" href="{{ route('ra.grid.repairs.model', ['id' => $m->id, 'from' => 'find']) }}">@include('ra.repair-prices._device', ['n' => $n, 'type' => $m->type, 'class' => 'dev', 'k' => $m->id, 'dot' => $m->brand !== 'iPhone'])<span>{{ $m->model }}</span><svg class="go" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg></a>@endforeach</div>@endif
@if($moreModels)<p class="rp-mid"><a class="rp-link" href="{{ route('ra.grid.repairs.find', array_filter(['type' => $type, 'brand' => $brand, 'q' => $q, 'all' => 1])) }}">{{ $q !== '' ? 'Show all' : 'Older '.$brand.($brand === 'iPhone' ? 's' : ' models') }} ›</a></p>@endif
@endif
</div>
@endsection
