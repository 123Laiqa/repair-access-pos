@extends('ra.layout')
@section('title','Text messages')
@section('topbar','Text messages')
@section('content')
<div class="page-head"><div><div class="eyebrow">SHOP SETTINGS</div><h1>Text messages</h1>
<p class="muted">Customers who agree get a text when their repair status changes. 1 credit = 1 text (long texts use 2).</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
<div class="card"><h2>Credits: {{ number_format($balance) }}</h2>
@if($provider==='fake')<p class="muted">Test mode: texts are recorded here but not sent to phones.</p>@endif
@if(\App\Services\RaAppWeb::inside())@elseif($bundles->count())<p>Credit bundles:</p><ul>@foreach($bundles as $b)<li>{{ $b->name }}: {{ number_format($b->credits) }} texts for £{{ number_format($b->price_pence/100,2) }}</li>@endforeach</ul>
<p class="muted">To buy a bundle, ask Repair Access support. Card checkout for bundles comes later.</p>@endif</div>
<div class="card"><h2>Settings</h2><form method="POST" action="{{ route('ra.sms') }}">@csrf
@foreach(['enabled'=>'Send text messages from this shop','repair_updates'=>'Text repair status changes','include_tracking_link'=>'Add the tracking link to each text'] as $k=>$label)
<input type="hidden" name="{{ $k }}" value="0"><label><input type="checkbox" name="{{ $k }}" value="1" @checked($settings->$k)> {{ $label }}</label><br>
@endforeach
@if($whatsapp ?? false)
<fieldset style="margin-top:12px"><legend>How to send updates</legend>
<label><input type="radio" name="channel" value="sms" @checked(($settings->channel ?? 'sms') === 'sms')> Text message</label><br>
<label><input type="radio" name="channel" value="whatsapp" @checked(($settings->channel ?? 'sms') === 'whatsapp')> WhatsApp (1 credit a message)</label><br>
<input type="hidden" name="whatsapp_fallback_sms" value="0"><label><input type="checkbox" name="whatsapp_fallback_sms" value="1" @checked($settings->whatsapp_fallback_sms ?? true)> If WhatsApp can't deliver it, send a text instead</label>
@if($whatsappTest)<p class="muted">Test mode: WhatsApp messages are recorded but not sent.</p>@endif
<p class="muted">Customers who reply STOP on WhatsApp get no more repair updates from this shop.</p></fieldset>
@endif
<button class="btn primary" type="submit">Save</button></form></div>
<div class="card"><h2>Credit history</h2>
<table class="table"><thead><tr><th>When</th><th>Change</th><th>Balance</th><th>Why</th></tr></thead><tbody>
@forelse($ledger as $l)<tr><td>{{ $l->created_at }}</td><td>{{ $l->change > 0 ? '+' : '' }}{{ $l->change }}</td><td>{{ $l->balance_after }}</td><td>{{ $l->reason }} {{ $l->note }}</td></tr>
@empty<tr><td colspan="4">No credits yet.</td></tr>@endforelse</tbody></table></div>
@endsection
