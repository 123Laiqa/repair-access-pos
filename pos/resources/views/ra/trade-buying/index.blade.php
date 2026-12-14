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
<form method="get" action="{{ route('ra.trade-buying.index') }}" class="tb-search"><input name="q" value="{{ $search }}" placeholder="Search name or SKU" aria-label="Search"><button class="btn small secondary" type="submit">Search</button></form>
<form method="post" action="{{ route('ra.trade-buying.store') }}">@csrf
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

<div class="card">
<h2>Your trade orders</h2>
@forelse($orders as $o)
<div class="card" style="margin:8px 0">
<strong>#{{ $o->id }}</strong> · {{ \Illuminate\Support\Carbon::parse($o->created_at)->format('j M H:i') }}
<span class="pill {{ $o->status === 'accepted' ? 'approved' : ($o->status === 'requested' ? 'pending' : 'rejected') }}">{{ $o->status === 'requested' ? 'Waiting for '.$o->trader_name : ucfirst($o->status) }}</span>
<div class="table-wrap"><table><tbody>
@foreach($o->lines as $ln)<tr><td>{{ $ln->name }}</td><td>{{ $ln->quantity }} × {{ $money($ln->unit_price_pence) }}</td><td>{{ $money($ln->line_total_pence) }}</td></tr>@endforeach
<tr><td colspan="2"><strong>Total</strong></td><td><strong>{{ $money($o->total_pence) }}</strong></td></tr>
</tbody></table></div>
@if($o->trader_note)<p class="tiny">{{ $o->trader_name }}: {{ $o->trader_note }}</p>@endif
@if($o->status === 'requested')<form method="post" action="{{ route('ra.trade-buying.cancel', $o->id) }}">@csrf<button class="btn small secondary" type="submit">Cancel order</button></form>@endif
</div>
@empty<p class="empty">No orders yet.</p>@endforelse
</div>
@endsection
