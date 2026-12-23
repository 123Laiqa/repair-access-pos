@extends('ra.layout')
@section('title', 'Product changes')
@section('topbar', 'Stock')
@section('content')
@php $H = \App\Services\Stock\RaProductHistory::class; $when = fn ($d) => \App\Services\RaStaffHours::local($d)->format('j M Y, H:i'); @endphp
<div class="pagehead"><div><h1>{{ $product ? $product->name : 'Product changes' }}</h1><p class="sub">{{ $product ? $product->sku.', added '.\App\Services\RaStaffHours::local($product->created_at)->format('j M Y') : 'Who changed a price or detail, and what it was before.' }}</p></div>@if($product)<a class="btn light" href="{{ route('ra.stock-tools.changes') }}">All products</a>@endif</div>
@include('ra.stock-tools._tabs')
<div class="card">@unless($product)<form method="GET" class="ct-f"><div class="field"><label for="pc-q">Find a product</label><input id="pc-q" type="search" name="q" value="{{ request('q') }}" placeholder="Name or SKU"></div><button class="btn soft">Find</button></form>@else<h2>Details and prices</h2>@endunless
@forelse($rows as $c)<div class="ct-row" style="grid-template-columns:minmax(0,1fr) minmax(0,1.3fr)"><div>@unless($product)<b><a href="{{ route('ra.stock-tools.changes', ['product' => $c->ra_product_id]) }}">{{ $c->name }}</a></b>@endunless<span class="tiny">{{ $when($c->created_at) }}, {{ $c->user_id === null ? 'automatic update' : ((int) $c->by_shop === $shop ? $c->by_name : 'Repair Access support') }}</span></div>
<div>@foreach(json_decode($c->changes, true) ?: [] as $f => [$a, $b])<div style="overflow-wrap:anywhere">{{ $H::FIELDS[$f] ?? $f }}: {{ $H::say($f, $a) }} → <b style="display:inline">{{ $H::say($f, $b) }}</b></div>@endforeach</div></div>
@empty<p>{{ request('q') ? 'No changes match.' : 'No changes yet. They are kept from when Stock tools was switched on.' }}</p>@endforelse
<div class="pagination">{{ $rows->links() }}</div></div>
@if($product)<div class="card"><h2>Stock in and out</h2>
@forelse($moves as $m)<div class="ct-row" style="grid-template-columns:minmax(0,1fr) auto"><div><b>{{ ucfirst(str_replace('_', ' ', $m->reason)) }}</b><span class="tiny">{{ $when($m->created_at) }}, {{ $branches[$m->ra_branch_id] ?? '' }}@if($m->by_name), {{ $m->by_name }}@endif @if($m->serial)<br>{{ $m->serial }}@endif</span></div><span class="ct-num {{ $m->quantity_change < 0 ? 'ct-off' : '' }}">{{ $m->quantity_change > 0 ? '+' : '−' }}{{ abs($m->quantity_change) }}</span></div>
@empty<p>No stock movements.</p>@endforelse @if($moves->count() === 50)<p class="tiny">The latest 50.</p>@endif</div>@endif
@endsection
