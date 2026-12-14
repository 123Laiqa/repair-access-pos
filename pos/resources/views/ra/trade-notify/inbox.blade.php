@extends('ra.layout')
@section('title', 'Supplier alerts')
@section('topbar', 'Supplier alerts')
@section('content')
@php $money = fn ($p) => $p === null ? '—' : '£'.number_format($p / 100, 2); @endphp
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>Supplier alerts</h1><p class="sub">New products and price changes from your trade suppliers.</p></div></div>
@forelse($alerts as $a)
<div class="card"><h2>{{ $a->title }}@if(!$a->read_at) <span class="pill pending">New</span>@endif</h2>
<p class="tiny">{{ \Illuminate\Support\Carbon::parse($a->created_at)->format('j M Y H:i') }} · from {{ $names[$a->trader_shop_id] ?? 'your supplier' }}</p>
<ul>@foreach(json_decode($a->items, true) as $i)<li>{{ $i['name'] }} ({{ $i['sku'] }}): {{ $i['change'] === 'new' ? 'new at '.$money($i['new_pence']) : $money($i['old_pence']).' → '.$money($i['new_pence']) }}</li>@endforeach</ul></div>
@empty<div class="card"><p class="tiny">No alerts yet.</p></div>@endforelse
@endsection
