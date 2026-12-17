@extends('ra.layout')
@section('title','Discounts and promo codes')
@section('topbar','Discounts and promo codes')
@section('content')
@php $gbp = fn($p) => '£'.number_format(((int) $p)/100, 2); @endphp
<div class="page-head"><div><div class="eyebrow">TILL</div><h1>Discounts and promo codes</h1>
<p class="muted">Staff give a discount at checkout with a reason, up to the limit for their role, or enter a promo code. Every discount is listed below.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

@if(\App\Services\RaGiveaways::available())
<div class="card"><h2>Giveaways</h2><p class="muted">Free prize draws with local and UK-wide winners, terms shown up front and a random draw once they close.</p>
<a class="btn light" href="{{ route('ra.giveaways') }}">Manage giveaways</a></div>
@endif

@if($codesOn)
<div class="card"><h2>Highest manual discount by role</h2>
<form method="POST" action="{{ route('ra.discounts.limits') }}" class="grid">@csrf
<label>Managers (%) <input type="number" name="manager" min="0" max="100" value="{{ $limits['manager'] }}"></label>
<label>Cashiers (%) <input type="number" name="cashier" min="0" max="100" value="{{ $limits['cashier'] }}"></label>
<button class="btn primary" type="submit">Save</button></form>
<p class="muted">Owners can give any discount. Set a role to 0 to stop it giving manual discounts.</p></div>

<div class="card"><h2>Promo codes</h2>
<table><thead><tr><th>Code</th><th>Discount</th><th>On</th><th>Dates</th><th>Used</th><th></th></tr></thead><tbody>
@forelse($promos as $p)<tr><td><strong>{{ $p->code }}</strong>@if($p->description)<br><span class="muted">{{ $p->description }}</span>@endif</td>
<td>{{ $p->kind === 'percent' ? $p->value.'% off' : $gbp($p->value).' off each item' }}@if($p->min_spend_pence)<br><span class="muted">spend {{ $gbp($p->min_spend_pence) }}+</span>@endif</td>
<td>{{ $p->category ?: 'Everything' }}</td><td>{{ $p->starts_on ?: 'now' }} to {{ $p->ends_on ?: 'no end' }}</td>
<td>{{ $p->uses }}{{ $p->max_uses ? ' of '.$p->max_uses : '' }}</td>
<td><form method="POST" action="{{ route('ra.discounts.toggle', $p->id) }}">@csrf<button class="btn light small" type="submit">{{ $p->active ? 'Pause' : 'Resume' }}</button></form></td></tr>
@empty<tr><td colspan="6" class="muted">No promo codes yet.</td></tr>@endforelse</tbody></table>
<h3>New promo code</h3>
<form method="POST" action="{{ route('ra.discounts.promo') }}" class="grid">@csrf
<label>Code <input name="code" maxlength="30" required placeholder="XMAS10"></label>
<label>Type <select name="kind"><option value="percent">Percent off</option><option value="amount">£ off each item</option></select></label>
<label>Amount <input name="value" type="number" step="0.01" min="0.01" required></label>
<label>Only this product category (optional) <input name="category" maxlength="100"></label>
<label>Minimum spend £ (optional) <input name="min_spend" type="number" step="0.01" min="0"></label>
<label>Starts <input name="starts_on" type="date"></label><label>Ends <input name="ends_on" type="date"></label>
<label>Use limit (optional) <input name="max_uses" type="number" min="1"></label>
<label>Note for staff (optional) <input name="description" maxlength="160"></label>
<button class="btn primary" type="submit">Add code</button></form></div>

<div class="card"><h2>Discount log</h2>
<table><thead><tr><th>Sale</th><th>When</th><th>Staff</th><th>Discount</th><th>Reason or code</th></tr></thead><tbody>
@forelse($log as $d)<tr><td><a href="{{ route('ra.sales.show', $d->ra_sale_id) }}">#{{ $d->ra_sale_id }}</a></td><td>{{ \Carbon\Carbon::parse($d->created_at)->format('j M H:i') }}</td>
<td>{{ $d->staff_name }} ({{ $d->given_by_role }})</td><td>{{ $gbp($d->discount_pence) }} of {{ $gbp($d->before_pence) }}@if($d->percent) ({{ $d->percent }}%)@endif</td>
<td>{{ $d->kind === 'promo' ? 'Code '.$d->code : $d->reason }}</td></tr>
@empty<tr><td colspan="5" class="muted">No discounts yet.</td></tr>@endforelse</tbody></table></div>
@endif

@if($multibuyOn)
<div class="card"><h2>Multibuy offers</h2>
<p class="muted">Offers come off at the till by themselves on new counter sales. Each product joins one offer at most (the oldest that fits).</p>
<table><thead><tr><th>Offer</th><th>Deal</th><th>Dates</th><th>With promo codes</th><th></th></tr></thead><tbody>
@forelse($offers as $o)<tr><td><strong>{{ $o->name }}</strong></td><td>{{ \App\Services\RaMultibuy::describe($o) }}</td>
<td>{{ $o->starts_on ?: 'now' }} to {{ $o->ends_on ?: 'no end' }}</td><td>{{ $o->stack_with_codes ? 'Allowed' : 'Not allowed' }}</td>
<td><form method="POST" action="{{ route('ra.discounts.offer.toggle', $o->id) }}">@csrf<button class="btn light small" type="submit">{{ $o->active ? 'Pause' : 'Resume' }}</button></form></td></tr>
@empty<tr><td colspan="5" class="muted">No offers yet.</td></tr>@endforelse</tbody></table>
<h3>New offer</h3>
<form method="POST" action="{{ route('ra.discounts.offer') }}" class="grid">@csrf
<label>Name <input name="name" maxlength="80" required placeholder="Cases 3 for £20"></label>
<label>Type <select name="kind"><option value="free">Buy some, get some free</option><option value="bundle">A set number for a set price</option></select></label>
<label>Buy (how many) <input name="buy_qty" type="number" min="1" max="50" required value="2"></label>
<label>Free (for buy-get-free) <input name="free_qty" type="number" min="1" max="50" value="1"></label>
<label>Bundle price £ (for a set price) <input name="bundle_price" type="number" step="0.01" min="0.01"></label>
<label>Only this SKU (optional) <input name="product_sku" maxlength="100"></label>
<label>Or only this category (optional) <input name="category" maxlength="100"></label>
<label>Starts <input name="starts_on" type="date"></label><label>Ends <input name="ends_on" type="date"></label>
<label><input type="checkbox" name="stack_with_codes" value="1"> Promo codes can be used on top</label>
<button class="btn primary" type="submit">Add offer</button></form></div>
<div class="card"><h2>Offer savings</h2><table><thead><tr><th>Sale</th><th>Offer</th><th>Saved</th></tr></thead><tbody>
@forelse($offerLog as $l)<tr><td><a href="{{ route('ra.sales.show', $l->ra_sale_id) }}">#{{ $l->ra_sale_id }}</a></td><td>{{ $l->name }} (x{{ $l->groups }})</td><td>{{ $gbp($l->discount_pence) }}</td></tr>
@empty<tr><td colspan="3" class="muted">No offers used yet.</td></tr>@endforelse</tbody></table></div>
@endif
@endsection
