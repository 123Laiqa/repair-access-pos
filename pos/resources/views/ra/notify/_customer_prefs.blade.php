@if(\App\Services\RaCustomerNotifyPrefs::available())
@php
$notify = \App\Services\RaCustomerNotifyPrefs::get((int) $customer->ra_shop_id, (int) $customer->id);
@endphp
<section class="card" id="repair-updates" style="margin-top:16px"><h2>Repair updates</h2>
<p class="sub">How this customer wants to hear about their own repairs. This is separate from marketing choices. Untick a channel the customer asked not to be used.</p>
<form method="POST" action="{{ route('ra.customers.notify-prefs', $customer->id) }}">@csrf
@foreach(\App\Services\RaCustomerNotifyPrefs::CHANNELS as $key => $label)
<input type="hidden" name="{{ $key }}" value="0"><label class="check-row" style="display:block;margin:4px 0"><input type="checkbox" name="{{ $key }}" value="1" @checked($notify[$key])> {{ $label }}</label>
@endforeach
<button class="btn" type="submit">Save repair update choices</button></form></section>
@endif
