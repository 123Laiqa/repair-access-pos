@extends('ra.layout')
@section('title','Website payments')
@section('topbar','Website settings')
@section('content')
<div class="ws pay-page">
<div class="pagehead"><div><div class="eyebrow">Website management</div><h1>Payments</h1><p class="sub">Mode: <strong>{{ ucfirst($mode) }}</strong>. Stripe keys are managed on <a href="{{ \Illuminate\Support\Facades\Route::has('ra.stripe.settings') ? route('ra.stripe.settings') : '#' }}">Stripe settings</a>.
@if($cards['state'] === 'review') <span class="pill off">Merchant confirmation required</span>@elseif($cards['state'] === 'ready' && !$stripeReady) <span class="pill">Stripe connected, card payments off</span>@elseif(!$stripeReady) <span class="pill off">Stripe not ready — card, wallets and Klarna stay hidden</span>@else <span class="pill">Stripe ready</span>@endif</p></div></div>
@include('ra.website_settings._style')
@if($mode === 'live' && \App\Services\RaQuickModels::checkoutShop((int)auth()->user()->ra_shop_id) && \App\Services\RaTestwebPaymentReview::candidate((int)auth()->user()->ra_shop_id))
<div class="card">
    <h2>Test website checkout</h2>
    <p>Repair services and Pay at Store are independent of Stripe. Save the service switches and the Pay at Store shop and workflow options separately.</p>
    <p>Apple Pay and Google Pay require Card to be enabled for the same workflow, a registered wallet domain and a compatible device. Wallet-only checkout is unavailable. Klarna can be enabled independently on the verified Stripe account.</p>
    @if((int)auth()->user()->ra_shop_id === 26 && !\App\Services\RaTestwebPaymentReview::topReplacementReviewReady())
        <p>Merchant identity needs separate verification before test website payments can be approved.</p>
    @elseif(auth()->user()->ra_role === 'owner')
        <p>Confirm your live merchant in <a href="{{ route('ra.stripe.settings') }}">Stripe Settings</a> after saving or changing keys. The switches below do not verify ownership.</p>
    @endif
</div>
@endif
<style>
.pay-page input[type=checkbox]{width:20px;height:20px;min-height:0;flex:none;margin:0;padding:0;accent-color:#1668c0}
.pay-page .row{display:flex;flex-wrap:wrap;gap:12px 26px}.pay-page .row label{display:inline-flex;align-items:center;gap:9px;width:auto;margin:0;font-size:15px;font-weight:600;color:#102641;min-height:32px;cursor:pointer}
.pay-page form.card h2:not(:first-of-type){margin-top:26px}.pay-scroll{overflow-x:auto}
.pay-page .pagehead .pill{white-space:normal;display:inline-block}.pay-page .cards-on{border-left:5px solid #15803d}.pay-page .cards-go{border-left:5px solid #1668c0}.pay-page .cards-go .btn{font-size:17px;padding:13px 22px;margin-top:12px}
@media(max-width:600px){.pay-scroll :is(th,td){padding-left:6px;padding-right:6px}}
</style>
@php $live = $cards['mode'] === 'live'; @endphp
<section class="card {{ $cards['state'] === 'on' ? 'cards-on' : 'cards-go' }}" data-cards="{{ $cards['state'] }}">
@foreach(['card_payments','understood'] as $k)@error($k)<div class="alert error" role="alert">{{ $message }}</div>@enderror @endforeach
@if($cards['state'] === 'on')
<h2>Card payments are on</h2>
<p>@if($live && \App\Services\RaQuickModels::checkoutShop((int)auth()->user()->ra_shop_id) && \App\Services\RaTestwebPaymentReview::candidate((int)auth()->user()->ra_shop_id))
Card is configured on for Buy. The test website checks the confirmed merchant and live provider eligibility before accepting payment.
@else Customers can pay by card when they order on your website. @if($live)The money goes to your own Stripe account.@else This is test mode, so no real money is taken.@endif @endif</p>
<form method="post" action="{{ route('ra.website.settings.cards.switch') }}">@csrf<input type="hidden" name="on" value="0"><button class="btn soft" type="submit">@if($live && \App\Services\RaTestwebPaymentReview::ownerConfigScope((int)auth()->user()->ra_shop_id,'live'))Switch off Buy online payments @else Switch off card payments @endif</button></form>
<p class="muted">Switching off stops online payment methods for Buy only. Repair payment settings and payments already taken do not change.</p>
@elseif($cards['state'] === 'ready')
<h2>Take card payments on your website</h2>
<p>Your Stripe account is connected. We'll check with Stripe that it can take payments, then switch it on.</p>
<form method="post" action="{{ route('ra.website.settings.cards.switch') }}">@csrf<input type="hidden" name="on" value="1">
<div class="row"><label><input type="checkbox" name="understood" value="1" required> @if($live)I understand customers will pay real money into my Stripe account.@else I understand this is test mode and takes no real money.@endif</label></div>
<button class="btn" type="submit">Switch on card payments</button></form>
<p class="muted">Stripe charges its own fees. This also lets your team send card payment links from the POS.</p>
@elseif($cards['state'] === 'review')
<h2>Confirm the live merchant for your test website</h2>
<p>Online payment is held until the correct exclusive Stripe account is confirmed. Your service settings and Pay at Store can be saved separately.</p>
<a class="btn" href="{{ route('ra.stripe.settings') }}">Review Stripe settings</a>
@elseif($cards['state'] === 'keys')
<h2>Take card payments on your website</h2>
@if($cards['problems'])<p>Your Stripe settings need attention first:</p><ul>@foreach($cards['problems'] as $p)<li>{{ $p }}</li>@endforeach</ul>
@else<p>Connect your Stripe account first. Then come back here and switch on card payments.</p>@endif
@if(\Illuminate\Support\Facades\Route::has('ra.stripe.settings'))<a class="btn" href="{{ route('ra.stripe.settings') }}">{{ $cards['problems'] ? 'Check Stripe settings' : 'Connect Stripe' }}</a>@endif
@else
<h2>Card payments on your website</h2><p>These aren't available yet. Customers can still order and pay in store.</p>
@endif
</section>
@if($wallets)
@php $on = fn ($m) => $wallets['row'] ? (bool) $wallets['row']->$m : true; @endphp
<form class="card" method="post" action="{{ route('ra.website.settings.wallets.save') }}" data-wallets>@csrf
<h2>Apple Pay and Google Pay on your website</h2>
@error('wallets')<div class="alert error" role="alert">{{ $message }}</div>@enderror
@if(!$wallets['ready'])
@if($wallets['review'])
<p>Online payment setup is incomplete. Confirm your merchant and enable Stripe first.</p>
@else
<p>Online card payments are off for your website.</p>
@endif
@elseif($wallets['review'])
<p>Wallet preferences follow the Card and wallet switches allowed for Repair or Buy below. Synchronize the saved choices with the approved merchant; neither workflow is changed here.</p>
<button class="btn light" type="submit">Synchronize saved wallet choices</button>
@else
<div class="row">@foreach(\App\Services\RaWebsiteWallets::WALLETS as $m => $l)<label><input type="checkbox" name="{{ $m }}" value="1" @checked($on($m))> {{ $l }}</label>@endforeach</div>
<p class="muted">@if($wallets['current'])Your website uses this choice.@elseif($wallets['row'])Your Stripe account changed. Save again to use this choice.@else Your Stripe account decides until you save here.@endif <br>Apple Pay shows on Apple devices, and Google Pay where the customer has a card saved with Google.</p>
<button class="btn" type="submit">Save</button>
@endif
</form>
@endif
<form class="card" method="post" action="{{ route('ra.website.settings.payments.save') }}" autocomplete="off">@csrf
<h2>Methods for this shop</h2>
<div class="row">@foreach(\App\Services\RaPaymentMethods::METHODS as $m=>$l)<label><input type="checkbox" name="methods[{{ $m }}]" value="1" @checked($switches[$m])> {{ $l }}@if($m==='paypal') <span class="muted">(provider not connected yet)</span>@endif</label>@endforeach</div>
<h2>Allowed per workflow</h2>
<div class="pay-scroll"><table><thead><tr><th>Method</th>@foreach(\App\Services\RaPaymentMethods::WORKFLOWS as $w=>$wl)<th>{{ $wl }}</th>@endforeach</tr></thead><tbody>
@foreach(\App\Services\RaPaymentMethods::METHODS as $m=>$l)
<tr><td>{{ $l }}</td>@foreach(\App\Services\RaPaymentMethods::WORKFLOWS as $w=>$wl)<td>@if($w==='sell')<span class="muted">Never charged</span>@else<input type="checkbox" aria-label="{{ $l }} for {{ $wl }}" name="workflow[{{ $w }}][{{ $m }}]" value="1" @checked($matrix[$w][$m])>@endif</td>@endforeach</tr>
@endforeach
</tbody></table></div>
<p class="muted">@if($mode === 'live' && \App\Services\RaQuickModels::checkoutShop((int)auth()->user()->ra_shop_id) && \App\Services\RaTestwebPaymentReview::candidate((int)auth()->user()->ra_shop_id)) Local payment readiness (the test website independently verifies merchant approval and provider eligibility) — Buy: @else Customers currently see — Buy: @endif {{ collect($eligible['buy'])->map(fn($m)=>\App\Services\RaPaymentMethods::METHODS[$m])->join(', ') ?: 'nothing' }}; Repair: {{ collect($eligible['repair'])->map(fn($m)=>\App\Services\RaPaymentMethods::METHODS[$m])->join(', ') ?: 'nothing' }}.</p>
<h2>Klarna key</h2>
<p>Using: <strong>{{ ['override'=>'Separate Klarna key','inherited'=>'Stripe secret key (inherited)','none'=>'No Stripe keys saved for this mode'][$klarna] }}</strong></p>
<label for="klarna_secret_key">Replace Klarna secret key (optional)</label>
<input type="password" id="klarna_secret_key" name="klarna_secret_key" autocomplete="new-password" placeholder="Leave blank to keep the current key">
@if($klarna==='override')<div class="row"><label><input type="checkbox" name="klarna_inherit" value="1"> Remove the separate key and use the Stripe secret key</label></div>@endif
<p class="muted">Saved keys are encrypted and never shown again.</p>
<button class="btn" type="submit">Save payment settings</button>
</form></div>
@endsection
