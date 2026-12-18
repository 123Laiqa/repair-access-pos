@extends('ra.layout')
@section('title', 'Invites and wallet')
@section('topbar', 'Invites and wallet')
@section('content')
@php $money = fn ($p) => \App\Services\RaWallet::money((int) $p); @endphp
<div class="pagehead"><div><span class="eyebrow">Super Admin</span><h1>Invites and wallet</h1>
<p class="sub">Invite credit for retail shops, and trade payments taken through Stripe Connect. Trade payment commission is set in Platform billing as "Trade payment commission"; with no rule it is {{ rtrim(rtrim(number_format($defaultBps / 100, 2), '0'), '.') }}%.</p></div></div>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Invite credit per shop</h2>
<form method="POST" action="{{ route('ra.admin.wallet.credit') }}" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">@csrf
<div class="field"><label for="credit">Credit (£), after the invited shop's first month</label><input id="credit" name="credit" inputmode="decimal" value="{{ $credit !== null ? number_format($credit / 100, 2, '.', '') : '' }}" placeholder="Not set"></div>
<button class="btn primary" type="submit">Save</button></form>
<p class="muted">Leave empty to keep it "to be confirmed": no credit is added until an amount is set. Provider: {{ $provider === 'stripe' ? 'Stripe Connect' : 'sample mode' }}.</p></div>
<div class="card"><h2>Referrals</h2>
@if($referrals->isEmpty())<p class="empty">No referrals yet.</p>@else
<div class="table-wrap"><table><thead><tr><th>Invited by</th><th>Shop</th><th>Status</th><th>Credit</th></tr></thead><tbody>
@foreach($referrals as $r)<tr><td>{{ $r->referrer }}</td><td>{{ $r->referred }} ({{ $r->referred_status }})</td><td>{{ $r->status }}</td><td>{{ $r->credit_pence !== null ? $money($r->credit_pence) : '—' }}</td></tr>@endforeach
</tbody></table></div>@endif</div>
<div class="card"><h2>Trade payments</h2>
@if($payments->isEmpty())<p class="empty">No trade payments yet.</p>@else
<div class="table-wrap"><table><thead><tr><th>Order</th><th>Buyer</th><th>Trader</th><th>Total</th><th>Commission</th><th>Net</th><th>Status</th></tr></thead><tbody>
@foreach($payments as $p)<tr><td>{{ \App\Services\RaTradeBuying::ref($p->trade_order_id) }}</td><td>{{ $p->buyer }}</td><td>{{ $p->trader }}</td><td>{{ $money($p->total_pence) }}</td><td>{{ $money($p->commission_pence) }}</td><td>{{ $money($p->net_pence) }}</td><td>{{ $p->status }}{{ $p->provider === 'fake' ? ' (sample)' : '' }}</td></tr>@endforeach
</tbody></table></div>@endif</div>
@endsection
