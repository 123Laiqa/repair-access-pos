@extends('ra.layout')
@section('title','Customer links and updates')
@section('topbar','Customer links and updates')
@section('content')
@php $gbp = fn($p) => '£'.number_format(((int) $p)/100, 2); @endphp
<div class="page-head"><div><div class="eyebrow">REPAIR RA-R{{ $repair->id }}</div><h1>Customer links and updates</h1>
<p class="muted">{{ $repair->device_brand }} {{ $repair->device_model }} · {{ $customer->name ?? 'Customer' }}</p></div>
<a class="btn light" href="{{ route('ra.repairs.show', $repair->slug ?: $repair->id) }}">Back to repair</a></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

<div class="card"><h2>Repair tracking page</h2>
@if(!$linksOn)<p class="muted">Customer links are switched off on this server.</p>
@else
<p>The customer can follow this repair without signing in. The page shows the device, status and your branch details. It never shows their name, phone, email or IMEI.</p>
<p><input type="text" readonly value="{{ $trackUrl }}" style="width:100%" onclick="this.select()"></p>
<p><img alt="QR code for the tracking page" width="140" height="140" src="https://api.qrserver.com/v1/create-qr-code/?size=140x140&amp;data={{ urlencode($trackUrl) }}" data-qr-fallback hidden></p>
@if(in_array(auth()->user()->ra_role, ['owner','manager'], true))
<form method="POST" action="{{ route('ra.comms.track-renew', $repair->id) }}">@csrf<button class="btn light" type="submit">Stop the old link and make a new one</button></form>
@endif
@endif</div>

<div class="card"><h2>Quote approval link</h2>
@if(!$linksOn)<p class="muted">Customer links are switched off on this server.</p>
@else
<p>The customer opens the latest quote and taps Approve or Decline. Their answer is saved on the quote and in the repair history.</p>
@if(session('quote_url'))<p><input type="text" readonly value="{{ session('quote_url') }}" style="width:100%" onclick="this.select()"></p>@endif
<form method="POST" action="{{ route('ra.comms.quote-link', $repair->id) }}">@csrf<button class="btn primary" type="submit">Get quote approval link</button></form>
@endif</div>

<div class="card"><h2>Text message updates</h2>
@if(!$smsOn)<p class="muted">Text messages are switched off on this server.</p>
@elseif(!$smsSettings->enabled)<p class="muted">Your shop hasn’t switched on text updates yet. The owner can do it in <a href="{{ route('ra.sms') }}">Text messages</a>.</p>
@else
@if(!$smsPhone)<p>Add a valid mobile number to the customer to send texts.</p>
@else
<p>Texts go to {{ $smsPhone }} each time the status changes. Each text uses 1 credit (2 if it’s long).</p>
<form method="POST" action="{{ route('ra.comms.sms-consent', $repair->id) }}">@csrf
@if($pref && $pref->enabled)
<input type="hidden" name="enabled" value="0"><button class="btn light" type="submit">Stop text updates</button>
@else
<input type="hidden" name="enabled" value="1">
<label><input type="checkbox" name="consent" value="1" required> The customer agreed to get repair updates by text.</label>
<button class="btn primary" type="submit">Send text updates</button>
@endif
</form>
@endif
@if($sms->count())<table class="table"><thead><tr><th>Sent</th><th>Message</th><th>Status</th></tr></thead><tbody>
@foreach($sms as $m)<tr><td>{{ $m->sent_at ?? $m->created_at }}</td><td>{{ $m->body }}</td><td>{{ str_replace('_',' ',$m->status) }}</td></tr>@endforeach
</tbody></table>@endif
@endif</div>

<div class="card"><h2>Pay by link</h2>
@if(!$payOn)<p class="muted">Pay-by-link is switched off on this server.</p>
@else
@if(session('pay_url'))<p><input type="text" readonly value="{{ session('pay_url') }}" style="width:100%" onclick="this.select()"></p>@endif
@php($plDeposit = $payLinks->where('status', 'paid')->isEmpty() ? \App\Services\Staff\RaAccountTools::deposit((int) $repair->ra_shop_id, (int) $repair->quote_pence, (int) $repair->quote_pence) : 0)
<form method="POST" action="{{ route('ra.comms.pay-link', $repair->id) }}">@csrf
<label>For <select name="purpose"><option value="deposit">Deposit</option><option value="balance">Balance to pay</option></select></label>
<label>Amount (£) <input type="number" name="amount" step="0.01" min="1" max="10000" required value="{{ $plDeposit >= 100 ? number_format($plDeposit / 100, 2, '.', '') : '' }}"></label>
<label>What it’s for <input type="text" name="description" maxlength="200" placeholder="Screen repair deposit"></label>
<button class="btn primary" type="submit">Make payment link</button></form>
@if($payLinks->count())<table class="table"><thead><tr><th>For</th><th>Amount</th><th>Status</th><th>Link</th><th></th></tr></thead><tbody>
@foreach($payLinks as $l)<tr><td>{{ ucfirst($l->purpose) }}</td><td>{{ $gbp($l->amount_pence) }}</td><td>{{ $l->status }}@if($l->paid_at) {{ $l->paid_at }}@endif</td>
<td>@if($l->url)<input type="text" readonly value="{{ $l->url }}" onclick="this.select()">@endif</td>
<td>@if($l->status==='open')<form method="POST" action="{{ route('ra.comms.pay-cancel', [$repair->id, $l->id]) }}">@csrf<button class="btn light" type="submit">Cancel</button></form>@endif
@if($l->status==='paying')<form method="POST" action="{{ route('ra.comms.pay-check', [$repair->id, $l->id]) }}">@csrf<button class="btn light" type="submit">Check payment</button></form>@endif</td></tr>@endforeach
</tbody></table>@endif
@endif</div>
<script>document.querySelectorAll('[data-qr-fallback]').forEach(function(i){i.onload=function(){i.hidden=false;};});</script>
@endsection
