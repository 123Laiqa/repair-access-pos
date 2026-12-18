@extends('ra.layout')
@section('title','Apply for free POS')
@section('content')
    <div class="eyebrow">Start with Repair Access</div>
    <h1>Register your shop</h1>
    <p class="sub" style="margin-bottom:20px">The basic POS is free. Your application will be reviewed before activation.</p>
    <form action="{{ route('ra.register.submit') }}" method="POST">
        @csrf
        @if(\App\Services\RaWallet::invitesOn() && session('ra_referral_code'))<input type="hidden" name="ref" value="{{ session('ra_referral_code') }}"><p class="muted">You were invited by another Repair Access shop.</p>@endif
        <div class="field"><label for="shop_name">Business / shop name</label><input id="shop_name" name="shop_name" value="{{ old('shop_name') }}" required maxlength="160"></div>
        <div class="field"><label for="name">Owner name</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="100"></div>
        <div class="field"><label for="email">Business email</label><input id="email" name="email" value="{{ old('email') }}" required type="email"></div>
        <div class="field"><label for="business_mode">How you sell</label><select id="business_mode" name="business_mode"><option value="retail" @selected(old('business_mode','retail')==='retail')>Retail — to the public</option><option value="trade" @selected(old('business_mode')==='trade')>Trade only — to other businesses</option><option value="both" @selected(old('business_mode')==='both')>Trade and retail</option></select></div>
<div class="field"><label for="phone">Contact phone (optional)</label><input id="phone" name="phone" value="{{ old('phone') }}"></div>
@if(\App\Services\RaShopVerification::enabled())
<div class="field" id="verify-fields"><label for="company_number">Company number (optional)</label><input id="company_number" name="company_number" value="{{ old('company_number') }}" maxlength="20" autocomplete="off">
<label for="postcode">Trading address postcode (optional)</label><input id="postcode" name="postcode" value="{{ old('postcode') }}" maxlength="12" autocomplete="postal-code">
<div class="hint">Retail shops whose business details check out are approved straight away. Otherwise our team reviews your shop. Trade applicants are always reviewed by our team.</div></div>
@endif
        <div class="field"><label for="password">Create a password (12+ characters)</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required></div>
        <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required></div>
        <button class="btn" type="submit" style="width:100%">Submit application →</button>
    </form>
    <p class="footnote">Already registered? <a href="{{ route('ra.login') }}">Sign in</a></p>
@endsection
