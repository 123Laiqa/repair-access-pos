@extends('ra.site.layout')
@section('title','Add a payment method')
@section('content')
<div class="form-card">
    @include('ra.site._progress', ['step' => 3])
    <div class="eyebrow">Email confirmed</div>
    <h1>Add a payment method</h1>
    <p>Nothing is taken today. We save your card so your plan can carry on after the free {{ $adv ? '30 days' : 'month' }}.</p>
    @include('ra.site._errors')
    <dl class="summary">
        <dt>Shop</dt><dd>{{ $signup->shop_name }}</dd>
        <dt>Plan</dt><dd>Repair Access POS, {{ $price }} a month</dd>
        @if($adv && \App\Services\RaShopDelivery::enabled())
        <dt>Free trial</dt><dd id="trial-on-delivery">30 days, starting on the day Repair Access delivers your shop to you. Nothing is charged before then.</dd>
        <dt>Cancel for free</dt><dd>In the first 7 days of your trial: nothing is charged</dd>
        <dt>First payment</dt><dd id="first-charge">{{ $price }} on day 8 of your trial, in advance for days 31 to 60. Refunded if you cancel by day 30.</dd>
        <dt>After that</dt><dd>{{ $price }} for each 30 days, collected 10 days before each period. 30 days' notice to cancel.</dd>
        @elseif($adv)
        <dt>Free trial</dt><dd>Today until {{ $adv['trial_end']->format('l j F Y') }}</dd>
        <dt>Cancel for free</dt><dd>Until {{ $adv['no_charge_until']->format('l j F Y') }}: nothing is charged</dd>
        <dt>First payment</dt><dd id="first-charge">{{ $price }} on {{ $adv['first_collect']->format('l j F Y') }}, in advance for {{ $adv['first_period_start']->format('j F Y') }} to {{ $adv['first_period_end']->format('j F Y') }}. Refunded if you cancel by {{ $adv['trial_end']->format('j F Y') }}.</dd>
        <dt>After that</dt><dd>{{ $price }} for each 30 days, collected 10 days before each period. 30 days' notice to cancel.</dd>
        @else
        <dt>Free month</dt><dd>Today until {{ $firstCharge->copy()->subDay()->format('l j F Y') }}</dd>
        <dt>First payment</dt><dd id="first-charge">{{ $price }} on {{ $firstCharge->format('l j F Y') }}, then on the same day each month</dd>
        @endif
    </dl>
    @if($testMode)
        <div class="notice test" role="note"><b>Test site:</b> {{ $gateway === 'stripe_test' ? 'Stripe is in test mode. Use the test card 4242 4242 4242 4242, any future date and any CVC.' : 'a built-in test card page is used. No card details leave this server.' }}</div>
    @endif
    <form method="POST" action="{{ route('ra.trial.payment.start', ['signup' => $signup->public_id]) }}">
        @csrf
        @if(\App\Services\RaDirectDebit::enabled())
        <fieldset class="pay-method" id="pay-method"><legend>How you'll pay your bills</legend>
            <label class="check"><input type="radio" name="billing_method" value="direct_debit" checked><span><b>Direct Debit from your bank</b> (recommended). Once your shop is ready you set it up in Billing &gt; How you pay, on Stripe's secure page. Direct Debit shops get a verified badge, a top spot for nearby repairs and a free premium website design.</span></label>
            <details><summary>Other options</summary>
            <label class="check"><input type="radio" name="billing_method" value="card"><span>Card only</span></label></details>
            <p class="tiny">Either way, the card you add now is kept as a backup in case a payment fails.</p>
        </fieldset>
        @endif
        @if($adv)<input type="hidden" name="terms_start" value="{{ $adv['start']->toDateString() }}">@endif
        <label class="check"><input type="checkbox" name="charge_terms" value="1"><span id="accept-terms">@if($adv){{ \App\Services\RaSubscriptions::termsText($adv, (int) $signup->monthly_pence) }} A copy of these terms is kept with your account.@else I understand {{ $price }} will be taken on {{ $firstCharge->format('j F Y') }} and every month after, unless I cancel before then.@endif</span></label>
        <button class="btn big" type="submit" style="width:100%">Add payment method</button>
    </form>
</div>
@endsection
