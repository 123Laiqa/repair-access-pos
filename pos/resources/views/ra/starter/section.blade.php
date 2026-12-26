@extends('ra.layout')
@section('title', $title)
@section('topbar', $title)
@section('content')
<style>.sm-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px}.sm-grid a{display:block;border:1px solid var(--stroke,#d6e0ea);border-radius:12px;padding:14px;background:#fff;color:inherit;text-decoration:none;font-weight:600}
.sm-grid a:hover,.sm-grid a:focus-visible{border-color:#12568d;box-shadow:0 4px 14px #182f4818}.sm-group{margin:22px 0 8px;font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#4c5e6b}</style>
<div class="pagehead"><div><h1>{{ $title }}</h1><p class="sub">{{ $intro }}</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($section === 'trade' && in_array(auth()->user()->ra_role, ['owner', 'manager'], true) && \Illuminate\Support\Facades\Route::has('ra.trade-invites.index') && \App\Services\RaTradeInvites::enabled() && \App\Services\RaTradeInvites::isTrader((int) auth()->user()->ra_shop_id))
{{-- Owner, 19 Dec call: an obvious "Invite a shop" button at the top of Trade Orders. --}}
<div class="actions" data-trade-invite style="margin:0 0 18px;gap:10px;flex-wrap:wrap"><a class="btn" href="{{ route('ra.trade-invites.index') }}#invite">✉ Invite a shop</a></div>
@endif
@if($section === 'stock')
@if(\App\Support\RaSimpler::on() && in_array(auth()->user()->ra_role, ['owner', 'manager'], true) && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-stock'))
<nav class="actions" aria-label="Stock jobs" style="margin:0 0 18px;gap:10px;flex-wrap:wrap">@if(\App\Http\Controllers\RaPriceStockController::on(auth()->user()))<a class="btn" href="{{ route('ra.price-stock') }}">Add phones and accessories</a> @endif<a class="btn" href="{{ config('ra_pos_tools.stock_wizard') ? route('ra.stock-wizard') : route('ra.inventory').'#adjust-stock' }}">Receive stock</a><a class="btn soft" href="{{ route('ra.inventory') }}#adjust-stock">Adjust stock</a><a class="btn soft" href="{{ route('ra.stock.index') }}#branch-transfer">Transfer stock</a></nav>
@endif
@php $raCat = collect(\App\Services\RaStarterMenus::section(auth()->user(), 'catalogue'))->keyBy('path'); @endphp
@if($raCat->isNotEmpty())
{{-- Owner, 19 Dec call: Catalogue management and Device types, Brands & Models as buttons at the top of Stock. --}}
<div class="actions" data-stock-catalogue style="margin:0 0 18px;gap:10px;flex-wrap:wrap">
@if($raCat->has('/pos/catalog-manager'))<a class="btn" href="{{ $raCat['/pos/catalog-manager']['href'] }}">▧ Catalogue management</a>@endif
@if($raCat->has('/pos/catalog-manager/devices'))<a class="btn light" href="{{ $raCat['/pos/catalog-manager/devices']['href'] }}">▣ Device types, Brands &amp; Models</a>@endif
</div>
@endif
@endif
@if(\App\Support\RaSimpler::on() && $section === 'trade' && $links !== [])
@php
    $trBy = collect($links)->keyBy('path');
    $trTop = array_values(array_filter([
        ['Buy wholesale', 'Parts, accessories and phones from other shops', $trBy['/pos/wholesale/marketplace']['href'] ?? $trBy['/pos/wholesale/catalogue']['href'] ?? $trBy['/pos/trade-buying']['href'] ?? null],
        ['Find a repair provider', 'Send a repair to another shop', $trBy['/pos/trade/providers']['href'] ?? null],
        ['My trade jobs', 'Repairs you sent or received', $trBy['/pos/trade/jobs']['href'] ?? null]], fn ($t) => $t[2]));
    if (auth()->user()->ra_role === 'technician') $trTop = array_reverse($trTop);
    $trName = ['PO / GRN Handoff' => 'Purchase order and goods received handoff'];
    $trGroup = fn (string $p) => match (true) {
        (bool) preg_match('#disput|reconcil|fee-|/terms|reviews#', $p) => 'Money, problems and feedback',
        (bool) preg_match('#wholesale/(supplier|apply)|trade-supplier|invited-shops|trade-website#', $p) => 'Selling to other shops',
        (bool) preg_match('#grn|intake|handoff|po-readiness|supplier-alerts#', $p) => 'Incoming stock',
        str_starts_with($p, '/pos/wholesale') || str_starts_with($p, '/pos/trade-buying') => 'Buying',
        default => 'Trade repairs' };
    $links = collect($links)->reject(fn ($l) => in_array($l['href'], array_column($trTop, 2), true))->map(fn ($l) => ['group' => $trGroup($l['path']), 'text' => $trName[$l['text']] ?? $l['text']] + $l)
        ->sortBy(fn ($l) => array_search($l['group'], ['Buying', 'Trade repairs', 'Incoming stock', 'Selling to other shops', 'Money, problems and feedback'], true))->values()->all();
@endphp
@include('ra.simpler.trade')
@endif
@if(\App\Support\RaSimpler::on() && $section === 'marketing' && in_array(auth()->user()->ra_role, ['owner', 'manager'], true))
@php $mkBy = collect($links)->keyBy('path'); $mkTop = array_values(array_filter([isset($mkBy['/pos/marketing']) ? ['Open marketing', $mkBy['/pos/marketing']['href']] : null, isset($mkBy['/pos/discounts']) ? ['Discounts', $mkBy['/pos/discounts']['href']] : null])); $links = $mkBy->except(['/pos/marketing', '/pos/discounts'])->values()->all(); @endphp
@if($mkTop)<nav class="actions" aria-label="Start here" style="gap:10px;margin:0 0 18px;flex-wrap:wrap">@foreach($mkTop as $i => [$t, $u])<a class="btn {{ $i ? 'soft' : '' }}" href="{{ $u }}">{{ $t }}</a>@endforeach</nav>@endif
@if($channels !== null && $mkTop && $mkTop[0][0] === 'Open marketing')<p class="muted">Your Google and social pages, and whether each is connected, are inside Open marketing.</p>@php $channels = null; @endphp@endif
@endif
@if($channels !== null)
@include('ra.marketing._channels', ['connections' => $channels, 'socialOn' => \App\Services\RaMarketing::socialOn(), 'isOwner' => auth()->user()->ra_role === 'owner'])
@endif
@if($links === [])
<div class="card"><p>Nothing here yet. Pages appear here when they're switched on in Plugins and your role can open them.</p></div>
@else
@if(count($links) > 12)
<div class="field" style="max-width:420px"><label for="sm-find">Find a page</label><input id="sm-find" type="search" autocomplete="off" placeholder="e.g. Branches" data-sm-find></div>
@endif
@foreach(collect($links)->groupBy('group') as $group => $items)
<section data-sm-section><h2 class="sm-group">{{ $group }}</h2><div class="sm-grid">
@foreach($items as $l)<a href="{{ $l['href'] }}" data-sm-item>{{ $l['text'] }}</a>@endforeach
</div></section>
@endforeach
<p class="muted" data-sm-none hidden>No page matches that.</p>
@endif
@if($section === 'settings' && $style !== null && auth()->user()->ra_role === 'owner')
<div class="card" style="margin-top:24px"><h2>Sidebar</h2>
@if($style === 'full')
<p class="muted">Your shop uses the full sidebar with every page listed. You can go back to the short starter sidebar. Nothing else changes.</p>
<form method="POST" action="{{ route('ra.starter.style') }}">@csrf<input type="hidden" name="starter" value="1"><button class="btn light" type="submit">Use the starter sidebar</button></form>
@else
<p class="muted">Your shop uses the short starter sidebar. You can switch to the full sidebar with every page listed, and switch back here at any time. Nothing else changes.</p>
<form method="POST" action="{{ route('ra.starter.style') }}">@csrf<input type="hidden" name="starter" value="0"><button class="btn light" type="submit">Use the full sidebar</button></form>
@endif
</div>
@endif
<script>(function(){var f=document.querySelector('[data-sm-find]');if(!f)return;f.addEventListener('input',function(){var q=f.value.trim().toLowerCase(),any=false;
document.querySelectorAll('[data-sm-section]').forEach(function(s){var shown=0;s.querySelectorAll('[data-sm-item]').forEach(function(a){var m=!q||a.textContent.toLowerCase().indexOf(q)>-1;a.hidden=!m;if(m)shown++;});s.hidden=!shown;if(shown)any=true;});
document.querySelector('[data-sm-none]').hidden=any;});})();</script>
@endsection
