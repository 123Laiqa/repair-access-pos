@extends('ra.layout')
@section('title','Shop delivery and trial start')
@section('topbar','Shop delivery and trial start')
@section('content')
@php $fmt = fn ($d) => $d ? \Carbon\CarbonImmutable::parse($d)->format('j M Y') : '—'; @endphp
<div class="pagehead"><div><div class="eyebrow">Super admin · <a href="{{ route('ra.admin.billing') }}">Commissions &amp; billing</a></div><h1>Shop delivery and trial start</h1>
<p class="sub">A shop's free trial starts on the day it is delivered to the customer. Until you set that date, nothing is charged, the trial does not count down and the shop is never suspended for payment.</p>@if(\App\Services\RaTestDataClear::enabled())<p class="sub">Handing one over? <a href="{{ route('ra.admin.clear-test-data') }}">Clear its test data</a> first.</p>@endif</div></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
@unless($switchOn)<div class="notice" id="delivery-switch-off">New shops are not held for delivery right now (the switch is off). Shops already waiting below still wait until you set their delivered date.</div>@endunless

<div class="card" id="delivery-list"><h2>Shops</h2>
@if(!count($rows))<p class="muted">No shops have a plan yet.</p>@else
<table class="table"><thead><tr><th>Shop</th><th>Delivery</th><th>Free trial</th><th>First payment</th><th></th></tr></thead><tbody>
@foreach($rows as $row)
<tr id="delivery-{{ $row->ra_shop_id }}"><td>{{ $row->shop_name }}@if($row->paid_offline ?? false) <span class="pill pending">Paid offline</span>@endif</td>
@if($row->awaiting_delivery)
<td><span class="pill warn">Waiting for delivery</span></td><td class="muted">Starts on delivery</td><td class="muted">Not before delivery</td>
<td><form method="POST" action="{{ route('ra.admin.billing.delivery.delivered', $row->ra_shop_id) }}">@csrf
<label class="sr-only" for="delivered-{{ $row->ra_shop_id }}">Delivered on</label>
<input id="delivered-{{ $row->ra_shop_id }}" type="date" name="delivered_on" value="{{ $today->toDateString() }}" max="{{ $today->toDateString() }}" required>
<button class="btn" type="submit">Mark delivered</button></form></td>
@else
<td>@if($row->delivered_on)Delivered {{ $fmt($row->delivered_on) }}@else<span class="muted">Not held</span>@endif</td>
<td>{{ $fmt($row->started_on ?? null) !== '—' ? $fmt($row->started_on).' to '.$fmt($row->trial_ends_on) : 'Until '.$fmt($row->trial_ends_on) }}</td>
<td>{{ $row->cancelled_at ? 'Cancelled' : $fmt($row->first_charge_on) }}</td>
<td>@if(!$row->cancelled_at && !$row->cancel_requested_at && !(int) $row->paid_count)
<form method="POST" action="{{ route('ra.admin.billing.delivery.hold', $row->ra_shop_id) }}">@csrf<button class="btn light" type="submit">Hold until delivered</button></form>@endif</td>
@endif
</tr>
@endforeach
</tbody></table>
<p class="muted">The delivered date is day 1 of the trial. All the plan's dates are counted from it with the numbers the owner accepted. "Hold until delivered" is only offered while nothing has been paid on the plan.</p>
@endif</div>
@endsection
