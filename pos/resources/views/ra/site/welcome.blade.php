@extends('ra.site.layout')
@section('title','Welcome')
@section('content')
<div class="form-card">
    @include('ra.site._progress', ['step' => 4])
    <div class="eyebrow">Your shop is ready</div>
    <h1>Welcome to Repair Access</h1>
    <p><b>{{ $shop->name }}</b> has been created with a main branch. You are signed in as the owner.</p>
    <dl class="summary">
        @if(\App\Services\RaShopDelivery::awaiting($plan))
        <dt>Free trial</dt><dd id="welcome-awaiting-delivery">Starts on the day Repair Access delivers your shop to you. Nothing is charged before then.</dd>
        @else
        <dt>{{ ($plan->schedule ?? null) === 'advance_v2' ? 'Free trial ends' : 'Free month ends' }}</dt><dd>{{ \Carbon\Carbon::parse($plan->trial_ends_on)->format('l j F Y') }}</dd>
        @endif
        @if(\App\Services\RaPaidOffline::planIsOffline($plan))
        <dt>Payment</dt><dd id="welcome-paid-offline">Paid offline. No card is needed, and Repair Access arranges payment with you directly.</dd>
        @else
        @if(\App\Services\RaShopDelivery::awaiting($plan))
        <dt>First payment</dt><dd>{{ '£'.number_format($plan->monthly_pence / 100, 2) }} {{ ($plan->schedule ?? null) === 'advance_v2' ? 'on day 8 of your trial' : 'when your free month ends' }}, counted from delivery.</dd>
        @else
        <dt>First payment</dt><dd>{{ '£'.number_format($plan->monthly_pence / 100, 2) }} on {{ \Carbon\Carbon::parse($plan->first_charge_on)->format('l j F Y') }}@if(($plan->schedule ?? null) === 'advance_v2'), in advance for {{ \Carbon\Carbon::parse($plan->next_period_start)->format('j F Y') }} to {{ \App\Services\RaSubscriptions::periodEnd(\Carbon\CarbonImmutable::parse($plan->next_period_start), $plan)->format('j F Y') }}@endif</dd>
        @endif
        <dt>Payment method</dt><dd>{{ $plan->payment_method_label }}@if($plan->payment_mode !== 'live') <span class="sample">Test</span>@endif</dd>
        @endif
        <dt>Where to sign in</dt><dd>{{ route('ra.login') }}</dd>
    </dl>
    @if($mfaNeeded)
        <div class="notice" role="note">For security, owners use two-step sign-in. When you open POS you will be asked to scan a code with an authenticator app (such as Google Authenticator or Microsoft Authenticator). It takes about a minute.</div>
    @endif
    @if($hosting ?? null)
        <p class="small" id="hosting-setup">@if($hosting->status === 'done')Your POS is also ready at <strong>{{ $hosting->pos_host }}</strong>@if($hosting->testweb_host ?? null), and your test website at <strong>{{ $hosting->testweb_host }}</strong>@endif.@elseif(in_array($hosting->verification_status ?? null, ['pending', 'review'], true))We are checking that <strong>{{ $hosting->domain }}</strong> belongs to your shop before we set up <strong>{{ $hosting->pos_host }}</strong>. Nothing on your current website or email changes. Until it is ready, use the address above.@else We are setting up your POS at <strong>{{ $hosting->pos_host }}</strong>. Until it is ready, use the address above.@endif</p>
    @if(($hosting->verification_status ?? null) === 'review' && $hosting->status === 'needs_review')
        <p class="small" id="hosting-proof">To speed this up, add a DNS TXT record named <strong>{{ \App\Services\RaExistingDomainSetup::txtName($hosting->domain) }}</strong> with the value <strong>{{ \App\Services\RaExistingDomainSetup::txtValue($hosting) }}</strong>. We check again every 15 minutes, or our team can confirm it for you.</p>
    @endif
    @endif
    <p class="small">You do not need a domain to use POS. You can connect a website later from Website settings.</p>
    <a class="btn big" id="open-pos" href="{{ route('ra.home') }}" style="width:100%">Open my POS</a>
</div>
@endsection
