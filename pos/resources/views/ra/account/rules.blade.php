@extends('ra.layout')
@section('title','Shop rules')
@section('content')
@php $f = $deposit ? rtrim(rtrim(number_format($deposit->amount / 100, 2, '.', ''), '0'), '.') : ''; $k = old('kind', $deposit->kind ?? 'off'); @endphp
<style>.sr{max-width:720px}.sr fieldset{border:0;margin:0;padding:0}.sr .pick{display:flex;gap:10px;align-items:flex-start;padding:11px 0;border-top:1px solid var(--stroke);font-weight:600}.sr .pick small{display:block;font-weight:400;color:#56697e}.sr .pick input{margin-top:3px;flex:none;width:18px;height:18px;min-height:0}</style>
<div class="pagehead"><div><h1>Shop rules</h1><p class="sub">How your team signs in, and what you ask for when a repair is handed over.</p></div></div>
<div class="card sr"><h2>Two-step sign-in</h2><p>Staff enter a code from their phone as well as a password. Owners and managers always use it. You can ask for it from the rest of your team too.</p>
<form method="POST" action="{{ route('ra.shop-rules.two-step') }}">@csrf<fieldset><legend class="sr-only">Who else must use two-step sign-in</legend>
<label class="pick"><input type="checkbox" checked disabled> <span>Owners and managers<small>Always on</small></span></label>
@foreach(\App\Services\Staff\RaAccountTools::EXTRA_ROLES as $r => $n)<label class="pick"><input type="checkbox" name="roles[]" value="{{ $r }}" @checked(in_array($r, $on, true))> <span>{{ $n }}<small>@if(!isset($counts[$r]))Nobody has this role yet @elseif($counts[$r][1] === 0){{ $counts[$r][0] === 1 ? 'The 1 person here already uses it' : 'All '.$counts[$r][0].' already use it' }}@else{{ $counts[$r][1] }} of {{ $counts[$r][0] }} still need to set it up @endif</small></span></label>@endforeach
</fieldset><p class="tiny">People without it are asked to set it up before they can carry on, so tell them first. Someone who must use it cannot take over a till with only a PIN.</p><button class="btn">Save sign-in rule</button></form></div>
<div class="card sr" id="deposit"><h2>Repair deposit</h2><p>Sometimes called a bench fee. It is suggested when a repair is booked in, and comes off the final price. Nothing is charged until your staff take the payment.</p>
<form method="POST" action="{{ route('ra.shop-rules.deposit') }}" class="form-grid">@csrf
<div class="field"><label for="sr-k">Ask for</label><select id="sr-k" name="kind"><option value="off">No deposit</option><option value="fixed" @selected($k === 'fixed')>A set amount (£)</option><option value="percent" @selected($k === 'percent')>A share of the quote (%)</option></select></div>
<div class="field"><label for="sr-a">Amount</label><input id="sr-a" name="amount" inputmode="decimal" maxlength="7" value="{{ old('amount', $f) }}" placeholder="Such as: 20"></div>
<div class="field full"><button class="btn">Save deposit</button></div></form>
@unless(\App\Services\Till\RaTillExtras::enabled((int) auth()->user()->ra_shop_id))<p class="tiny">To take deposits at the till, also switch on Till extras in Plugins.</p>@endunless</div>
@endsection
