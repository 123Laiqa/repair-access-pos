@extends('ra.layout')
@section('title','Direct Debit')
@section('topbar','Direct Debit')
@section('content')
@php($gbp = fn($p) => '£'.number_format(((int)$p)/100, 2))
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Direct Debit</h1>
<p class="sub">Shop mandates, collections and trade commission. Collections are {{ $collecting ? 'ON' : 'off' }}: they need RA_DD_COLLECTIONS, platform charging on and "Keep it free" off.</p></div></div>
<div class="card"><h2>Mandates</h2><table><thead><tr><th>Shop</th><th>Status</th><th>Account</th><th>Check</th><th>Updated</th></tr></thead><tbody>
@forelse($mandates as $m)<tr><td>{{ $names[$m->ra_shop_id] ?? $m->ra_shop_id }}</td><td>{{ $m->status }}</td><td>{{ $m->bank_last4 ? '····'.$m->bank_last4 : '—' }}</td><td>{{ $m->needs_check ? 'Needs check: '.$m->check_reason : '' }}</td><td>{{ $m->updated_at }}</td></tr>
@empty<tr><td colspan="5" class="muted">No mandates yet.</td></tr>@endforelse
</tbody></table></div>
<div class="card"><h2>Trade commission owed</h2><table><thead><tr><th>Trader</th><th>Owed</th><th>Oldest</th></tr></thead><tbody>
@forelse($commission as $c)<tr><td>{{ $names[$c->trader_shop_id] ?? $c->trader_shop_id }}</td><td>{{ $gbp($c->owed) }}</td><td>{{ $c->oldest }}</td></tr>
@empty<tr><td colspan="3" class="muted">Nothing owed.</td></tr>@endforelse
</tbody></table></div>
<div class="card"><h2>Collections</h2><table><thead><tr><th>Shop</th><th>For</th><th>Amount</th><th>Method</th><th>Status</th><th>Reason</th></tr></thead><tbody>
@forelse($collections as $c)<tr><td>{{ $names[$c->ra_shop_id] ?? $c->ra_shop_id }}</td><td>{{ $c->kind }} {{ $c->ref }}</td><td>{{ $gbp($c->amount_pence) }}</td><td>{{ $c->method }}</td><td>{{ $c->status }}</td><td>{{ $c->failure_reason }}</td></tr>
@empty<tr><td colspan="6" class="muted">No collections yet.</td></tr>@endforelse
</tbody></table></div>
@endsection
