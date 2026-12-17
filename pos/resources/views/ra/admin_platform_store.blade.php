@extends('ra.layout')
@section('title','Online platform prices')
@section('topbar','Online platform prices')
@section('content')
<style>.form-grid>.btn,.form-grid>button{grid-column:1/-1;justify-self:start;width:auto}.ra-check{display:flex!important;align-items:center;gap:10px;font-weight:600;margin:4px 0}.ra-check input{width:18px!important;height:18px!important;margin:0;flex:none}</style>
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Online platforms: prices and sales</h1><p class="sub">Set the setup and yearly fees shops pay for each website and app. Only products switched on appear in shops' POS.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if(!$stripeReady)<div class="notice">Payments are not set up: add RA_PLATFORM_STRIPE_SECRET and RA_PLATFORM_STRIPE_WEBHOOK_SECRET to the server settings, and point a Stripe webhook to {{ \App\Support\RaPortalHosts::serviceUrl('payments/platform/stripe/webhook', route('ra.store.webhook')) }} (events: checkout.session.completed, invoice.paid, invoice.payment_failed, customer.subscription.updated, customer.subscription.deleted).</div>@endif
@foreach($products as $p)
<div class="card"><form method="POST" action="{{ route('ra.admin.store.update',$p->id) }}" class="form-grid">@csrf
<div class="field"><label>Name</label><input name="name" value="{{ $p->name }}" required maxlength="120"></div>
<div class="field"><label>For</label><input value="{{ ucfirst($p->audience) }}" disabled></div>
<div class="field"><label>Description</label><textarea name="description" maxlength="1000">{{ $p->description }}</textarea></div>
<div class="field"><label>Setup fee (£)</label><input name="setup_fee" type="number" min="0" step="0.01" value="{{ number_format($p->setup_fee_pence/100,2,'.','') }}"></div>
<div class="field"><label>Yearly fee (£)</label><input name="annual_fee" type="number" min="0" step="0.01" value="{{ number_format($p->annual_fee_pence/100,2,'.','') }}"></div>
<label class="ra-check"><input type="checkbox" name="active" value="1" @checked($p->active)> On sale</label>
<button class="btn">Save</button></form></div>
@endforeach
<div class="card"><h2>Purchases</h2><div class="table-wrap"><table class="stack"><thead><tr><th>Shop</th><th>Product</th><th>Status</th><th>Setup</th><th>Yearly</th><th>Renews</th></tr></thead><tbody>
@forelse($subscriptions as $s)<tr><td>{{ $s->shop_name }}</td><td>{{ $s->product_name }}</td><td>{{ $s->status }}</td><td>£{{ number_format($s->setup_fee_pence/100,2) }}</td><td>£{{ number_format($s->annual_fee_pence/100,2) }}</td><td>{{ $s->current_period_end }}</td></tr>
@empty<tr><td colspan="6">No purchases yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
