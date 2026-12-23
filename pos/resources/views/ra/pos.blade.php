@extends('ra.layout')
@section('title','POS Overview')
@section('topbar','Shop overview')
@section('content')
@php $raTwo = \App\Services\RaShopLayouts::for(auth()->user()); @endphp
@if($raTwo['two'])@include('ra.layouts2.home')@else

<style>
/* Overview counter actions (POS-08, 7 Dec 2026), redesigned 18 Dec 2026 at the owner's request: clearer icons, a visible
   start button, quick links underneath, and the same three actions, permissions and branch links as before. */
.ra-first{padding:22px 0 40px;min-height:calc(100vh - 230px);display:flex;flex-direction:column;justify-content:center}
.ra-first h1{margin:0 0 6px}.ra-first .sub{margin:0 0 20px}
.ra-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:20px}
.ra-action{position:relative;display:flex;flex-direction:column;gap:14px;min-height:230px;padding:24px;border:1px solid var(--edge);border-radius:22px;
  background:radial-gradient(120% 90% at 100% 0%,var(--tint) 0,#fff 58%);box-shadow:0 1px 2px #182f480f,0 10px 26px #182f4812;color:#172e43;
  overflow:hidden;transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease}
.ra-action:before{content:"";position:absolute;inset:0 0 auto 0;height:5px;background:var(--ink)}
.ra-action:hover,.ra-action:focus-within{transform:translateY(-3px);border-color:var(--ink);box-shadow:0 2px 4px #182f4812,0 18px 38px #182f4824}
.ra-action .top{display:flex;align-items:center;gap:14px}
.ra-action .ico{flex:none;display:grid;place-items:center;width:60px;height:60px;border-radius:18px;background:var(--ink);color:#fff;box-shadow:0 8px 18px var(--glow)}
.ra-action .ico svg{width:30px;height:30px}
.ra-action .main{color:inherit;text-decoration:none}
.ra-action .main:after{content:"";position:absolute;inset:0;z-index:1;border-radius:inherit}
.ra-action .main:focus-visible{outline:none}.ra-action:focus-within{outline:3px solid var(--ink);outline-offset:3px}
.ra-action strong{display:block;font-size:24px;line-height:1.15;letter-spacing:-.01em}
.ra-action p{margin:0;font-size:15px;color:#4c5e6b;line-height:1.45}
.ra-action .go{margin-top:auto;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.ra-action .start{display:inline-flex;align-items:center;gap:8px;padding:10px 16px;border-radius:999px;background:var(--ink);color:#fff;font-weight:700;font-size:15px}
.ra-action .start svg{width:16px;height:16px;transition:transform .18s ease}.ra-action:hover .start svg{transform:translateX(3px)}
.ra-action .acts{position:relative;z-index:2;display:flex;flex-direction:column;gap:8px;width:100%}.ra-action .start{justify-content:space-between;text-decoration:none}
.ra-action .start.alt{background:#fff;color:var(--ink);box-shadow:inset 0 0 0 1.5px var(--ink)}.ra-action .start:focus-visible{outline:3px solid var(--ink);outline-offset:2px}
.ra-action .quick{position:relative;z-index:2;display:flex;gap:10px;flex-wrap:wrap}
.ra-action .quick a{font-size:13px;font-weight:700;color:var(--ink);text-decoration:none;border-bottom:1px dashed currentColor}
.ra-action.off{filter:grayscale(.85);opacity:.7;box-shadow:none}.ra-action.off:hover{transform:none}
.ra-action.off .why{display:flex;align-items:center;gap:6px;font-size:14px;font-weight:700;color:#8a2b2b}
.ra-first .more{margin-top:26px;font-weight:700}
@media(max-width:900px){.ra-actions{grid-template-columns:1fr;gap:12px}.ra-action{min-height:0;padding:16px 18px;gap:10px}
  .ra-action .ico{width:46px;height:46px;border-radius:14px}.ra-action .ico svg{width:24px;height:24px}.ra-action strong{font-size:19px}
  .ra-action p{font-size:14px}.ra-first{min-height:0;padding:14px 0 26px}}
@media(prefers-reduced-motion:reduce){.ra-action,.ra-action .start svg{transition:none}.ra-action:hover,.ra-action:focus-within{transform:none}}
</style>
@php
    $raRetail = \App\Support\RaShopFeatures::states((int) auth()->user()->ra_shop_id);
    $raRole = auth()->user()->ra_role;
    $raBranch = \App\Support\RaActiveBranch::id(auth()->user());
    $raCounter = in_array($raRole, ['owner','manager','cashier'], true);
    $raQuick = fn (string $label, string $route, bool $when = true) => $when && Route::has($route) ? ['label' => $label, 'url' => route($route)] : null;
    $raIcons = [
        'in' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/><path d="M12 6.5v4M10 8.5h4"/></svg>',
        'out' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2"/><circle cx="10" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/></svg>',
        'repair' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a4 4 0 0 0 5 5L21 13l-8 8-3-3 6.7-6.7a4 4 0 0 1-5-5z"/><rect x="3" y="3" width="8" height="13" rx="2"/><path d="M6 13h2"/></svg>',
    ];
    // Owner, 22 Dec 2026: Stock In and Stock Out follow the shop type; switched-off features are left out, and an empty card is not shown.
    $raStock = \App\Support\RaOverviewStock::actions(auth()->user(), $raRetail, $raBranch);
    $raCards = [
        ['title' => 'Stock In', 'text' => $raStock['text']['in'], 'icon' => 'in', 'ink' => '#b45309', 'tint' => '#fff1db', 'edge' => '#f0dcc0', 'glow' => '#b4530940',
         'ok' => in_array($raRole, ['owner','manager'], true), 'why' => 'Owner or manager access needed', 'acts' => $raStock['in'],
         'quick' => [$raQuick('Inventory', 'ra.inventory', $raRetail['retail-stock']['enabled']), $raQuick('Products', 'ra.products', $raRetail['retail-catalogue']['enabled'])]],
        ['title' => 'Stock Out', 'text' => $raStock['text']['out'], 'icon' => 'out', 'ink' => '#047857', 'tint' => '#dcf5ea', 'edge' => '#c2e3d5', 'glow' => '#04785740',
         'ok' => $raCounter, 'why' => 'Counter access needed', 'acts' => $raStock['out'],
         'quick' => [$raQuick('Customers', 'ra.customers', $raRetail['retail-customers']['enabled'])]],
        ['title' => 'Book Repair', 'text' => 'Start a repair booking at the counter, with price, deposit and collection details.', 'icon' => 'repair', 'ink' => '#1d4ed8', 'tint' => '#e3edff', 'edge' => '#c9d8f2', 'glow' => '#1d4ed840',
         'ok' => $raCounter && $raRetail['retail-repairs']['enabled'], 'why' => $raRetail['retail-repairs']['enabled'] ? 'Counter access needed' : 'Repairs are switched off',
         'url' => route('ra.fast_repair', ['branch' => $raBranch]), 'cta' => 'Book a repair',
         'quick' => [$raQuick('Repair tickets', 'ra.repairs', $raRetail['retail-repairs']['enabled'])]],
    ];
    $raCards = array_values(array_filter($raCards, fn ($c) => !isset($c['acts']) || $c['acts']));
    foreach ($raCards as &$c) $c['acts'] ??= [['label' => $c['cta'], 'url' => $c['url']]];
    unset($c);
@endphp
@php $raHome = \App\Services\RaShopLayouts::for(auth()->user())['nav'] === 'home' ? array_filter(\App\Services\RaMenuPrefs::apply(auth()->user(), \App\Services\RaStarterMenus::topItems(auth()->user())), fn ($i) => $i['key'] !== 'overview') : []; @endphp
@if($raHome)
<style>.ra-home{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px;margin:0 0 8px}.ra-home a{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;min-height:138px;padding:16px;border:1px solid #d6e2ee;border-radius:18px;background:#fff;color:#122c49;font-weight:700;font-size:16px;text-align:center;box-shadow:0 6px 18px #182f480d}.ra-home a:hover{border-color:#2583eb;background:#f6faff}.ra-home a:focus-visible{outline:3px solid #1668c0;outline-offset:2px}.ra-home span{display:grid;place-items:center;width:52px;height:52px;border-radius:15px;background:#eaf4ff;color:#1567bd;font-size:24px}.ra-first{min-height:0!important;padding-top:26px}@media(max-width:480px){.ra-home{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.ra-home a{min-height:112px}}</style>
<nav class="ra-home" aria-label="Open a page">@foreach($raHome as $i)<a href="{{ $i['href'] }}"><span aria-hidden="true">{{ $i['icon'] }}</span>{{ $i['label'] }}</a>@endforeach</nav>
@endif
@if(in_array($raRole, ['owner','manager'], true) && \App\Services\Reports\RaShopDashboard::enabled((int) auth()->user()->ra_shop_id))@include('ra.dashboard._tabs')@endif
@if(\App\Support\RaSimpler::on())
@include('ra.simpler.overview')
@else
<section class="ra-first" aria-labelledby="ra-first-title">
    <h1 id="ra-first-title">Overview</h1>
    <p class="sub">What would you like to do?</p>
    <div class="ra-actions" role="group" aria-label="Counter actions">
    @foreach($raCards as $c)
        <div class="ra-action {{ $c['ok'] ? '' : 'off' }}" data-action-card style="--ink:{{ $c['ink'] }};--tint:{{ $c['tint'] }};--edge:{{ $c['edge'] }};--glow:{{ $c['glow'] }}">
            <div class="top"><span class="ico" aria-hidden="true">{!! $raIcons[$c['icon']] !!}</span>
            @if($c['ok'])<a class="main" href="{{ $c['acts'][0]['url'] }}"><strong>{{ $c['title'] }}</strong></a>@else<strong aria-disabled="true">{{ $c['title'] }}</strong>@endif</div>
            <p>{{ $c['text'] }}</p>
            <div class="go">
            @if($c['ok'])
                <div class="acts">@foreach($c['acts'] as $i => $a)<a class="start {{ $i ? 'alt' : '' }}" href="{{ $a['url'] }}">{{ $a['label'] }} <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>@endforeach</div>
                @php($q = array_values(array_filter($c['quick'])))
                @if($q)<nav class="quick" aria-label="{{ $c['title'] }} shortcuts">@foreach($q as $l)<a href="{{ $l['url'] }}">{{ $l['label'] }}</a>@endforeach</nav>@endif
            @else
                <span class="why"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>{{ $c['why'] }}</span>
            @endif
            </div>
        </div>
    @endforeach
    </div>
    <a href="#ra-today" class="more">View today’s bookings and sales ↓</a>
</section>
<div id="ra-today"></div>
@if(isset($today))@include('ra.partials.today_bookings_sales', ['today' => $today])@endif
    <div class="pagehead"><div><div class="eyebrow">Shop Workspace</div><h1>Welcome to {{ $shop->name }}</h1><p class="sub">Your daily operations, team and branch management in one place.</p></div><span class="pill approved">Account approved</span></div>
    <div class="grid">
        <div class="stat"><span class="stat-icon">⌂</span><div class="label">Active branches</div><strong>{{ $branchCount }}</strong><span class="hint">Connected to your shop</span></div>
        <div class="stat"><span class="stat-icon">♧</span><div class="label">Active accounts</div><strong>{{ $staffCount }}</strong><span class="hint">Including the shop owner</span></div>
        <div class="stat"><span class="stat-icon">✓</span><div class="label">Shop status</div><strong style="font-size:21px;margin-top:13px">Approved</strong><span class="hint">Your account is active</span></div>
        <div class="stat"><span class="stat-icon">◫</span><div class="label">Subscription</div><strong style="font-size:21px;margin-top:13px">Basic · Free</strong><span class="hint">Current POS foundation</span></div>
    </div>
    <div class="grid" style="margin-top:18px">
        @if($dailySalesPence !== null)
            <div class="stat"><span class="stat-icon">£</span><div class="label">Sales today</div><strong>£{{ number_format($dailySalesPence/100,2) }}</strong><span class="hint">Completed sales before refunds</span></div>
        @endif
        <div class="stat"><span class="stat-icon">◇</span><div class="label">Open repairs</div><strong>{{ $openRepairs }}</strong><span class="hint">Within your assigned branches</span></div>
        <div class="stat"><span class="stat-icon">♙</span><div class="label">Customers</div><strong>{{ $customerCount }}</strong><span class="hint">Shop-wide customer records</span></div>
    </div>
    <div class="card" style="margin-top:22px"><h2>Daily shop actions</h2><div class="quick">
    @if(in_array(auth()->user()->ra_role, ['owner','manager','cashier']) && $raRetail['retail-checkout']['enabled'])
        <a class="btn" href="{{ route('ra.checkout') }}">Open checkout →</a>
    @endif
    @if(in_array(auth()->user()->ra_role,['owner','manager','cashier']) && $raRetail['retail-repairs']['enabled'])
    <a class="btn" href="{{ route('ra.fast_repair') }}">＋ New Repair Booking →</a>
    @endif
    @if($raRetail['retail-repairs']['enabled'])<a class="btn soft" href="{{ route('ra.repairs') }}">Repair tickets →</a>@endif
    @if($raRetail['retail-customers']['enabled'])<a class="btn soft" href="{{ route('ra.customers') }}">Customers →</a>@endif
    @if($raRetail['retail-catalogue']['enabled'])<a class="btn soft" href="{{ route('ra.products') }}">Products →</a>@endif
    @if(in_array(auth()->user()->ra_role, ['owner','manager']))
        @if($raRetail['retail-stock']['enabled'])<a class="btn soft" href="{{ route('ra.inventory') }}">Inventory →</a>@endif
        @if($raRetail['retail-support']['enabled'])<a class="btn soft" href="{{ route('ra.support') }}">Support →</a>@endif
    @endif
</div><p class="tiny">Checkout records cash or card and bank payments already received through an external provider.</p></div>
<div class="feature" style="margin-top:22px"><b>Build your shop workspace</b><p class="sub">Add locations, create staff access and set up your team before importing products and repairs.</p><div class="quick"><a href="{{ route('ra.branches') }}" class="btn">Manage branches →</a>@if(auth()->user()->ra_role === 'owner')<a href="{{ route('ra.staff') }}" class="btn soft">Manage staff →</a>@endif</div></div>
    <div class="grid two"><div class="card"><h2>Retail tools</h2><p>Customers, products and branch inventory</p><p>Recorded sales, receipts, returns and linked replacement sales</p><p>Cash movements, till reconciliation and reports</p></div>
    @if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))
    <div class="card"><h2>Online card payments</h2><p class="muted">Review payment attempts and check whether new online payments are available.</p><a class="btn soft" href="{{ route('ra.stripe.payments.index') }}">Online payments</a>@if(auth()->user()->ra_role==='owner')<p><a href="{{ route('ra.stripe.settings') }}">Payment settings</a></p>@endif</div>
    @endif</div>
@endif
@endif
@endsection
