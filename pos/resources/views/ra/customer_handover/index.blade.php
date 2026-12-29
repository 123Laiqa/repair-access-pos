@extends('ra.layout')
@section('title','Deliver to customer')
@section('content')
<h1>Deliver to customer</h1>
<p>Select the exact prepared shop owner. This changes only the account handover security, not billing or website publication.</p>
@if(session('message'))<p>{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@forelse($rows as $item)
@php($owner=$item['user'])
@php($state=$item['row']->state ?? 'not armed')
<div class="card">
<h2>{{ $owner->raShop->name ?? 'Unknown shop' }} (shop {{ $owner->ra_shop_id }})</h2>
<p>Owner {{ $owner->name }} · {{ $owner->email }} · ID {{ $owner->id }} · {{ $state }}</p>
@if($item['eligible'])
<form method="POST" action="{{ route('ra.customer_handover.arm',[$owner->ra_shop_id,$owner->id]) }}" autocomplete="off">@csrf
<label>Confirm the exact owner email<input type="email" name="email" required></label>
<label>Your Super Admin password<input type="password" name="password" autocomplete="current-password" required></label>
<label>Fresh authenticator code<input type="text" name="code" inputmode="numeric" maxlength="10" autocomplete="one-time-code" required></label>
<label><input type="checkbox" name="confirmed" value="1" required> I confirm this specific prepared owner is ready for delivery. Existing sign-ins will be revoked.</label>
<button type="submit" class="btn">Deliver to customer</button></form>
@elseif($state==='armed')
<form method="POST" action="{{ route('ra.customer_handover.cancel',[$owner->ra_shop_id,$owner->id]) }}" autocomplete="off">@csrf
<label>Super Admin password<input type="password" name="password" autocomplete="current-password" required></label>
<label>Fresh authenticator code<input type="text" name="code" inputmode="numeric" maxlength="10" autocomplete="one-time-code" required></label>
<label><input type="checkbox" name="confirmed" value="1" required> Revoke the unclaimed temporary credential.</label><button class="btn">Cancel pending handover</button></form>
@endif
</div>
@empty<p>No prepared owners have been explicitly authorised.</p>@endforelse
@endsection
