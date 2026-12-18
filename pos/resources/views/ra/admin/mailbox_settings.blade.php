@extends('ra.layout')
@section('title','Mailbox settings')
@section('topbar','Mailbox settings')
@section('content')
<div class="page-head"><div><div class="eyebrow">SUPER ADMIN</div><h1>Mailbox settings</h1>
<p class="muted">Set the price for each mailbox and the free trial period, ready for when mailbox charging is turned on.</p></div></div>
@if($charging && !\App\Services\RaKeepFree::on())
<div class="alert">Mailbox charging is on.</div>
@else
<div class="alert" data-mailbox-charging="off">@if(\App\Services\RaKeepFree::on())<strong>Keep it free is on.</strong> @endif<strong>Mailbox charging is off.</strong> Shops can create mailboxes without being charged. The price and trial below are saved for later and only apply once charging is turned on.</div>
@endif
<div class="card">
<form method="POST" action="{{ route('ra.admin.mailbox-settings.save') }}">@csrf
<label for="mb-price">Price per mailbox a month (£, leave empty if not decided)</label>
<input id="mb-price" name="price" inputmode="decimal" value="{{ old('price', $row && $row->price_pence !== null ? number_format($row->price_pence / 100, 2, '.', '') : '') }}">
@error('price')<p style="color:#b42318">{{ $message }}</p>@enderror
<label for="mb-trial">Free trial for each new mailbox (days)</label>
<input id="mb-trial" name="trial_days" type="number" min="0" max="365" required value="{{ old('trial_days', $row->trial_days ?? 0) }}">
@error('trial_days')<p style="color:#b42318">{{ $message }}</p>@enderror
<p><button class="btn primary" type="submit">Save mailbox settings</button></p>
</form>
@if($row)<p class="muted">Now: {{ $row->price_pence === null ? 'no price set' : '£'.number_format($row->price_pence / 100, 2).' a month per mailbox' }}, {{ $row->trial_days }} day{{ $row->trial_days == 1 ? '' : 's' }} free.</p>@endif
</div>
@endsection
