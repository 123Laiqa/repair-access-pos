@extends('ra.layout')
@section('title', 'Plan and billing')
@section('topbar', 'Plan and billing')
@section('content')
<style>.kv{display:grid;grid-template-columns:max-content 1fr;gap:10px 24px;margin:16px 0 18px}.kv dt{color:var(--muted,#5b6b82);font-weight:600}.kv dd{margin:0}.plan-cancel .check{display:flex;gap:10px;align-items:center;margin:12px 0}</style>
@php
    $labels = ['trialing' => 'Free month', 'active' => 'Active', 'past_due' => 'Payment failed', 'unpaid' => 'Unpaid', 'cancelled' => 'Cancelled'];
    $pill = ['trialing' => 'approved', 'active' => 'approved', 'past_due' => 'warn', 'unpaid' => 'warn', 'cancelled' => 'pending'];
    $chargeLabels = ['pending' => 'Due', 'processing' => 'Processing', 'succeeded' => 'Paid', 'failed' => 'Failed', 'requires_action' => 'Needs card holder', 'abandoned' => 'Not taken (cancelled)'];
    $fmt = fn ($d) => \Carbon\CarbonImmutable::parse($d)->format('j F Y');
@endphp
<div class="pagehead"><div><span class="eyebrow">Settings</span><h1>Plan and billing</h1>
<p class="sub">Your Repair Access plan, the card we charge and your payments.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

@if(in_array($plan->status, ['past_due', 'unpaid'], true))
<div class="notice error" role="alert"><b>Your last payment didn’t go through.</b>
    {{ $plan->status === 'unpaid' ? 'We have stopped trying.' : 'We will try again automatically.' }}
    @if($canCard) Update your card to pay now. @endif</div>
@endif

<div class="card">
    <h2>Repair Access POS <span class="pill {{ $pill[$plan->status] ?? '' }}">{{ $labels[$plan->status] ?? ucfirst($plan->status) }}</span></h2>
    <dl class="kv">
        <dt>Price</dt><dd>{{ $price }} a month</dd>
        @if(\App\Services\RaShopDelivery::awaiting($plan))<dt>Free month</dt><dd id="plan-awaiting-delivery">Starts on the day Repair Access delivers your shop to you. Nothing is charged before then.</dd>
        @elseif($plan->status === 'trialing')<dt>Free month</dt><dd>Until {{ $trialEnds->format('j F Y') }}</dd>@endif
        @if($nextOn)<dt>Next payment</dt><dd>{{ $price }} on {{ $nextOn->format('j F Y') }}</dd>@endif
        @if($plan->cancelled_at)<dt>Cancelled</dt><dd>{{ $fmt($plan->cancelled_at) }}. No further payments will be taken.</dd>@endif
        <dt>Card</dt><dd>{{ $plan->payment_method_label ?: 'No card saved' }}@if($plan->payment_mode !== 'live') <span class="pill pending">{{ $plan->payment_mode === 'test' ? 'Test mode' : 'Test card' }}</span>@endif</dd>
    </dl>
    @if($canCard)
    <form method="POST" action="{{ route('ra.plan.card') }}">@csrf<button class="btn light" type="submit">Update card</button></form>
    @endif
    @if($canAddCard ?? false)
    <div class="notice" id="plan-add-card" role="note"><b>Add a card</b> so your plan carries on without a break when free testing ends.
    Nothing is charged today{{ ($keepFree ?? false) ? ' or while Repair Access keeps it free' : '' }}: Stripe only saves your card.</div>
    <form method="POST" action="{{ route('ra.plan.card') }}">@csrf<button class="btn primary" type="submit">Add a card</button></form>
    @endif
</div>

<div class="card">
    <h2>Payments</h2>
    @if(!$charges)
        <p class="muted">No payments yet. @if($nextOn)Your first payment is on {{ $nextOn->format('j F Y') }}.@endif</p>
    @else
    <div class="table-wrap"><table class="table">
        <thead><tr><th>For the month from</th><th>Amount</th><th>Status</th><th>Paid</th></tr></thead>
        <tbody>@foreach($charges as $c)
            <tr><td>{{ $fmt($c->period_start) }}</td><td>£{{ number_format($c->amount_pence / 100, 2) }}</td>
                <td>{{ $chargeLabels[$c->status] ?? $c->status }}@if($c->status !== 'succeeded' && $c->next_retry_on)<div class="table-sub">Next try {{ $fmt($c->next_retry_on) }}</div>@endif</td>
                <td>{{ $c->paid_at ? $fmt($c->paid_at) : '—' }}</td></tr>
        @endforeach</tbody>
    </table></div>
    @endif
</div>

@unless($plan->cancelled_at)
<div class="card plan-cancel">
    <h2>Cancel your plan</h2>
    <p class="muted">@if(\App\Services\RaShopDelivery::awaiting($plan))Your free month has not started yet, so cancelling now costs nothing.@elseif($plan->status === 'trialing')Cancel before {{ $nextOn?->format('j F Y') }} and you won’t pay anything.@else No further payments will be taken after you cancel.@endif</p>
    <form method="POST" action="{{ route('ra.plan.cancel') }}">@csrf
        <label class="check"><input type="checkbox" name="confirm" value="1"> I want to cancel my Repair Access plan</label>
        <button class="btn danger" type="submit">Cancel plan</button>
    </form>
</div>
@endunless
@endsection
