@extends('ra.layout')
@section('title', 'Store credit')
@section('topbar', 'Store credit')
@section('content')
@include('ra.customer-tools._style')
<div class="pagehead"><div><div class="eyebrow">Customers</div><h1>Store credit</h1><p class="sub">Money customers can spend with you later.</p></div></div>
@include('ra.customer-tools._msg')
<div class="ct-cards"><div><span>Credit to be spent</span><b>£{{ number_format($total / 100, 2) }}</b><small>{{ number_format($holders) }} {{ $holders === 1 ? 'customer' : 'customers' }}</small></div></div>
<div class="card"><form method="GET" role="search"><label for="sc-q">Find a customer to see or add credit</label><div class="actions"><input id="sc-q" type="search" name="q" value="{{ $q }}" placeholder="Name, phone or email" style="flex:1;min-width:180px;max-width:460px"><button class="btn">Search</button>@if($q !== '')<a class="btn light" href="{{ route('ra.store-credit') }}">Clear</a>@endif</div></form></div>
<div class="card"><h2>{{ $q !== '' ? 'Matches' : 'Customers with credit' }}</h2>
@forelse($rows as $c)<div class="ct-row"><div><b>{{ $c->name }}</b><span class="tiny">{{ $c->phone ?: $c->email }}</span></div><div class="tiny">{{ $c->at ? 'Last changed '.\Carbon\Carbon::parse($c->at)->format('j M Y') : '' }}</div><div class="ct-num">£{{ number_format(($c->p ?? 0) / 100, 2) }}</div><div class="actions"><a class="btn soft small" href="{{ route('ra.store-credit.show', $c->id) }}">Open</a></div></div>
@empty<p>{{ $q !== '' ? 'Nobody found.' : 'Nobody has store credit yet. Search for a customer to add some, or refund a return to store credit.' }}</p>@endforelse
<div class="pagination">{{ $rows->links() }}</div></div>
@endsection
