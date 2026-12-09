@extends('ra.layout')
@section('title','Till PIN')
@section('topbar','Till PIN')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Account</div><h1>Till PIN</h1><p class="sub">Your six-digit PIN signs you in on a desktop till when it has lost its connection. Online, you sign in as usual.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<section class="card" style="max-width:560px" aria-labelledby="pin-heading"><h2 id="pin-heading">{{ $pin ? 'Change your PIN' : 'Set your PIN' }}</h2>
@if($pin)<p><span class="pill active">PIN set</span> <span class="tiny">Last changed {{ \Illuminate\Support\Carbon::parse($pin->set_at)->format('j M Y H:i') }}.</span></p>@endif
<form method="post" action="{{ route('ra.till_pin.update') }}" autocomplete="off">@csrf
<div class="field"><label for="pin">New PIN (6 digits)</label><input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password"></div>
<div class="field"><label for="pin2">Type it again</label><input id="pin2" name="pin_confirmation" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password"></div>
<div class="field"><label for="pw">Your password</label><input id="pw" name="password" type="password" required autocomplete="current-password"></div>
<button class="btn" type="submit">{{ $pin ? 'Change PIN' : 'Save PIN' }}</button></form>
<ul class="tiny" style="margin-top:16px;padding-left:18px">
<li>Don't use one repeated digit (111111) or a straight run (123456).</li>
<li>Tills only accept work offline for {{ $hours }} hours after they last connected.</li>
<li>After five wrong tries a till locks your PIN for 15 minutes. After ten wrong tries in total it stops offline sign-in until it reconnects.</li>
<li>Keep your PIN to yourself: anything recorded offline is saved under your name.</li>
</ul></section>
@endsection
