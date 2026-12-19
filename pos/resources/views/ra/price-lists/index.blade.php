@extends('ra.layout')
@section('title', 'Price lists')
@section('topbar', 'Price lists')
@section('content')
@php
    $B = \App\Services\RaPriceLists::BASES; $R = \App\Services\RaPriceLists::ROUNDING;
    $rule = fn ($l) => $B[$l->basis].((int) $l->adjust_bps === 0 ? '' : ' '.((int) $l->adjust_bps > 0 ? '+' : '').rtrim(rtrim(number_format($l->adjust_bps / 100, 2), '0'), '.').'%').($l->rounding !== 'none' ? ', '.strtolower($R[$l->rounding]) : '');
@endphp
<style>.pl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}.pl-inline{display:flex;gap:10px;align-items:end;flex-wrap:wrap}.pl-inline .field{margin:0}</style>
<div class="pagehead"><div><span class="eyebrow">Sales</span><h1>Price lists</h1>
<p class="sub">Give customers their own prices. A customer’s list is used automatically at the counter; walk-ins and customers without a list get the counter default. Invoices keep the price that was charged.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="card">
<h2>Counter default</h2>
<form method="post" action="{{ route('ra.price-lists.counter-default') }}" class="pl-inline">@csrf
<div class="field"><label for="pl-default">Walk-ins and customers without a list</label><select id="pl-default" name="price_list_id"><option value="">Retail price</option>@foreach($lists->where('active', true) as $l)<option value="{{ $l->id }}" @selected((int) $default === (int) $l->id)>{{ $l->name }}</option>@endforeach</select></div>
<button class="btn small" type="submit">Save counter default</button></form>
</div>

<div class="card">
<h2>Your price lists</h2>
<div class="table-wrap"><table><thead><tr><th>Name</th><th>Prices</th><th>Own prices</th><th>Customers</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($lists as $l)<tr><td>{{ $l->name }}@if((int) $default === (int) $l->id) <span class="pill approved">Counter default</span>@endif</td><td>{{ $rule($l) }}</td><td>{{ $items[$l->id] ?? 0 }}</td><td>{{ $counts[$l->id] ?? 0 }}</td><td>{{ $l->active ? 'Active' : 'Paused' }}</td><td><a href="{{ route('ra.price-lists.index', ['list' => $l->id]) }}">Open</a></td></tr>
@empty<tr><td colspan="6" class="empty">No price lists yet. Without one, the counter charges the retail price.</td></tr>@endforelse
</tbody></table></div>
<details class="retail-details" @if($lists->isEmpty()) open @endif><summary><strong>New price list</strong></summary>
<form method="post" action="{{ route('ra.price-lists.store') }}" class="pl-grid">@csrf
<div class="field"><label for="pl-name">Name</label><input id="pl-name" name="name" maxlength="80" required placeholder="For example: Trade A"></div>
<div class="field"><label for="pl-basis">Start from</label><select id="pl-basis" name="basis">@foreach($B as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select><small>A missing trade, website or app price falls back to retail.</small></div>
<div class="field"><label for="pl-percent">Change by % (optional)</label><input id="pl-percent" name="percent" type="number" step="0.01" min="-90" max="500" placeholder="-10 for 10% off"></div>
<div class="field"><label for="pl-round">Rounding</label><select id="pl-round" name="rounding">@foreach($R as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div>
<div class="field"><label>&nbsp;</label><button class="btn small" type="submit">Create list</button></div>
</form></details>
</div>

<div class="card" data-website-price-access>
<h2>Who can see trade prices on your websites</h2>
<p class="tiny">Applies to all your trade websites. Your choice changes who sees prices; placing an order still needs a signed-in account.</p>
<form method="post" action="{{ route('ra.price-lists.website-prices') }}">@csrf
@foreach(\App\Services\RaTradeBuyers::PRICE_ACCESS as $k => $label)
<label class="check-row"><input type="radio" name="website_price_access" value="{{ $k }}" @checked($priceAccess === $k)> {{ $label }}</label>
@endforeach
<button class="btn small" type="submit">Save</button></form>
</div>

<div class="card">
<h2>Website and app prices</h2>
<p class="tiny">Your website always shows the website price (or retail when none is set) and never shows trade or app prices. App customers see the app price unless you keep it for approved trade accounts.</p>
<form method="post" action="{{ route('ra.price-lists.app-prices') }}" class="pl-inline">@csrf
<label class="check-row"><input type="checkbox" name="app_prices_trade_only" value="1" @checked($tradeOnly)> Show app prices only to approved, signed-in trade accounts</label>
<button class="btn small" type="submit">Save</button></form>
@if($tradeOnly)
<h3>Approved trade accounts</h3>
<form method="post" action="{{ route('ra.price-lists.buyers.approve') }}" class="pl-inline">@csrf
<div class="field"><label for="tb-email">Customer account email</label><input id="tb-email" name="email" type="email" maxlength="190" required></div>
<button class="btn small" type="submit">Approve</button></form>
<ul class="plain-list">@forelse($buyers as $b)<li>{{ $b->email }} <form method="post" action="{{ route('ra.price-lists.buyers.revoke', $b->id) }}" style="display:inline">@csrf<button class="btn light small" type="submit">Remove</button></form></li>@empty<li class="tiny">No approved trade accounts yet.</li>@endforelse</ul>
@endif
</div>

@if($open)
<div class="card" id="list-{{ $open->id }}">
<h2>{{ $open->name }}</h2>
<form method="post" action="{{ route('ra.price-lists.update', $open->id) }}" class="pl-grid">@csrf
<div class="field"><label for="pe-name">Name</label><input id="pe-name" name="name" maxlength="80" required value="{{ $open->name }}"></div>
<div class="field"><label for="pe-basis">Start from</label><select id="pe-basis" name="basis">@foreach($B as $k => $n)<option value="{{ $k }}" @selected($open->basis === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="pe-percent">Change by %</label><input id="pe-percent" name="percent" type="number" step="0.01" min="-90" max="500" value="{{ (int) $open->adjust_bps === 0 ? '' : $open->adjust_bps / 100 }}"></div>
<div class="field"><label for="pe-round">Rounding</label><select id="pe-round" name="rounding">@foreach($R as $k => $n)<option value="{{ $k }}" @selected($open->rounding === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label class="check-row"><input type="checkbox" name="active" value="1" @checked($open->active)> Active</label></div>
<div class="field"><button class="btn small" type="submit">Save list</button></div>
</form>
@if($open->external_ref)<p class="tiny">Imported list reference: {{ $open->external_ref }}</p>@endif
<h3>Own prices on this list</h3>
<p class="tiny">An own price replaces the list rule for that product. Leave the price empty to remove it.</p>
<form method="post" action="{{ route('ra.price-lists.item', $open->id) }}" class="pl-inline">@csrf
<div class="field"><label for="pi-sku">SKU</label><input id="pi-sku" name="sku" maxlength="100" required></div>
<div class="field"><label for="pi-price">Price £</label><input id="pi-price" name="price" inputmode="decimal" pattern="\d{1,7}(\.\d{1,2})?"></div>
<button class="btn small" type="submit">Save price</button></form>
<div class="table-wrap"><table><thead><tr><th>Product</th><th>SKU</th><th>Retail</th><th>On this list</th></tr></thead><tbody>
@forelse($openItems as $i)<tr><td>{{ $i->name }}</td><td>{{ $i->sku }}</td><td>£{{ number_format($i->retail_pence / 100, 2) }}</td><td>£{{ number_format($i->price_pence / 100, 2) }}</td></tr>
@empty<tr><td colspan="4" class="empty">No own prices. Every product follows the list rule.</td></tr>@endforelse
</tbody></table></div>
</div>
@endif
@endsection
