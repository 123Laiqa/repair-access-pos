@extends('ra.layout')
@section('title', 'Wallet')
@section('topbar', 'Wallet')
@section('content')
@php $money = fn ($p) => \App\Services\RaWallet::money((int) $p); @endphp
<div class="pagehead"><div><span class="eyebrow">Money</span><h1>Wallet</h1>
<p class="sub">Your trade earnings, Repair Access commission and invite credit in one place. Trade payments go straight to your own Stripe account: Repair Access never holds your money.</p></div>
@if(\App\Services\RaWallet::invitesOn())<a class="btn light" href="{{ route('ra.invite') }}">Invite shops</a>@endif</div>
@if($sample)<div class="notice" role="note">Sample mode: no money moves and no Stripe account is created.</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
<div class="stat"><span class="muted">Earnings</span><b data-wallet="earnings">{{ $money($summary['earnings']) }}</b></div>
<div class="stat"><span class="muted">Commission</span><b data-wallet="commission">{{ $money($summary['commission']) }}</b></div>
<div class="stat"><span class="muted">Net amount</span><b data-wallet="net">{{ $money($summary['net']) }}</b></div>
<div class="stat"><span class="muted">Invite credit</span><b data-wallet="credit">{{ $money($summary['referral_credit']) }}</b></div>
<div class="stat"><span class="muted">Credit left to spend</span><b data-wallet="spendable">{{ $money($summary['spendable']) }}</b></div>
</div>

<div class="card">
<h2>Payment account</h2>
@if($account->status === 'active')
<p>Connected to Stripe. @if($trader)Invited shops can pay your accepted trade orders; Stripe pays you after taking the Repair Access commission.@endif</p>
@else
<p>{{ $account->status === 'pending' ? 'Stripe still needs some details from you.' : 'Connect a Stripe account so invited shops can pay you through Repair Access.' }}
You can keep using SumUp or any other card machine for your normal sales.</p>
<form method="POST" action="{{ route('ra.wallet.connect') }}">@csrf<button class="btn primary" type="submit">{{ $account->status === 'pending' ? 'Finish Stripe sign-up' : 'Connect with Stripe' }}</button></form>
@endif
</div>

@unless(\App\Services\RaAppWeb::inside())<div class="card">
<h2>Subscriptions</h2>
<form method="POST" action="{{ route('ra.wallet.subscriptions') }}">@csrf
<label style="display:flex;gap:8px;align-items:center"><input type="hidden" name="use_for_subscriptions" value="0"><input type="checkbox" name="use_for_subscriptions" value="1" @checked($account->use_for_subscriptions)> Use my wallet credit for Repair Access subscriptions first, then my card</label>
<button class="btn light small" type="submit" style="margin-top:8px">Save</button></form>
</div>@endunless

<div class="card">
<h2>History</h2>
@if($entries->isEmpty())<p class="empty">Nothing yet.</p>
@else
<div class="table-wrap"><table><thead><tr><th>Date</th><th>What</th><th>Amount</th></tr></thead><tbody>
@foreach($entries as $e)<tr><td>{{ \Illuminate\Support\Carbon::parse($e->created_at)->format('j M Y') }}</td><td>{{ $e->description }}</td><td>{{ $money($e->amount_pence) }}</td></tr>@endforeach
</tbody></table></div>
@endif
</div>
@endsection
