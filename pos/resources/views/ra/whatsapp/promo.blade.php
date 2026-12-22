@extends('ra.layout')
@section('title','WhatsApp offer')
@section('topbar','WhatsApp offers')
@section('content')
<div class="pagehead"><div><div class="eyebrow">WhatsApp offer · {{ ucfirst($p->status) }}</div><h1>{{ $p->title }}</h1></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.whatsapp.promos') }}">All offers</a></div></div>
@if(session('status'))<div class="notice">{{ session('status') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card" id="promo-preview"><h2>What customers will see</h2>
<p class="tiny">Sent with your approved WhatsApp offer template ({{ $preview['template'] }}) from your shop's own number.</p>
<blockquote style="border-left:4px solid #25d366;padding:8px 12px;margin:8px 0"><b>{{ $preview['shop'] }}</b><br>{{ $preview['text'] }}<br><span class="tiny">Don't want offers? Tap the stop link (added for each customer).</span></blockquote>
@if($p->status === 'draft')<p><b>{{ $preview['audience'] }}</b> {{ $preview['audience'] === 1 ? 'customer' : 'customers' }} would receive this now.</p>
@if(!$preview['ready'])<div class="notice error">Connect your shop's own WhatsApp number, and wait for Meta to approve the offer message, before sending offers.</div>@endif
@if(isset($preview['usage']['free']))<p><strong>Meta charges your shop for each customer this is sent to</strong>, at its offer price. <a href="https://whatsappbusiness.com/products/platform-pricing/" target="_blank" rel="noopener">See Meta's prices</a></p>@endif
@if($preview['usage'] && $preview['usage']['cap'])<p class="tiny">This month: {{ $preview['usage']['used'] }} of {{ $preview['usage']['cap'] }} WhatsApp messages used. Each offer message counts.</p>@endif
@else<p>Sent {{ $p->sent }} · skipped {{ $p->skipped }} · failed {{ $p->failed }} · of {{ $p->audience }}@if($p->approved_at) · approved {{ \Carbon\Carbon::parse($p->approved_at)->format('j M Y H:i') }}@endif</p>@endif
</div>
@if($p->status === 'draft')
  @if($isOwner)
  <div class="card" id="promo-approve"><h2>Approve this send</h2>
  <form method="POST" action="{{ route('ra.whatsapp.promos.approve', $p->id) }}">@csrf<input type="hidden" name="hash" value="{{ $preview['hash'] }}">
  <p><label><input type="checkbox" name="confirm" value="1" required> I approve sending this exact offer once to the {{ $preview['audience'] }} customers who agreed to WhatsApp offers.</label></p>
  <button class="btn" @disabled(!$preview['ready'] || $preview['audience'] < 1)>Approve and send</button></form></div>
  @else<div class="notice">Only the shop owner can approve sending this offer.</div>@endif
  <div class="card"><h2>Edit draft</h2><form method="POST" action="{{ route('ra.whatsapp.promos.update', $p->id) }}">@csrf
  @include('ra.whatsapp._promo_form')<button class="btn soft">Save changes</button></form></div>
@endif
@if(in_array($p->status, ['draft', 'approved', 'sending'], true))
<form method="POST" action="{{ route('ra.whatsapp.promos.cancel', $p->id) }}">@csrf<button class="btn light">Cancel this offer</button></form>
@endif
@if($recipients->isNotEmpty())
<div class="card"><h2>Recipients</h2><table class="table"><thead><tr><th>Customer</th><th>Number</th><th>Status</th><th>Note</th></tr></thead><tbody>
@foreach($recipients as $x)<tr><td>{{ $x->name ?? '#'.$x->ra_customer_id }}</td><td>{{ $x->to_e164 }}</td><td>{{ ucfirst($x->status) }}</td><td>{{ $x->note }}</td></tr>@endforeach
</tbody></table></div>
@endif
@endsection
