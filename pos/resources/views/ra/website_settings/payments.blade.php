@extends('ra.layout')
@section('title','Website payments')
@section('topbar','Website settings')
@section('content')
<div class="ws pay-page">
<div class="pagehead"><div><div class="eyebrow">Website management</div><h1>Payments</h1><p class="sub">Mode: <strong>{{ ucfirst($mode) }}</strong>. Stripe keys are managed on <a href="{{ \Illuminate\Support\Facades\Route::has('ra.stripe.settings') ? route('ra.stripe.settings') : '#' }}">Stripe settings</a>.
@if(!$stripeReady) <span class="pill off">Stripe not ready — card, wallets and Klarna stay hidden</span>@else <span class="pill">Stripe ready</span>@endif</p></div></div>
@include('ra.website_settings._style')
<style>
.pay-page input[type=checkbox]{width:20px;height:20px;min-height:0;flex:none;margin:0;padding:0;accent-color:#1668c0}
.pay-page .row{display:flex;flex-wrap:wrap;gap:12px 26px}.pay-page .row label{display:inline-flex;align-items:center;gap:9px;width:auto;margin:0;font-size:15px;font-weight:600;color:#102641;min-height:32px;cursor:pointer}
.pay-page form.card h2:not(:first-of-type){margin-top:26px}.pay-scroll{overflow-x:auto}
@media(max-width:600px){.pay-scroll :is(th,td){padding-left:6px;padding-right:6px}}
</style>
@if($wallets)
@php $on = fn ($m) => $wallets['row'] ? (bool) $wallets['row']->$m : true; @endphp
<form class="card" method="post" action="{{ route('ra.website.settings.wallets.save') }}" data-wallets>@csrf
<h2>Apple Pay and Google Pay on your website</h2>
@error('wallets')<div class="alert error" role="alert">{{ $message }}</div>@enderror
@if(!$wallets['ready'])
<p>Online card payments are off for your website, so these can't be used yet. Connect Stripe, then switch on Card for Buy below.</p>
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
<p class="muted">Customers currently see — Buy: {{ collect($eligible['buy'])->map(fn($m)=>\App\Services\RaPaymentMethods::METHODS[$m])->join(', ') ?: 'nothing' }}; Repair: {{ collect($eligible['repair'])->map(fn($m)=>\App\Services\RaPaymentMethods::METHODS[$m])->join(', ') ?: 'nothing' }}.</p>
<h2>Klarna key</h2>
<p>Using: <strong>{{ ['override'=>'Separate Klarna key','inherited'=>'Stripe secret key (inherited)','none'=>'No Stripe keys saved for this mode'][$klarna] }}</strong></p>
<label for="klarna_secret_key">Replace Klarna secret key (optional)</label>
<input type="password" id="klarna_secret_key" name="klarna_secret_key" autocomplete="new-password" placeholder="Leave blank to keep the current key">
@if($klarna==='override')<div class="row"><label><input type="checkbox" name="klarna_inherit" value="1"> Remove the separate key and use the Stripe secret key</label></div>@endif
<p class="muted">Saved keys are encrypted and never shown again.</p>
<button class="btn" type="submit">Save payment settings</button>
</form></div>
@endsection
