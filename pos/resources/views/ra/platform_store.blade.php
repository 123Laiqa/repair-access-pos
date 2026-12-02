@extends('ra.layout')
@section('title','Online platforms')
@section('topbar','Online platforms')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Grow online</div><h1>Online platforms</h1><p class="sub">Add a website or app for your shop. Each has a one-off setup fee and a yearly maintenance fee, paid securely by card.</p></div></div>
@if(request('paid'))<div class="notice">Thank you. Your purchase is being confirmed and will show as active in a moment.</div>@endif
@if(request('cancelled'))<div class="notice">Payment cancelled. Nothing was charged.</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
@foreach(['retail'=>'For retail shops','trade'=>'For trade'] as $aud=>$heading)
@php $list=$products->where('audience',$aud); @endphp
@if($list->isNotEmpty())<h2 style="margin:20px 0 10px">{{ $heading }}</h2>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px">
@foreach($list as $p)@php $sub=$subscriptions->get($p->id); @endphp
<div class="card"><h3>{{ $p->name }}</h3><p class="sub">{{ $p->description }}</p>
<p><b>£{{ number_format($p->setup_fee_pence/100,2) }}</b> setup · <b>£{{ number_format($p->annual_fee_pence/100,2) }}</b> per year</p>
@if($sub && in_array($sub->status,['active','past_due']))<p><span class="badge">{{ $sub->status==='active'?'Active':'Payment due' }}</span>@if($sub->current_period_end) · renews {{ \Illuminate\Support\Carbon::parse($sub->current_period_end)->format('j M Y') }}@endif</p>
@else<form method="POST" action="{{ route('ra.store.buy',$p->id) }}">@csrf<button class="btn primary">Buy</button></form>@endif
</div>@endforeach</div>@endif
@endforeach
@if($products->isEmpty())<div class="card"><p>No products are available yet.</p></div>@endif
@endsection
