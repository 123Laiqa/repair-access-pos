@extends('ra.layout')
@section('title', 'Sign in')
@section('content')
    @php($portal = request()->attributes->get(\App\Support\RaPortalHosts::REQUEST_KEY))
    <div class="eyebrow">Your repair business, connected</div>
    <h1>{{ match ($portal) { 'operator' => 'Operator sign in', 'staff' => 'Retail POS sign in', default => 'Welcome back' } }}</h1>
    <p class="sub" style="margin-bottom:25px">Sign in to your Repair Access workspace.</p>
    <form action="{{ route('ra.login.submit') }}" method="POST">
        @csrf
        <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="username" required value="{{ old('email') }}" autofocus></div>
        <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
        <button class="btn" type="submit" style="width:100%;margin-top:10px">Sign in securely →</button>
    </form>
    @if(session('message'))<p class="notice">{{ session('message') }}</p>@endif
    <p class="footnote"><a href="{{ route('ra.password.request') }}">Forgot your password?</a></p>
    @if($portal !== 'operator' && !\App\Support\RaDedicatedStorefront::brandedStaff(request()))
    <p class="footnote">New shopkeeper? <a href="{{ route('ra.register') }}">Apply for your free POS</a></p>
    @endif
@endsection
