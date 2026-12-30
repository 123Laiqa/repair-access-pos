@extends('ra.layout')
@section('title','Billing')
@section('topbar','Billing')
@section('content')
@php($gbp = fn($p) => '£'.number_format(((int)$p)/100, 2))
<div class="pagehead"><div><div class="eyebrow">Your account</div><h1>Billing</h1><p class="sub">Monthly statements of your Repair Access subscription, fees and commissions.</p></div>@php($bank = \App\Services\RaBankTransfer::open((int) auth()->user()->ra_shop_id))
@if($bank || \App\Services\RaDirectDebit::enabled())<div class="actions">@if($bank)<a class="btn light" href="{{ route('ra.billing.bank') }}">Top-ups and plans by bank transfer</a>@endif @if(\App\Services\RaDirectDebit::enabled())<a class="btn light" href="{{ route('ra.direct-debit') }}">How you pay</a>@endif</div>@endif</div>
@if(request('paid'))<div class="notice success">Thank you. Your payment is being confirmed and the statement will show as paid shortly.</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
@forelse($statements as $s)
<div class="card"><h2>{{ \Carbon\Carbon::createFromFormat('!Y-m',$s->period)->format('F Y') }} — {{ $gbp($s->total_pence) }} <span class="muted">({{ $s->status === 'paid' ? 'paid '.$s->paid_at : 'to pay' }})</span></h2>
<table><thead><tr><th>Fee</th><th>For</th><th>Amount</th></tr></thead><tbody>
@foreach($charges[$s->id] ?? [] as $c)<tr><td>{{ $types[$c->fee_type][0] ?? $c->fee_type }}</td><td>{{ $c->description }}</td><td>{{ $gbp($c->amount_pence) }}</td></tr>@endforeach
</tbody></table>
@if(($s->vat_rate_bps ?? null) !== null)
<p class="ra-vat-lines">Net {{ $gbp($s->net_pence) }} · VAT {{ $s->vat_rate_bps / 100 }}% {{ $gbp($s->vat_pence) }} · <strong>Total {{ $gbp($s->total_pence) }}</strong> <span class="muted">· VAT no. {{ $s->vat_number }}</span></p>
@endif
@if($s->status === 'open' && $s->total_pence > 0)
  @if($canPay)<form method="POST" action="{{ route('ra.billing.pay',$s->id) }}">@csrf<button class="btn">Pay {{ $gbp($s->total_pence) }} by card</button></form>
  @else<p class="muted">Card payment will be available soon. Repair Access will contact you about payment.</p>@endif
@endif
</div>
@empty<div class="card"><p class="muted">No statements yet.</p></div>@endforelse
@endsection
