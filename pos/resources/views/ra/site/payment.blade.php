@extends('ra.site.layout')
@section('title','Add a payment method')
@section('content')
<div class="form-card">
    @include('ra.site._progress', ['step' => 3])
    <div class="eyebrow">Email confirmed</div>
    <h1>Add a payment method</h1>
    <p>Nothing is taken today. We save your card so your plan can carry on after the free month.</p>
    @include('ra.site._errors')
    <dl class="summary">
        <dt>Shop</dt><dd>{{ $signup->shop_name }}</dd>
        <dt>Plan</dt><dd>Repair Access POS, {{ $price }} a month</dd>
        <dt>Free month</dt><dd>Today until {{ $firstCharge->copy()->subDay()->format('l j F Y') }}</dd>
        <dt>First payment</dt><dd id="first-charge">{{ $price }} on {{ $firstCharge->format('l j F Y') }}, then on the same day each month</dd>
    </dl>
    @if($testMode)
        <div class="notice test" role="note"><b>Test site:</b> {{ $gateway === 'stripe_test' ? 'Stripe is in test mode. Use the test card 4242 4242 4242 4242, any future date and any CVC.' : 'a built-in test card page is used. No card details leave this server.' }}</div>
    @endif
    <form method="POST" action="{{ route('ra.trial.payment.start', ['signup' => $signup->public_id]) }}">
        @csrf
        <label class="check"><input type="checkbox" name="charge_terms" value="1"><span>I understand {{ $price }} will be taken on {{ $firstCharge->format('j F Y') }} and every month after, unless I cancel before then.</span></label>
        <button class="btn big" type="submit" style="width:100%">Add payment method</button>
    </form>
</div>
@endsection
