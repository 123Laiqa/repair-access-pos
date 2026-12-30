@extends('ra.layout')
@section('title','Pay by bank transfer')
@section('topbar','Billing')
@section('content')
@php $B = \App\Services\RaBankTransfer::class; $vat = \App\Services\RaCompanyVat::rateOn(now('Europe/London')); $day = fn ($d) => \Carbon\Carbon::parse($d)->timezone('Europe/London')->format('j M Y'); @endphp
<style>.bt-packs{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px}.bt-packs form{border:1px solid var(--stroke);border-radius:12px;padding:16px;display:grid;gap:8px}.bt-packs b{font-size:24px;color:var(--dark)}
.bt-table{min-width:0}@media(max-width:700px){.bt-table thead{display:none}.bt-table tr{display:block;border-top:1px solid #eaf0f6;padding:10px 0}.bt-table td{display:block;border:0;padding:3px 0}}</style>
<div class="pagehead"><div><div class="eyebrow">Your account</div><h1>Pay by bank transfer</h1><p class="sub">Each payment has its own reference. What you paid for starts once we see the money in our bank.</p></div><div class="actions"><a class="btn light" href="{{ route('ra.billing') }}">Billing</a></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
@if($packs->isNotEmpty())
<div class="card" id="top-up"><h2>Top up Eva</h2><p class="muted">Minutes for your calls and push to talk with Eva. They are used after your usual minutes, and they don’t run out by date.@if($left > 0) You have {{ intdiv($left, 60) }} topped-up minutes left.@endif</p>
<div class="bt-packs">@foreach($packs as $k)<form method="POST" action="{{ route('ra.billing.bank.pay') }}">@csrf<input type="hidden" name="kind" value="topup"><input type="hidden" name="item" value="{{ $k->id }}"><input type="hidden" name="token" value="{{ \Illuminate\Support\Str::uuid() }}">
<b>{{ $B::money((int) $k->price_pence) }}@if($vat) <small style="font-size:14px;font-weight:500">plus VAT</small>@endif</b><span>{{ number_format($k->minutes) }} minutes with Eva</span><button class="btn">Pay by bank transfer</button></form>@endforeach</div></div>
@elseif($left > 0)<div class="card"><p>You have {{ intdiv($left, 60) }} topped-up minutes with Eva left.</p></div>@endif
@if($plans)<div class="card"><h2>Repair Agent plans</h2><p class="muted">Pick a plan, then pay for its first month. You get a new reference for each month.</p><p style="margin:0"><a class="btn light" href="{{ route('ra.marketing.plans') }}">See plans and prices</a></p></div>@endif
<div class="card"><h2>Your payments</h2>
@if($payments->isEmpty())<p class="muted">None yet.</p>@else
<table class="bt-table"><thead><tr><th>For</th><th>Amount</th><th>Reference</th><th>Date</th><th></th></tr></thead><tbody>
@foreach($payments as $p)<tr><td><a href="{{ route('ra.billing.bank.show', $p->id) }}"><strong>{{ $p->name }}</strong></a></td><td>{{ $B::money((int) $p->amount_pence) }}</td><td>{{ $p->reference }}</td><td>{{ $day($p->created_at) }}</td><td>@include('ra.bank_transfer._status', ['status' => $p->status, 'words' => $B::SHOP_SAYS])</td></tr>@endforeach
</tbody></table>@endif</div>
@endsection
