@extends('ra.layout')
@section('title', 'Sign in')
@section('content')
    @php($portal = request()->attributes->get(\App\Support\RaPortalHosts::REQUEST_KEY))
    @if(config('ra_identity.simple_sign_in'))
    <style>:root{--brand:#1561ba}.auth-card .btn:hover{background:#0f4f99}.auth-card label{font-size:14px;color:#33475b}.auth-card input:not([type=checkbox]){min-height:46px;font-size:16px;border-color:#8093a7}.auth-card .btn{min-height:46px;font-size:16px}.auth-card .footnote{color:#4f657b;font-size:14px}
    .auth-card .footnote a{display:inline-flex;align-items:center;min-height:44px;color:#125196;font-weight:700}.auth-card :focus-visible{outline:3px solid #1561ba;outline-offset:2px}.auth-card label[for=remember]{min-height:44px}.auth-card :is(.eyebrow,.sub){display:none}</style>
    @if($errors->any())<script>document.addEventListener('DOMContentLoaded',()=>{const n=document.querySelector('.auth-card .notice.error');if(n){n.id='signin-error';n.tabIndex=-1;n.focus();for(const i of ['email','password']){const e=document.getElementById(i);e.setAttribute('aria-describedby','signin-error');e.setAttribute('aria-invalid','true');}}});</script>@endif
    @endif
    <div class="eyebrow">Your repair business, connected</div>
    <h1>{{ match ($portal) { 'operator' => 'Operator sign in', 'staff' => 'Retail POS sign in', default => config('ra_identity.simple_sign_in') ? 'Sign in' : 'Welcome back' } }}</h1>
    <p class="sub" style="margin-bottom:25px">Sign in to your Repair Access workspace.</p>
    <form action="{{ route('ra.login.submit') }}" method="POST">
        @csrf
        <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="username" required value="{{ old('email') }}" autofocus></div>
        <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
        @if(\App\Services\RaSignInMemory::rememberEnabled())
        <label for="remember" style="display:flex;gap:8px;align-items:center;margin-top:10px;font-size:14px"><input id="remember" type="checkbox" name="remember" value="1" style="width:18px;height:18px;min-height:0"> Keep me signed in for {{ (int) config('ra_identity.remember_days', 30) }} days on this device</label>
        @endif
        <button class="btn" type="submit" style="width:100%;margin-top:10px">{{ config('ra_identity.simple_sign_in') ? 'Sign in' : 'Sign in securely →' }}</button>
    </form>
    @if(session('message') && !config('ra_identity.simple_sign_in'))<p class="notice">{{ session('message') }}</p>@endif
    <p class="footnote"><a href="{{ route('ra.password.request') }}">Forgot your password?</a></p>
    @if($portal !== 'operator' && trim((string) config('ra_privacy_lock.shutdown_shops')) === 'all' && \App\Services\RaShutdown::anywhere())<p class="footnote">POS shut down? <a href="{{ route('ra.reopen') }}">Reopen it</a>. Want to close it? <a href="{{ route('ra.shutdown') }}">Shut down my POS</a></p>@endif
    @if($portal !== 'operator' && !\App\Support\RaDedicatedStorefront::brandedStaff(request()))
    <p class="footnote">New shopkeeper? <a href="{{ route('ra.register') }}">Apply for your free POS</a></p>
    @endif
@endsection
