@extends('ra.layout')
@section('title','Discounts and promo codes')
@section('topbar','Discounts and promo codes')
@section('content')
@php $gbp = fn($p) => '£'.number_format(((int) $p)/100, 2); @endphp
<div class="page-head"><div><div class="eyebrow">TILL</div><h1>Discounts and promo codes</h1>
<p class="muted">Staff give a discount at checkout with a reason, up to the limit for their role, or enter a promo code. Every discount is listed below.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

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
@endsection
