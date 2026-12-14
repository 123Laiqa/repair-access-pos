@extends('ra.layout')
@section('title', 'Set up your shop')
@section('content')
<h1>Set up {{ $invite->shop_name ?: 'your shop' }}</h1>
<p>{{ $trader }} has invited you to use Repair Access POS. Check your details and the price below, then choose your own password.</p>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ route('ra.trade-invite.accept', ['token' => $token]) }}">@csrf
@if($invite->email)<div class="field"><label for="a-email">Email (your sign-in)</label><input id="a-email" value="{{ $invite->email }}" readonly></div>
@else<div class="field"><label for="a-email">Email (your sign-in)</label><input id="a-email" name="email" type="email" maxlength="190" required autocomplete="email" value="{{ old('email') }}"></div>@endif
<div class="field"><label for="a-shop">Shop name</label><input id="a-shop" name="shop_name" maxlength="160" required value="{{ old('shop_name', $invite->shop_name) }}"></div>
<div class="field"><label for="a-owner">Your name</label><input id="a-owner" name="owner_name" maxlength="100" required value="{{ old('owner_name', $invite->owner_name) }}"></div>
<div class="field"><label for="a-phone">Phone</label><input id="a-phone" name="phone" maxlength="40" value="{{ old('phone', $invite->phone) }}"></div>
<div class="field"><label for="a-address">Shop address</label><input id="a-address" name="address" maxlength="255" value="{{ old('address', $invite->address) }}"></div>
<div class="field"><label for="a-city">Town</label><input id="a-city" name="city" maxlength="100" value="{{ old('city', $invite->city) }}"></div>
<div class="field"><label for="a-postcode">Postcode</label><input id="a-postcode" name="postcode" maxlength="20" value="{{ old('postcode', $invite->postcode) }}"></div>
@php $offer = (int) ($invite->offer_monthly_pence ?? 0); @endphp
<div class="card" id="a-offer"><h2>Your price: {{ \App\Services\RaTradeInviteTerms::label($offer) }}</h2><p>{{ \App\Services\RaTradeInviteTerms::terms($offer) }}</p>
<input type="hidden" name="offer_pence" value="{{ $offer }}">
@if($offer > 0)<label><input type="checkbox" name="accept_terms" value="1" required> I accept {{ \App\Services\RaTradeInviteTerms::label($offer) }} for the core POS.</label>@endif</div>
<div class="field"><label for="a-p1">Password (10+ characters, letters and numbers)</label><input id="a-p1" type="password" name="password" autocomplete="new-password" required></div>
<div class="field"><label for="a-p2">Repeat password</label><input id="a-p2" type="password" name="password_confirmation" autocomplete="new-password" required></div>
<button class="btn" style="width:100%">Create my shop account</button></form>
<p class="tiny">Optional paid services are offered only by Repair Access, never added without your agreement.</p>
@endsection
