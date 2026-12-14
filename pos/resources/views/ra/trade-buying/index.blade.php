@extends('ra.layout')
@section('title', 'Trade buying')
@section('topbar', 'Trade buying')
@section('content')
@php $money = fn ($p) => '£'.number_format($p / 100, 2); $lineNames = ['part' => 'Parts', 'accessory' => 'Accessories', 'device' => 'Devices']; @endphp
<style>.tb-qty{width:80px}.tb-search{display:flex;gap:8px;margin-bottom:12px}.tb-search input{flex:1}</style>
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>Order from {{ $link->trader_name }}</h1>
<p class="sub">You can order from the supplier who invited you. They confirm each order. Nothing is charged here and no stock moves until they arrange it with you.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="card">
@if(!$offered)
<p class="empty" id="tb-not-open">{{ $link->trader_name }} has not opened trade ordering for your shop yet.</p>
@else
<p class="tiny">Available to you: {{ implode(', ', array_map(fn ($l) => $lineNames[$l], $offered)) }}. Prices: {{ $list->name ?? 'trade price' }}.</p>
@if($suppliers->count() > 1)<nav class="tb-suppliers" id="tb-suppliers" aria-label="Your suppliers">Suppliers: @foreach($suppliers as $sup)<a class="btn small {{ (int) $sup->trader_shop_id === (int) $link->trader_shop_id ? '' : 'secondary' }}" href="{{ route('ra.trade-buying.index', ['supplier' => $sup->trader_shop_id]) }}">{{ $sup->trader_name }}</a> @endforeach</nav>@endif
<form method="get" action="{{ route('ra.trade-buying.index') }}" class="tb-search"><input type="hidden" name="supplier" value="{{ $link->trader_shop_id }}"><input name="q" value="{{ $search }}" placeholder="Search name or SKU" aria-label="Search"><button class="btn small secondary" type="submit">Search</button></form>
<form method="post" action="{{ route('ra.trade-buying.store') }}">@csrf<input type="hidden" name="supplier" value="{{ $link->trader_shop_id }}">
<input type="hidden" name="request_key" value="{{ $requestKey }}">
<div class="table-wrap"><table><thead><tr><th>Item</th><th>Type</th><th>Price each</th><th>Stock</th><th>Qty</th></tr></thead><tbody>
@forelse($items as $it)
<tr><td>{{ $it->name }} <span class="tiny">{{ $it->sku }}</span></td><td>{{ $lineNames[$it->line] }}</td><td>{{ $money($it->unit_pence) }}</td>
<td><span class="pill {{ $it->in_stock ? 'approved' : 'pending' }}">{{ $it->in_stock ? 'In stock' : 'Ask' }}</span></td>
<td><input class="tb-qty" type="number" min="0" max="10000" name="qty[{{ $it->id }}]" value="{{ old('qty.'.$it->id) }}" aria-label="Quantity of {{ $it->name }}"></td></tr>
@empty<tr><td colspan="5" class="empty">No items found.</td></tr>@endforelse
</tbody></table></div>
@if($items->isNotEmpty())
<div class="field"><label for="tb-note">Note to {{ $link->trader_name }} (optional)</label><input id="tb-note" name="buyer_note" maxlength="1000" value="{{ old('buyer_note') }}"></div>
<button class="btn" type="submit">Send order</button>
@endif
</form>
@endif
</div>

<div class="card" id="tb-recent">
<h2>Your latest trade orders</h2>
@forelse($recent as $o)<p>{{ \App\Services\RaTradeBuying::ref($o->id) }} · {{ \Illuminate\Support\Carbon::parse($o->created_at)->format('j M H:i') }} · {{ \App\Services\RaTradeBuying::STATUSES[$o->status] ?? $o->status }} · £{{ number_format($o->total_pence / 100, 2) }}</p>
@empty<p class="empty">No orders yet.</p>@endforelse
<a class="btn small secondary" href="{{ route('ra.trade-buying.sent') }}">All trade orders</a>
</div>
@endsection
