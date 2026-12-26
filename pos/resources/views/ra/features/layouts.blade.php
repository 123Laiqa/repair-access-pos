@extends('ra.layout')
@section('title', 'POS layout')
@section('topbar', 'POS layout')
@section('content')
<style>
.ly-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(270px,100%),1fr));gap:14px;align-items:start;margin-top:18px}
.ly-card{border:1px solid #d6e0ea;border-radius:16px;background:#fff;padding:18px;margin:0}.ly-card.on{border-color:#2583eb;box-shadow:inset 0 0 0 1px #2583eb}
.ly-card h2{margin:0;font-size:18px;display:flex;justify-content:space-between;gap:10px;align-items:center}.ly-card p{margin:6px 0 12px;font-size:14px;color:#33475b}
.ly-now{font-size:12px;font-weight:700;color:#0f4f94;background:#eaf4ff;border-radius:8px;padding:4px 9px;white-space:nowrap}
.ly-menu{list-style:none;margin:0 0 14px;padding:10px;background:#f4f7fb;border-radius:12px;display:grid;gap:4px}.ly-menu li{background:#fff;border-radius:8px;padding:7px 11px;font-size:13.5px;font-weight:600;color:#122c49}
.ly-card fieldset{border:0;margin:0 0 14px;padding:0}.ly-card legend{font-weight:700;font-size:13.5px;padding:0;margin-bottom:6px}.ly-card fieldset label{display:flex;gap:8px;align-items:center;font-size:14px;font-weight:500;padding:5px 0}
.ly-card fieldset input{width:18px;height:18px;min-height:0;flex:0 0 18px;margin:0;padding:0}
.ly-card[hidden]{display:none}.ly-pic{display:block;width:100%;height:auto;border-radius:10px;margin-bottom:13px}.ly-card details{margin:0 0 12px;font-size:14px}.ly-card summary{cursor:pointer;font-weight:700;color:#1567bd;padding:6px 0}
.ly-find{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:16px}.ly-find label{font-weight:700;margin:0}.ly-find input{width:min(320px,100%)}.ly-find div{display:flex;flex-wrap:wrap;gap:7px}.ly-find button{border:1px solid #c9d6e3;background:#fff;border-radius:9px;padding:10px 13px;font:inherit;font-weight:700;font-size:13.5px;color:#102641;cursor:pointer}.ly-find button[aria-pressed="true"]{border-color:#2583eb;background:#eaf4ff;color:#0f4f94}
.ly-card .btn{width:100%;justify-content:center}
</style>
<h1>POS layout</h1>
<p class="sub">Pick the screen arrangement your team knows. The small drawing shows where the menu, products and basket sit. Stock, prices and sales stay as they are.@if($full) Your shop uses the full sidebar now; picking a layout switches it to the short one.@endif</p>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@if($old)<div class="notice" style="margin-top:14px"><b>{{ $cards[$current]['name'] }} has a new version.</b> Buttons, menu and pages sit in different places. Your shop keeps the version it has until you change it.
<form method="POST" action="{{ route('ra.layouts.try') }}" style="display:inline-block;margin:10px 8px 0 0">@csrf<input type="hidden" name="layout" value="{{ $current }}"><button class="btn light">Try the new version</button></form><form method="POST" action="{{ route('ra.layouts.choose') }}" style="display:inline-block;margin-top:10px">@csrf<input type="hidden" name="layout" value="{{ $current }}"><button class="btn">Use the new version</button></form></div>@endif
@if($before)<div class="notice" style="margin-top:14px"><b>You can go back.</b> Before this, your shop used {{ config('ra_layouts.list.'.$before['layout'].'.name') }}{{ $before['custom'] ?? null ? ' with your own arrangement' : '' }}.
<form method="POST" action="{{ route('ra.layouts.back') }}" style="margin-top:10px">@csrf<button class="btn light">Go back to {{ config('ra_layouts.list.'.$before['layout'].'.name') }}</button></form></div>@endif
@if($arranged)<div class="notice" style="margin-top:14px"><b>Your shop has its own arrangement.</b> Another layout replaces the button order and basket side you set up. They are kept, not deleted.</div>@endif
<div class="ly-find"><label for="ly-q">Find a layout</label><input id="ly-q" type="search" placeholder="Name or what you need, e.g. board" autocomplete="off">
<div role="group" aria-label="Kind of shop">@foreach(['' => 'All', 'repair' => 'Repair shops', 'shop' => 'Counter sales'] as $k => $n)<button type="button" data-kind="{{ $k }}" aria-pressed="{{ $k === '' ? 'true' : 'false' }}">{{ $n }}</button>@endforeach</div>
<span id="ly-count" role="status">{{ count($cards) }} layouts</span></div>
<div class="ly-grid" id="ly-grid">
@foreach(array_replace([$current => null], $cards) as $key => $c)
@continue(!$c)
@php $on = $key === $current; @endphp
<section class="ly-card {{ $on ? 'on' : '' }}" aria-label="{{ $c['name'] }}" data-kind="{{ $c['type'] }}">
@include(($c['two'] ?? false) && !($on && $old) ? 'ra.layouts2._preview' : 'ra.features.layout_preview', ['l' => $on && $old ? \App\Services\RaShopLayouts::def($key, 1) : $c])
<h2>{{ $c['name'] }} @if($on)<span class="ly-now">In use</span>@endif</h2>
<p>{{ $c['for'] }}</p>
@if(!$on || $full)<form method="POST" action="{{ route('ra.layouts.choose') }}">@csrf<input type="hidden" name="layout" value="{{ $key }}">@endif
<details><summary>What changes</summary>
<b>Menu order</b><ol class="ly-menu" aria-label="Menu">@foreach($c['names'] as $m)<li>{{ $m }}</li>@endforeach</ol>
@if((!$on || $full) && $c['on'])<fieldset><legend>Can also switch on</legend>@foreach($c['on'] as $f => $n)<label><input type="checkbox" name="features[]" value="{{ $f }}"> {{ $n }}</label>@endforeach</fieldset>@endif
</details>
@if(!$on || $full)
@if($c['on'])<p class="tiny">Can also switch on {{ count($c['on']) }} {{ count($c['on']) === 1 ? 'feature' : 'features' }}. Tick them under What changes.</p>@endif
<button class="btn" type="submit">Use {{ $c['name'] }}</button></form>
@if(($c['two'] ?? false) && !$full)<form method="POST" action="{{ route('ra.layouts.try') }}" style="margin-top:8px">@csrf<input type="hidden" name="layout" value="{{ $key }}"><button class="btn light" type="submit">{{ $trying === $key ? 'Trying it now' : 'Try it on my screen' }}</button></form>@endif
@endif
</section>
@endforeach
</div>
<p class="muted" style="margin-top:18px">Changing layout never switches a feature off. You can do that in <a href="{{ route('ra.features.shop') }}">Plugins</a>.</p>
<script>
(()=>{const q=document.getElementById('ly-q'),cards=[...document.querySelectorAll('.ly-card')],kinds=[...document.querySelectorAll('.ly-find [data-kind]')];let kind='';
 const show=()=>{const t=q.value.toLowerCase().trim();let n=0;cards.forEach(c=>{const ok=(!kind||c.dataset.kind===kind)&&(!t||(c.querySelector('h2').textContent+' '+c.querySelector('p').textContent).toLowerCase().includes(t));c.hidden=!ok;if(ok)n++;});document.getElementById('ly-count').textContent=n?n+(n===1?' layout':' layouts'):'No layout matches';};
 q.addEventListener('input',show);kinds.forEach(b=>b.addEventListener('click',()=>{kind=b.dataset.kind;kinds.forEach(x=>x.setAttribute('aria-pressed',x===b?'true':'false'));show();}));})();
</script>
@endsection
