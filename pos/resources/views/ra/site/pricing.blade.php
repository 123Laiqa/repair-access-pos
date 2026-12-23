@extends('ra.site.layout')
@section('title','Pricing')
@section('content')
<section class="hero"><div class="wrap">
    <div class="eyebrow">Pricing</div>
    <h1>One simple plan</h1>
    <p class="lead">Try everything free for {{ $adv ? '30 days' : 'a month' }}. After that, one {{ $adv ? 'price per 30 days' : 'monthly price' }} per shop.</p>
</div></section>
<section class="block" style="padding-top:10px"><div class="wrap grid2">
    <div class="card">
        <h3>Repair Access POS</h3>
        <div class="price">{{ $price }} <small>{{ $adv ? 'per 30 days' : 'a month' }}</small></div>
        @if($adv)
        <p id="adv-pricing">30 days free. If you start today: cancel by <b>{{ $adv['no_charge_until']->format('j F Y') }}</b> and pay nothing; otherwise {{ $price }} is collected on <b>{{ $adv['first_collect']->format('j F Y') }}</b> in advance for {{ $adv['first_period_start']->format('j F Y') }} to {{ $adv['first_period_end']->format('j F Y') }}, refunded if you cancel by {{ $adv['trial_end']->format('j F Y') }}. Later periods are collected 10 days before they start; after the trial, cancelling needs 30 days' notice.</p>
        @else
        <p>First month free. If you start today, your first payment would be on <b>{{ $firstCharge->format('j F Y') }}</b>.</p>
        @endif
        <ul class="ticks"><li>Repairs, till, stock, trade-ins and customers</li><li>All your branches and staff</li><li>Use it in your browser on our address, no domain needed</li><li>Cancel before your first payment and pay nothing</li></ul>
        <a class="btn" href="{{ route('ra.trial.form') }}">Start free trial</a>
    </div>
    <div class="card">
        <h3>Shop website (optional)</h3>
        @php $webPrice = \App\Services\RaSalesSite::price((int) \App\Services\RaCommercialSettings::get('website_price_pence')); @endphp
        @if(\App\Services\RaFreeLicences::freeMode())
        <div class="price">Free <small>if you join now, normally {{ $webPrice }}</small></div>
        <p class="small">Includes one standard design. Premium designs cost extra.</p>
        @else
        <div class="price">{{ $webPrice }} <small>one-off</small></div>
        @endif
        <p>A website for your shop, connected to your POS. The price includes hosting and maintenance for the first year.</p>
        <ul class="ticks"><li>Repair bookings and online orders go straight to POS</li><li>Set up when you are ready, not part of the trial</li></ul>
        <p class="small">Prices after the first year will be confirmed before you buy.</p>
    </div>
</div></section>
@endsection
