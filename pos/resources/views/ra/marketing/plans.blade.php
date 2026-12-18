@extends('ra.layout')
@section('title','Marketing plans')
@section('topbar','Marketing Studio')
@section('content')
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Marketing plans</h1>
<p class="muted">Pick a plan before your marketing starts. Choosing a plan doesn’t charge you: Repair Access contacts you to set up payment, then switches your plan on.</p></div></div>
@include('ra.marketing._tabs')
@if($current)
<div class="alert {{ $current->status === 'subscribed' ? 'success' : '' }}">
@php $cp = $plans->firstWhere('id', $current->plan_id); @endphp
@if($current->status === 'subscribed')You’re on the {{ $cp->name ?? 'chosen' }} plan.@else You chose {{ $cp->name ?? 'a plan' }}. Repair Access will be in touch to set up payment.@endif
</div>
@endif
@if($plans->isEmpty())<div class="card"><p>No plans yet. Repair Access will add them here soon.</p></div>
@else
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px">
@foreach($plans as $p)
<div class="card" style="margin:0;display:flex;flex-direction:column;gap:8px" data-plan="{{ $p->key }}">
  <h2 style="margin:0">{{ $p->name }}</h2>
  @if($p->summary)<p class="muted" style="margin:0">{{ $p->summary }}</p>@endif
  <p style="font-size:1.4em;font-weight:800;margin:4px 0">@if($p->price_pence !== null)£{{ number_format($p->price_pence / 100, 2) }} <span class="muted" style="font-size:.6em;font-weight:500">a month</span>@else<span class="muted" style="font-size:.7em">Price to be confirmed</span>@endif</p>
  @if($p->features)<ul style="margin:0;padding-left:18px">@foreach(preg_split('/\r?\n/', $p->features) as $f)@if(trim($f) !== '')<li>{{ trim($f) }}</li>@endif @endforeach</ul>@endif
  <div style="margin-top:auto">
  @if($current && (int) $current->plan_id === (int) $p->id)<span class="badge">{{ $current->status === 'subscribed' ? 'Your plan' : 'Chosen' }}</span>
  @elseif(!$isOwner)<p class="muted">The shop owner can choose a plan.</p>
  @elseif($p->price_pence === null)<button class="btn light" type="button" disabled>Choose (price coming soon)</button>
  @else<form method="POST" action="{{ route('ra.marketing.plans.choose') }}">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}"><button class="btn primary" type="submit">Choose {{ $p->name }}</button></form>@endif
  </div>
</div>
@endforeach
</div>
@endif
@endsection
