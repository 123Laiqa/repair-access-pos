@extends('ra.layout')
@section('title','POS Overview')
@section('topbar','Shop overview')
@section('content')

<style>
.counter-deck{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:0 0 28px}
.counter-deck a{display:flex;flex-direction:column;align-items:flex-start;position:relative;padding:18px;min-width:0;border:1px solid var(--edge);border-radius:16px;background:linear-gradient(145deg,white 12%,var(--tint));box-shadow:0 3px 9px #182f4810;color:#172e43}
.counter-deck a:hover,.counter-deck a:focus-visible{border-color:var(--ink);box-shadow:0 4px 14px #182f4824}
.counter-deck a:focus-visible{outline:2px solid var(--ink);outline-offset:3px}
.counter-deck svg{width:40px;height:40px;box-sizing:border-box;padding:9px;color:var(--ink);background:var(--tint);border-radius:12px;margin-bottom:15px}
.counter-deck .jump{position:absolute;right:18px;top:20px;width:18px;height:18px;color:var(--ink);display:block}
.counter-deck .jump svg{display:block;width:18px;height:18px;padding:0;margin:0;background:transparent;border-radius:0;color:currentColor}
.counter-deck strong{font-size:19px;line-height:1.25}.counter-deck small{font-size:13px;color:#4c5e6b;line-height:1.45;margin-top:5px}
@media(max-width:1100px){.counter-deck{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:460px){.counter-deck{gap:8px}.counter-deck a{padding:12px}.counter-deck strong{font-size:16px}}
</style>
@php $raRetail = \App\Support\RaShopFeatures::states((int) auth()->user()->ra_shop_id); @endphp
@if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))
<nav class="counter-deck" aria-label="Counter shortcuts">
    @if($raRetail['retail-repairs']['enabled'])
    <a href="{{ route('ra.fast_repair') }}" style="--ink:#12568d;--tint:#eaf4ff;--edge:#c7dced">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m14 6 4 4 4-4a7 7 0 0 1-9 9l-6 6a2 2 0 0 1-3-3l6-6a7 7 0 0 1 8-9z"/></svg>
        <span class="jump" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M8 7h9v9"/></svg></span><strong>Book Repair</strong><small>Book a customer device for repair.</small>
    </a>
    @endif
@if(in_array(auth()->user()->ra_role,['owner','manager'],true) && $raRetail['retail-buyback']['enabled'])
    <a href="{{ route('ra.catalog.index',['tab'=>'intakes']) }}" style="--ink:#96500c;--tint:#fff2dd;--edge:#ead9be">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v11m-4-4 4 4 4-4M3 15v5h18v-5"/></svg>
        <span class="jump" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M8 7h9v9"/></svg></span><strong>Device In</strong><small>Buy a device from a customer.</small>
    </a>
@endif
    @if($raRetail['retail-checkout']['enabled'])
    <a href="{{ route('ra.checkout') }}" style="--ink:#146b51;--tint:#e6f6ee;--edge:#c5e0d4">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V4m-4 4 4-4 4 4M3 15v5h18v-5"/></svg>
        <span class="jump" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M8 7h9v9"/></svg></span><strong>Device Out</strong><small>Sell a device at checkout.</small>
    </a>
    @endif
    @if($raRetail['retail-checkout']['enabled'] && $raRetail['retail-accessories']['enabled'])
    <a href="{{ route('ra.checkout',['channel'=>'accessories']) }}" style="--ink:#684492;--tint:#f3edfc;--edge:#ded1ef">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 16v-4a8 8 0 0 1 16 0v4"/><rect x="3" y="12" width="5" height="8" rx="2"/><rect x="16" y="12" width="5" height="8" rx="2"/></svg>
        <span class="jump" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M8 7h9v9"/></svg></span><strong>Buy Accessories</strong><small>Sell accessories at checkout.</small>
    </a>
    @endif
</nav>
@endif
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
@endsection
