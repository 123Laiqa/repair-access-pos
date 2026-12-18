@extends('ra.layout')
@section('title', 'Manage Features')
@section('topbar', 'Manage Features')
@section('content')
<style>
.mf-search{max-width:420px;margin:14px 0}.mf-item[hidden],.mf-group[hidden]{display:none!important}.mf-group h2{margin:22px 0 10px}.mf-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px}
.mf-item{border:1px solid var(--stroke,#d6e0ea);border-radius:14px;padding:14px;background:#fff;display:flex;flex-direction:column;gap:6px}.mf-item h3{margin:0;font-size:16px}
.mf-state{display:inline-block;font-size:12px;font-weight:700;border-radius:8px;padding:2px 8px}.mf-state.on{background:#e6f6ee;color:#146b51}.mf-state.off{background:#f3e7e7;color:#8a2b2b}.mf-state.plan{background:#eef2f6;color:#4c5e6b}
.mf-meta{font-size:12px;color:#4c5e6b}.mf-item form{margin:0}
.mf-tree{display:flex;flex-direction:column;gap:10px}.mf-head{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}.mf-head h3{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.mf-item p{margin:0}.mf-children{margin:10px 0 0 18px;padding-left:14px;border-left:3px solid #e3eaf2;display:flex;flex-direction:column;gap:10px}
.mf-children>summary{cursor:pointer;font-weight:700;color:#1668c0;font-size:13px;margin-left:-14px;padding-left:14px}.mf-state.paused{background:#fff4dc;color:#7a5410}
mark.mf-hit{background:#fff1a8;padding:0 2px;border-radius:3px}
</style>
<h1>Manage Features</h1>
@if($aiFeatureChat ?? false)
<a class="btn secondary" href="{{ route('ra.ai-feature-chat.index') }}">Open POS AI chat</a>
@endif
<p class="sub">Turn shop modules and their navigation on or off. Disabled pages also refuse direct access. Records stay saved. Only the shop owner can change these.</p>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@php $raHiddenMenu = \App\Services\RaMenuPrefs::canEdit(auth()->user()) ? \App\Services\RaMenuPrefs::hiddenFor(auth()->user()) : []; @endphp
@if($raHiddenMenu)
<section class="mf-item" aria-labelledby="mf-menu-h" style="margin:14px 0">
<h2 id="mf-menu-h" style="margin:0;font-size:17px">Menu buttons you switched off</h2>
<p class="mf-meta">Switched off from the menu's Edit button. Show one again to put it back in the menu.</p>
@foreach($raHiddenMenu as $k => $label)
<form method="POST" action="{{ route('ra.menu.show') }}" style="display:flex;gap:10px;align-items:center">@csrf<input type="hidden" name="key" value="{{ $k }}"><span>{{ $label }}</span><button class="btn secondary" type="submit">Show in menu</button></form>
@endforeach
</section>
@endif
@if(\Illuminate\Support\Facades\Schema::hasTable('ra_shop_trade_settings'))
<section class="mf-item" aria-labelledby="mf-trade-h" style="margin:14px 0">
<h2 id="mf-trade-h" style="margin:0;font-size:17px">What you mainly sell</h2>
<p class="mf-meta">Sets the Parts, Accessories and Device sales switches in one step. It does not change repairs, stock, prices or past sales, and you can change each switch afterwards.</p>
<div style="display:flex;gap:10px;flex-wrap:wrap">
@foreach(\App\Services\RaTradeLines::PRESETS as $pk => $pr)
<form method="post" action="{{ route('ra.features.trade_preset') }}">@csrf<input type="hidden" name="preset" value="{{ $pk }}">
<button class="btn {{ ($tradePreset ?? null) === $pk ? '' : 'secondary' }} small" type="submit" @if(($tradePreset ?? null) === $pk) aria-current="true" @endif>{{ $pr['name'] }}</button></form>
@endforeach
</div>
@if($tradePreset ?? null)<p class="mf-meta">Current setup: {{ \App\Services\RaTradeLines::PRESETS[$tradePreset]['name'] }}.</p>@endif
</section>
@endif
<div class="mf-search"><label for="mf-q" class="sr-only">Search features</label><input id="mf-q" type="search" placeholder="Search features" autocomplete="off"></div>
@php
  $F = \App\Support\RaShopFeatures::class;
  // Display tree: a sub-feature sits under the first feature it needs in the same group.
  $parentOf = [];
  foreach ($F::GROUPS as $g => $ks) foreach ($ks as $k) { $p = collect($F::DEPENDS[$k] ?? [])->first(fn ($d) => in_array($d, $ks, true)); if ($p) $parentOf[$k] = $p; }
  $childrenOf = collect($parentOf)->groupBy(fn ($p) => $p, true)->map(fn ($c) => $c->keys()->all())->all();
@endphp
@foreach($F::GROUPS as $group => $keys)
<section class="mf-group" data-mf-group>
<h2>{{ $group }}</h2>
<div class="mf-tree">
@foreach($keys as $key)@continue(!isset($features[$key]) || isset($parentOf[$key]))
@include('ra.features.partials.row', ['key' => $key, 'depth' => 0])
@endforeach
@if($group === 'Delivery')
@foreach($services as $s)
<article class="mf-item" data-mf-item data-mf-text="{{ strtolower('delivery '.$s['name']) }}"><div class="mf-head"><h3>{{ $s['name'] }} <span class="mf-state {{ $s['on'] ? 'on' : 'off' }}">{{ $s['on'] ? 'Offered' : 'Not offered' }}</span></h3></div>
<p class="mf-meta">Set in: {{ $s['where'] }}</p>@if(Route::has('ra.website.settings.services') && str_contains($s['where'], 'Services'))<a href="{{ route('ra.website.settings.services') }}">Open Services &amp; charges</a>@endif</article>
@endforeach
@endif
</div></section>
@endforeach
<p class="tiny" id="mf-none" hidden>No features match your search.</p>
<script>
(() => {
  const q = document.getElementById('mf-q'), none = document.getElementById('mf-none');
  const opened = new Set();
  q.addEventListener('input', () => {
    const v = q.value.trim().toLowerCase(); let any = false;
    // Search only shows and hides rows; it never changes a setting.
    document.querySelectorAll('[data-mf-group]').forEach(g => {
      let shown = 0;
      g.querySelectorAll('[data-mf-item]').forEach(i => { i.dataset.mfHit = (!v || i.dataset.mfText.includes(v)) ? '1' : '0'; });
      g.querySelectorAll('[data-mf-item]').forEach(i => {
        const hitSelf = i.dataset.mfHit === '1', hitBelow = !!i.querySelector('[data-mf-item][data-mf-hit="1"]');
        const show = !v || hitSelf || hitBelow; i.hidden = !show; if (show && !i.parentElement.closest('[data-mf-item]')) shown++;
        const kids = i.querySelector(':scope > details.mf-children');
        if (kids) { if (v && hitBelow) { if (!kids.open) { kids.open = true; opened.add(kids); } } else if (!v && opened.has(kids)) { kids.open = false; opened.delete(kids); } }
      });
      g.hidden = !shown; if (shown) any = true;
    });
    none.hidden = any;
  });
})();
</script>
@endsection
