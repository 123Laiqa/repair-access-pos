@extends('ra.site.layout')
@section('title','POS for repair and phone shops')
@section('content')
<section class="hero"><div class="wrap">
    <div class="eyebrow">Repair Access POS</div>
    <h1>Run repairs, sales and stock for your phone shop in one place</h1>
    <p class="lead">Book repairs, sell at the till, track stock across branches and buy devices from customers. It works in your browser, so you can start today without a website or domain.</p>
    <div class="cta-row">
        <a class="btn big" href="{{ route('ra.trial.form') }}">{{ $adv ? 'Start your free 30 days' : 'Start your free month' }}</a>
        <a class="btn soft big" href="{{ \App\Support\RaPortalHosts::salesUrl('demo', route('ra.site.demo')) }}">See a demo</a>
    </div>
    @if($adv)<p class="small" style="margin-top:14px">30 days free, then {{ $price }} for each 30 days. Cancel in the first 7 days and you pay nothing; cancel within 30 days and your advance payment is refunded.</p>
    @else<p class="small" style="margin-top:14px">One month free, then {{ $price }} a month. Cancel before your first payment and you pay nothing.</p>@endif
</div></section>
<section class="block"><div class="wrap">
    <h2>Everything the counter needs</h2>
    <div class="grid3" style="margin-top:22px">
        <div class="card"><span class="icon" aria-hidden="true">🔧</span><h3>Repair tickets</h3><p>Book devices in, track each repair through to collection, and keep customers updated.</p></div>
        <div class="card"><span class="icon" aria-hidden="true">🧾</span><h3>Till and sales</h3><p>Sell products and repairs at the counter, take payments and issue receipts.</p></div>
        <div class="card"><span class="icon" aria-hidden="true">📦</span><h3>Stock and branches</h3><p>See stock in every branch, move it between them and order from suppliers.</p></div>
        <div class="card"><span class="icon" aria-hidden="true">🔁</span><h3>Trade-ins</h3><p>Buy phones from customers with condition checks and a record of every device.</p></div>
        <div class="card"><span class="icon" aria-hidden="true">👥</span><h3>Customers and staff</h3><p>Keep customer history in one place and give each member of staff the right access.</p></div>
        <div class="card"><span class="icon" aria-hidden="true">🌐</span><h3>Your website, later</h3><p>When you are ready, connect a website so customers can book repairs and buy online.</p></div>
    </div>
</div></section>
<section class="block" style="background:#fff;border-top:1px solid var(--stroke);border-bottom:1px solid var(--stroke)"><div class="wrap">
    <h2>Up and running in a few minutes</h2>
    <div class="steps" style="margin-top:22px">
        <div class="card"><h3>Tell us about your shop</h3><p>Your name, shop name and how you sell.</p></div>
        <div class="card"><h3>Confirm your email</h3><p>We send you a link to check it is you.</p></div>
        <div class="card"><h3>Add a payment method</h3><p>Nothing is taken today. Your first payment date is shown before you confirm.</p></div>
        <div class="card"><h3>Open your POS</h3><p>Your shop is created straight away, with a main branch ready to use.</p></div>
    </div>
    <div class="cta-row" style="margin-top:26px"><a class="btn" href="{{ route('ra.trial.form') }}">Start free trial</a><a href="{{ \App\Support\RaPortalHosts::salesUrl('pricing', route('ra.site.pricing')) }}">See pricing</a></div>
</div></section>
@endsection
