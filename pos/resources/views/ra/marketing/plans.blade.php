@extends('ra.layout')
@section('title','Marketing plans')
@section('topbar','Marketing Studio')
@section('content')
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Marketing plans</h1>
<p class="muted">Prices are per shop per month. @if($bank)Pay for an Eva plan by bank transfer and it starts once we have your payment. For other services, Repair Access contacts you first. @else Choosing doesn’t charge you: Repair Access contacts you first, then switches your plan on.@endif</p></div></div>
@include('ra.marketing._tabs')
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
@if($plans->isEmpty())<div class="card"><p>No plans yet. Repair Access will add them here soon.</p></div>
@else
@if($agent->isNotEmpty())
@php $gbp = fn ($p) => \App\Services\RaSalesSite::price((int) $p); $C = \App\Services\RaCommercialSettings::class; @endphp
<style>
.ag-plans{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:6px 0 10px}.ag-plans .card{margin:0;display:flex;flex-direction:column;gap:10px}
.ag-plans h3{margin:0;font-size:20px}.ag-plans .p{font-size:32px;font-weight:800;line-height:1}.ag-plans .p small{font-size:14px;font-weight:500;color:#5b6b7f}
.ag-plans ul{margin:0;padding-left:18px;display:grid;gap:7px;font-size:14px;line-height:1.4}.ag-plans .go{margin-top:auto;padding-top:6px}.ag-plans .go .btn{width:100%}
@media(max-width:1180px){.ag-plans{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:640px){.ag-plans{grid-template-columns:1fr}}
</style>
<section data-agent-plans><h2>Eva plans</h2>
<p class="muted">AI help for your shop, with marketing included. @if(!$bank && \App\Services\RaKeepFree::on())<b>Free for now: nothing is charged.</b> @endif Some parts are still being built. We switch each one on when it’s ready.</p>
<div class="ag-plans">
@foreach($agent as $p)
@php $req = $open->get($p->id); @endphp
<div class="card" data-plan="{{ $p->key }}"><h3>{{ $p->name }}</h3>
<div class="p">@if($p->price_pence !== null){{ $gbp(\App\Services\RaBankTransfer::priceFor($p, $req)) }} <small>a month</small>@else<small>Price to be confirmed</small>@endif</div>
@if($p->summary)<p class="muted" style="margin:0">{{ $p->summary }}</p>@endif
<ul>@foreach(preg_split('/\r?\n/', (string) $p->features) as $f)@if(trim($f) !== '')<li>{{ trim($f) }}</li>@endif @endforeach @foreach($jobsIn[$p->key] ?? [] as $job)<li>{{ \App\Services\ShopJobs\ShopJobs::JOBS[$job][0] }}</li>@endforeach</ul>
<div class="go">@if($pay = $req && $req->status === 'requested' ? $due->get($p->id) : null)<p style="margin:0 0 8px"><span class="badge">Waiting for your payment</span></p><a class="btn light" href="{{ route('ra.billing.bank.show', $pay->id) }}">See how to pay</a>
@elseif($bank && $p->price_pence && ($req->status ?? null) !== 'subscribed')<form method="POST" action="{{ route('ra.billing.bank.pay') }}">@csrf<input type="hidden" name="kind" value="plan"><input type="hidden" name="item" value="{{ $p->id }}"><input type="hidden" name="token" value="{{ \Illuminate\Support\Str::uuid() }}"><button class="btn primary" type="submit" aria-label="Pay for {{ $p->name }} by bank transfer">Pay by bank transfer</button></form>
@elseif($req)<span class="badge">{{ $req->status === 'subscribed' ? 'Your plan' : 'Chosen' }}</span>
@elseif(!$isOwner)
@elseif($p->price_pence === null)<button class="btn light" type="button" disabled>Price coming soon</button>
@else<form method="POST" action="{{ route('ra.marketing.plans.choose') }}">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}"><button class="btn primary" type="submit">Choose {{ $p->name }}</button></form>@endif</div></div>
@endforeach
</div>
<p class="muted">Extra videos: {{ $gbp($C::get('agent_extra_video_shared_pence')) }} if other shops can use it too, or {{ $gbp($C::get('agent_extra_video_unique_pence')) }} if it’s only for you. Up to 15 seconds each. You pay Google directly for your ads. Need more? Talk to us.</p>
</section>
<h2>Single services</h2>
<p class="muted">Choose one service or combine several. Most come as AI, Human or AI + Human.</p>
@endif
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
    <div><b>{{ $p->delivery ?: $p->name }}</b><br>@if($p->price_pence !== null)<span style="font-weight:800">{{ \App\Services\RaSalesSite::price((int) $p->price_pence) }}</span> <span class="muted">a month</span>@else<span class="muted">Price to be confirmed</span>@endif</div>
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
