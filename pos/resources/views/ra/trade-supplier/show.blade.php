@extends('ra.layout')
@section('title', 'Trade supplier')
@section('topbar', 'Trade supplier')
@section('content')
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>Your trade supplier: {{ $link->trader_name }}</h1>
<p class="sub">{{ \App\Services\RaTradeSupplierLinks::relationship($link) }}.@if(!$managed) Your shop is managed directly by Repair Access; {{ $link->trader_name }} cannot pause your till.@endif</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="card">
<p>Counter sales: <strong>{{ $link->pos_enabled || !$managed ? 'On' : 'Paused by '.$link->trader_name }}</strong></p>
@if(($link->core_monthly_pence ?? null) !== null && $managed)<p>Core POS price you accepted: {{ \App\Services\RaTradeInviteTerms::label((int) $link->core_monthly_pence) }}</p>@endif
@if($link->direct_since)<p class="tiny">Managed directly since {{ \Illuminate\Support\Carbon::parse($link->direct_since)->format('j M Y H:i') }}.</p>@endif
</div>
@if($managed)
<div class="card" id="ts-direct"><h2>Switch to direct Repair Access management</h2>
<p>This happens straight away and does not need {{ $link->trader_name }}'s or anyone else's approval. {{ $link->trader_name }} will no longer be able to pause your till, and counter sales are switched back on. Your account, records, website and paid services stay as they are, and you can still order from {{ $link->trader_name }}.</p>
<form method="POST" action="{{ route('ra.trade-supplier.direct') }}">@csrf
<label><input type="checkbox" name="confirm" value="1" required> I want my shop managed directly by Repair Access</label>
<button class="btn" type="submit">Switch now</button></form></div>
@endif
@endsection
