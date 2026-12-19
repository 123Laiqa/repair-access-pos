@extends('ra.layout')
@section('title','How you pay')
@section('topbar','How you pay')
@section('content')
@php($gbp = fn($p) => '£'.number_format(((int)$p)/100, 2))
<div class="pagehead"><div><div class="eyebrow">Your account</div><h1>How you pay</h1>
<p class="sub">Repair Access bills are collected by Direct Debit. Your card is kept as a backup if a Direct Debit payment fails.</p></div>
<div class="actions"><a class="btn light" href="{{ route('ra.billing') }}">Statements</a></div></div>
@if(session('status'))<div class="notice success">{{ session('status') }}</div>@endif
@if(request('cancelled'))<div class="notice">Direct Debit setup was cancelled. Nothing was changed.</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif

<div class="card"><h2>Direct Debit</h2>
@if(!$mandate || in_array($mandate->status, ['setting_up','inactive'], true))
  <p>Set up a Direct Debit from your business bank account. You enter your bank details on Stripe's secure page, which also shows the Direct Debit Guarantee. Repair Access never sees your full account number.</p>
  <form method="POST" action="{{ route('ra.direct-debit.start') }}">@csrf<button class="btn">Set up Direct Debit</button></form>
  @if($mandate && $mandate->status === 'inactive')<p class="muted">Your previous Direct Debit was cancelled. Set it up again to keep the Direct Debit perks.</p>@endif
@else
  <p><span class="badge {{ $mandate->status === 'active' ? 'ok' : '' }}">{{ $mandate->status === 'active' ? 'Active' : 'Being confirmed by your bank' }}</span>
  Account ending {{ $mandate->bank_last4 ?? '····' }}@if($mandate->sort_code) · sort code {{ $mandate->sort_code }}@endif</p>
  @if($mandate->status === 'pending')<p class="muted">Bacs Direct Debits take a few working days to confirm. Nothing is collected until then.</p>@endif
  @if($mandate->needs_check)<p class="notice">Your first Direct Debit payment did not go through. Repair Access will contact you to check your bank details.</p>@endif
@endif
</div>

<div class="card"><h2>Pay my bills by</h2>
<form method="POST" action="{{ route('ra.direct-debit.method') }}">@csrf
<label><input type="radio" name="method" value="direct_debit" @checked($method === 'direct_debit')> Direct Debit <span class="muted">(recommended)</span></label>
<details @if($method === 'card') open @endif><summary>Other options</summary>
<label><input type="radio" name="method" value="card" @checked($method === 'card')> Card @if(!$hasCard)<span class="muted">(no card saved yet)</span>@endif</label>
</details>
<button class="btn light">Save</button></form>
</div>

<div class="card"><h2>Direct Debit perks</h2>
<ul>@foreach($perks as $p)<li>{{ $p['label'] }} — {!! $p['on'] ? '<strong>on</strong>' : '<span class="muted">not yet</span>' !!}</li>@endforeach</ul>
</div>

@if($commission)
<div class="card"><h2>Trade commission</h2>
<p>Owed: <strong>{{ $gbp($commission['owed_pence']) }}</strong>. Collected by Direct Debit when it reaches {{ $gbp($commission['threshold_pence']) }} or at month end.</p>
@if($commission['paused'])<p class="notice">{{ $commission['paused'] }}</p>@endif
</div>
@endif

@if($collections->isNotEmpty())
<div class="card"><h2>Recent payments</h2><table><thead><tr><th>Date</th><th>For</th><th>Amount</th><th>Paid by</th><th>Status</th></tr></thead><tbody>
@foreach($collections as $c)<tr><td>{{ \Carbon\Carbon::parse($c->created_at)->format('j M Y') }}</td><td>{{ $c->kind === 'commission' ? 'Trade commission' : 'Statement' }}</td><td>{{ $gbp($c->amount_pence) }}</td><td>{{ $c->method === 'card' ? 'Card (backup)' : 'Direct Debit' }}</td><td>{{ ucfirst($c->status) }}</td></tr>@endforeach
</tbody></table></div>
@endif
@endsection
