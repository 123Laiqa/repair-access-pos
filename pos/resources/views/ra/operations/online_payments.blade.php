@extends('ra.layout')
@section('title','Online card payments')
@section('topbar','Online card payments')
@section('content')
<div class="pagehead"><div><h1>Online card payments</h1><p class="sub">Check the existing payment attempt before asking the customer to pay again.</p></div><a class="btn soft" href="{{ route('ra.checkout') }}">Checkout</a></div>
@if(!$available)<div class="notice">New online card payments are off. Continue with Pay at Store and externally confirmed recorded payments.</div>
@elseif($mode === 'test')<div class="notice">Isolated Stripe test mode: these payments are simulations and must not be used for real customer purchases.</div>@endif
<div class="card"><p>A browser return or an abandoned payment page does not prove payment or release stock. Reconcile checks Stripe directly. Uncertain attempts retain their stock hold; retry uses the same payment attempt.</p>
@if(auth()->user()->ra_role === 'owner')<a href="{{ route('ra.stripe.settings') }}">Payment configuration</a>@endif
</div>
@forelse($attempts as $attempt)
<section class="card" style="margin-top:16px">
<h2>Payment #{{ $attempt->id }} · {{ $attempt->branch_name }}</h2>
<p><strong>£{{ number_format($attempt->amount_pence / 100, 2) }}</strong> · {{ ucfirst($attempt->mode) }} · {{ str_replace('_',' ', ucfirst($attempt->status)) }}</p>
<p class="tiny">Created {{ $attempt->created_at }}@if($attempt->reconciled_at) · Last checked {{ $attempt->reconciled_at }}@endif</p>
@if($attempt->last_error)<div class="notice error">{{ $attempt->last_error }}</div>@endif
<div class="quick">
@if($attempt->ra_sale_id)<a class="btn soft" href="{{ route('ra.sales.show',$attempt->ra_sale_id) }}">Open receipt</a>@endif
@if($attempt->status === 'checkout_pending' && $attempt->checkout_url)<a class="btn" href="{{ $attempt->checkout_url }}" target="_blank" rel="noopener noreferrer">Continue existing payment</a>@endif
</div>
@if($canReconcile)
<form method="POST" action="{{ route('ra.stripe.payments.reconcile',$attempt->id) }}" style="margin-top:12px">@csrf
@unless($attempt->stripe_checkout_session_id)<div class="field"><label for="session-{{ $attempt->id }}">Existing Stripe Session ID</label><input id="session-{{ $attempt->id }}" name="session_id" maxlength="255" placeholder="cs_test_… or cs_live_…" required><small class="field-help">Use the ID of this existing checkout from Stripe. The server verifies its shop, quote and payment before accepting it.</small></div>@endunless
<button class="btn soft">Reconcile with Stripe</button></form>
@if(!$attempt->stripe_checkout_session_id && !$attempt->ra_sale_id && in_array($attempt->status,['initiating','reconciliation_required']))
<form method="POST" action="{{ route('ra.stripe.payments.retry',$attempt->id) }}" style="margin-top:10px">@csrf<button class="btn soft" @disabled(!$available)>Retry same provider request</button><p class="tiny">Wait two minutes after the last request. Older uncertain requests require their existing Session ID; this never creates a replacement payment attempt.</p></form>@endif
@if($attempt->stripe_checkout_session_id && !$attempt->ra_sale_id && $attempt->status !== 'expired_verified')
<form method="POST" action="{{ route('ra.stripe.payments.cancel',$attempt->id) }}" style="margin-top:12px">@csrf
<label><input type="checkbox" name="confirm_cancel" value="1" required> Ask Stripe to close this unpaid checkout.</label>
<button class="btn soft">Cancel unpaid checkout and reconcile</button><p class="tiny">A payment that completed concurrently is verified and recorded. This action does not issue a refund.</p></form>@endif
@endif
</section>
@empty<div class="card empty" style="margin-top:16px">No online payment attempts for your permitted branches.</div>@endforelse
<div style="margin-top:16px">{{ $attempts->links() }}</div>
@endsection
