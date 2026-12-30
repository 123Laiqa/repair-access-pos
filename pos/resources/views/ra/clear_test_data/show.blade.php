@extends('ra.layout')
@section('title','Clear test data: '.$shop->name)
@section('topbar','Clear test data')
@section('content')
@php $n = fn ($k) => number_format($now[$k]); @endphp
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route('ra.admin.clear-test-data') }}">Clear test data</a></div><h1>{{ $shop->name }}</h1>
<p class="sub">Only this shop is touched. Nothing is cleared until you press the button.</p></div></div>

<div class="card" id="there-now"><h2>In this shop now</h2>
<p>{{ $n('sales') }} sales, {{ $n('repairs') }} repairs, {{ $n('bookings') }} repair bookings, {{ $n('web') }} website orders and requests, {{ $n('bought') }} devices bought, {{ $n('chats') }} chats.</p>
<p>{{ $n('products') }} products, {{ $n('phones') }} phones with their own IMEI, {{ $n('repair_prices') }} repair prices, {{ $n('device_prices') }} Buy and Sell prices.</p>
<p class="muted">@if($now['last'])Last order or repair: {{ \Carbon\CarbonImmutable::parse($now['last'])->setTimezone('Europe/London')->format('j F Y, H:i') }}.@else No orders or repairs yet.@endif</p></div>

@if($refused)
<div class="notice" id="clear-refused">{{ $refused }} Nothing here can be cleared.</div>
@else
<form method="POST" action="{{ route('ra.admin.clear-test-data.clear', $shop->id) }}" class="card" id="clear-form" data-clear autocomplete="off">@csrf
<style>[data-clear] .muted{font-weight:400}[data-clear] label b{font-size:15px}[data-clear] #clear-now{background:#b3261e;border-color:#b3261e;color:#fff}</style>
<h2>What do you want to clear?</h2>
<label style="display:flex;gap:12px;align-items:flex-start;padding:12px 0"><input type="radio" name="what" value="orders" required style="width:20px;min-height:20px;flex:none" @checked(old('what') === 'orders')>
<span><b>Just the orders</b><br><span class="muted">Sales, refunds, repairs, bookings, website orders, devices bought, till cash, estimates, gift cards and points. Stock numbers, stock history and prices stay as they are now.</span></span></label>
<label style="display:flex;gap:12px;align-items:flex-start;padding:12px 0"><input type="radio" name="what" value="all" style="width:20px;min-height:20px;flex:none" @checked(old('what') === 'all')>
<span><b>Orders, all the stock and prices</b><br><span class="muted">The same, plus every product, stock count, stock history, purchase order and price. The shop starts empty, and its website shows nothing for sale.</span></span></label>
<label style="display:flex;gap:12px;align-items:flex-start;padding:12px 0"><input type="checkbox" name="chats" value="1" style="width:20px;min-height:20px;flex:none" @checked(old('chats'))>
<span><b>Chats too</b><br><span class="muted">Website chats, messages to customers and to us{{ \App\Services\RaAppWeb::noEva() ? '' : ', and talks with Eva' }}.</span></span></label>
<p>These always stay: customers, staff and their sign-ins, branches, opening hours, settings, the website's design and words, suppliers, expenses, brands and models, and the shop's plan.</p>
<label for="shop-name">Type <b>{{ $shop->name }}</b> to confirm</label>
<input id="shop-name" name="name" type="text" required autocomplete="off" autocapitalize="off" spellcheck="false">
<p class="muted">A copy is kept for {{ $days }} days, so you can put it all back. Photos of a seller and their ID can't be put back after a day.</p>
<button class="btn" type="submit" id="clear-now">Clear {{ $shop->name }}</button>
</form>
@endif
@include('ra.clear_test_data._past')
@endsection
