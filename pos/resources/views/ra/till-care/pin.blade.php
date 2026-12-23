@extends('ra.layout')
@section('title','My PIN')
@section('topbar','My PIN')
@section('content')
<div class="pagehead"><div><h1>{{ $hasPin ? 'Change your PIN' : 'Set your PIN' }}</h1><p class="sub">Six digits. Use it to unlock the screen{{ in_array(auth()->user()->ra_role, ['owner','manager'], true) ? '.' : ' or to take over a till someone else is signed in to.' }}</p></div></div>
@if($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card" style="max-width:520px"><form method="POST" action="{{ route('ra.till-care.pin.save') }}">@csrf
<div class="field"><label for="p1">New PIN</label><input id="p1" name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password"></div>
<div class="field"><label for="p2">New PIN again</label><input id="p2" name="pin_confirmation" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password"></div>
<div class="field"><label for="p3">Your password</label><input id="p3" name="password" type="password" required autocomplete="current-password"></div>
<button class="btn">Save PIN</button></form></div>
@endsection
