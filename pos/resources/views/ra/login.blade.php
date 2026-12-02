@extends('ra.layout')
@section('title', 'Sign in')
@section('content')
    <div class="eyebrow">Your repair business, connected</div>
    <h1>Welcome back</h1>
    <p class="sub" style="margin-bottom:25px">Sign in to your Repair Access workspace.</p>
    <form action="{{ route('ra.login.submit') }}" method="POST">
        @csrf
        <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="username" required value="{{ old('email') }}" autofocus></div>
        <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
        <button class="btn" type="submit" style="width:100%;margin-top:10px">Sign in securely →</button>
    </form>
    <p class="footnote">New shopkeeper? <a href="{{ route('ra.register') }}">Apply for your free POS</a></p>
@endsection
