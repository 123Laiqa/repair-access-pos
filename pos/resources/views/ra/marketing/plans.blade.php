@extends('ra.layout')
@section('title','Marketing plans')
@section('topbar','Marketing Studio')
@section('content')
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Marketing plans</h1>
<p class="muted">Choose one service or combine several. Each comes as AI, Human or AI + Human. Prices are per shop per month. Choosing doesn’t charge you: Repair Access contacts you to set up payment, then switches the service on.</p></div></div>
@include('ra.marketing._tabs')
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
@if($plans->isEmpty())<div class="card"><p>No plans yet. Repair Access will add them here soon.</p></div>
@else
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px">
@foreach($groups as $service => $options)
@php $first = $options->first(); @endphp
<div class="card" style="margin:0;display:flex;flex-direction:column;gap:8px" data-service="{{ $service }}">
  <h2 style="margin:0">{{ $service }}</h2>
  @if($first->summary)<p class="muted" style="margin:0">{{ $first->summary }}</p>@endif
  @if($first->features)<ul style="margin:0;padding-left:18px">@foreach(preg_split('/\r?\n/', $first->features) as $f)@if(trim($f) !== '')<li>{{ trim($f) }}</li>@endif @endforeach</ul>@endif
  <div style="margin-top:auto;display:flex;flex-direction:column;gap:6px">
  @foreach($options as $p)
  @php $req = $open->get($p->id); @endphp
  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;border-top:1px solid #eef0f3;padding-top:6px" data-plan="{{ $p->key }}">
    <div><b>{{ $p->delivery ?: $p->name }}</b><br>@if($p->price_pence !== null)<span style="font-weight:800">£{{ number_format($p->price_pence / 100, 0) }}</span> <span class="muted">a month</span>@else<span class="muted">Price to be confirmed</span>@endif</div>
    <div>
    @if($req)<span class="badge">{{ $req->status === 'subscribed' ? 'Your plan' : 'Chosen' }}</span>
    @elseif(!$isOwner)
    @elseif($p->price_pence === null)<button class="btn light small" type="button" disabled>Price coming soon</button>
    @else<form method="POST" action="{{ route('ra.marketing.plans.choose') }}">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}"><button class="btn primary small" type="submit">Choose</button></form>@endif
    </div>
  </div>
  @endforeach
  </div>
</div>
@endforeach
<div class="card" style="margin:0" data-service="quote"><h2 style="margin:0">Wider business services</h2><p class="muted">Need something else, such as a new campaign build or a website project? Request a quote from the Repair Access team.</p></div>
</div>
@if(!$isOwner)<p class="muted">The shop owner can choose services.</p>@endif
@endif
@endsection
