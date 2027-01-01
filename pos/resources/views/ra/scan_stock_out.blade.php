@extends('ra.layout')
@section('title','Stock Out')
@section('topbar','Stock Out')
@section('content')
@include('ra.scan-stock._style')
@php $u = $look['unit'] ?? null; @endphp
<div class="ss" data-scan-stock>
<div class="pagehead"><div><h1>Stock Out</h1></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

@if($look && $look['can'])
<div class="card ss-state ok" role="status">
  <h2>{{ $u->name }}</h2><p class="ss-price">£{{ number_format($look['price'] / 100, 2) }}</p>
  <p>In stock at {{ $u->branch }}</p><p class="sub ss-num">IMEI {{ $u->serial }}{{ $u->second ? ' and '.$u->second : '' }}</p>
  <div class="ss-acts"><a class="btn" id="ss-sell" href="{{ route('ra.checkout', ['branch' => $u->ra_branch_id, 'scan' => $u->serial]) }}">Sell</a></div>
  <p class="sub">It goes into the basket at Checkout. You can scan more there. It leaves stock when the sale is finished.</p>
</div>
@elseif($look)
<div class="card ss-state no" role="status">
  <h2>{{ ['new' => 'Not in your stock', 'sold' => 'Already sold', 'away' => 'At another branch', 'reserved' => 'Held', 'gone' => 'Not in stock any more', 'busy' => 'Can\'t be sold now'][$look['k']] }}</h2>
  <p>{{ $look['k'] === 'new' ? ($boss ? 'This IMEI is not known here. Check the number, or add the phone.' : 'Ask a manager to add it.') : $look['say'] }}</p>
  <p class="sub ss-num">IMEI {{ $imei }}@if($look['k'] === 'sold' && $look['receipt']) · Receipt @if($mine || $branches->contains('id', (int) $look['sold']->ra_branch_id))<a href="{{ route('ra.sales.show', $look['sold']->id) }}">{{ $look['receipt'] }}</a>@else{{ $look['receipt'] }}@endif @endif</p>
  <div class="ss-acts">
  @if(in_array($look['k'], ['new', 'gone'], true) && $boss)<a class="btn" href="{{ route('ra.scan-stock.in', array_filter(['imei' => $imei, 'imei2' => $second])) }}">Add it to stock</a>@endif
  @if($look['k'] === 'away' && $boss)<a class="btn soft" href="{{ route('ra.stock.index') }}">Move stock between branches</a>@endif
  </div>
  @if($look['k'] === 'away' && $mine)<p class="sub">If you are working at {{ $u->branch }} now, change your branch at the top of the page and scan again.</p>@endif
</div>
@endif

@if($look && $boss && $mine && in_array($look['k'], ['stock', 'away'], true))
<details class="card" @if($errors->has('why') || $errors->has('kind')) open @endif><summary class="ss-more">Take it out without a sale</summary>
  <form method="post" action="{{ route('ra.scan-stock.take-out') }}">@csrf<input type="hidden" name="imei" value="{{ $u->serial }}">
  <fieldset><legend>What happened?</legend>@foreach(\App\Services\RaScanStock::OUT as $k => $label)<label class="ss-radio"><input type="radio" name="kind" value="{{ $k }}" required @checked(old('kind') === $k)> {{ $label }}</label>@endforeach</fieldset>
  <label for="ss-why">Reason</label><input id="ss-why" name="why" required minlength="3" maxlength="300" autocomplete="off" value="{{ old('why') }}" placeholder="For example: screen dead, can't be repaired">
  <p class="sub">Your name, the time and the reason are kept.</p>
  <div class="ss-acts"><button class="btn">Take out of stock</button></div></form>
</details>
@endif

<div class="card">@include('ra.scan-stock._box', ['to' => route('ra.scan-stock.out'), 'label' => $look || session('message') ? 'Scan another phone' : 'Scan the phone\'s IMEI', 'auto' => !$imei && !$bad && !session('message') && !$errors->any()])
<p style="margin:12px 0 0"><a class="ss-more" href="{{ route('ra.checkout', ['branch' => $here]) }}">Sell something else at Checkout →</a></p></div>

@if($gone->isNotEmpty())
<details class="card"><summary class="ss-more">Phones taken out without a sale</summary>
<ul class="ss-rows">@foreach($gone as $g)<li><strong>{{ $g->name }}</strong><div class="sub ss-num">IMEI {{ $g->serial }} · {{ $g->branch }}</div><div>{{ \App\Services\RaScanStock::OUT[$g->now] ?? $g->now }}: {{ $g->note }}</div><div class="sub">{{ $g->who ?? 'Former staff' }}, {{ \App\Services\RaScanStock::when($g->created_at, 'j F Y, H:i') }}</div></li>@endforeach</ul></details>
@endif
</div>
<script src="{{ asset('js/ra-scan-stock.js') }}?v={{ @filemtime(public_path('js/ra-scan-stock.js')) }}" defer></script>
@endsection
