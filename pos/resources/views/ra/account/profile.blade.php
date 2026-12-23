@extends('ra.layout')
@section('title','My profile')
@section('content')
<div class="pagehead"><div><h1>My profile</h1><p class="sub">Your name appears on the sales, repairs and notes you make.</p></div></div>
<div class="card" style="max-width:640px"><form method="POST" action="{{ route('ra.my.profile.save') }}" class="form-grid">@csrf
<div class="field"><label for="mp-n">Name *</label><input id="mp-n" name="name" maxlength="100" required autocomplete="name" value="{{ old('name', $u->name) }}"></div>
<div class="field"><label for="mp-p">Phone</label><input id="mp-p" name="phone" type="tel" maxlength="40" autocomplete="tel" value="{{ old('phone', $phone) }}"><small class="field-help">Only the shop owner sees this, on Staff &amp; Access.</small></div>
<div class="field full"><button class="btn">Save</button></div></form></div>
<div class="card" style="max-width:640px"><p><b>Role:</b> {{ $role ?? ucfirst($u->ra_role) }}</p>@if($branches !== null)<p><b>Branches:</b> {{ $branches ? implode(', ', $branches) : 'None yet' }}</p>@endif<p><b>Email:</b> {{ $u->email }}</p><a class="btn soft" style="white-space:normal" href="{{ route('ra.account.emails') }}">Change email, password or two-step</a></div>
@endsection
