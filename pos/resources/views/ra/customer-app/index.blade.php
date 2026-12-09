@extends('ra.layout')
@section('title','Customer app')
@section('topbar','Customer app')
@section('content')
@php($status = $listing->status ?? null)
@php($labels = ['draft' => 'Draft', 'pending' => 'Waiting for approval', 'published' => 'Live in the app', 'paused' => 'Paused', 'rejected' => 'Changes needed'])
<div class="pagehead"><div><div class="eyebrow">Online</div><h1>Customer app</h1><p class="sub">List {{ $shopName }} in the Repair Access customer app. Customers can open your shop from your QR code or link, browse what you choose to show, and order, book a repair or sell a device to you. Every order comes to this POS; customers can also browse other shops in the app.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice" role="alert" style="background:#fff4e5;border-color:#f5c26b;color:#7a4b00">{{ $errors->first() }}</div>@endif

<section class="card">
<h2>1. Your listing @if($status)<span style="margin-left:10px;display:inline-block;padding:3px 10px;border-radius:999px;font-size:13px;font-weight:700;vertical-align:middle;{{ $status === 'published' ? 'background:#e3f6ea;color:#17663a' : ($status === 'pending' ? 'background:#fff4e5;color:#7a4b00' : 'background:#eef2f7;color:#33445f') }}">{{ $labels[$status] ?? $status }}</span>@endif</h2>
@if($listing && $listing->note)<p class="tiny">Soft Access: {{ $listing->note }}</p>@endif
<form method="post" action="{{ route('ra.customer_app.save') }}" class="form-grid">@csrf
<div class="field"><label for="ca-name">Name shown to customers</label><input id="ca-name" name="display_name" maxlength="120" required value="{{ old('display_name', $listing->display_name ?? $shopName) }}"></div>
<div class="field"><label for="ca-slug">Link name</label><input id="ca-slug" name="slug" maxlength="60" required pattern="[A-Za-z0-9 -]{3,60}" value="{{ old('slug', $listing->slug ?? \Illuminate\Support\Str::slug($shopName)) }}" @disabled(in_array($status, ['pending','published'], true))><p class="field-help">Used in your link: {{ url('/s') }}/<strong>{{ $listing->slug ?? 'your-shop' }}</strong></p></div>
<div class="field"><label for="ca-branch">Main branch</label><select id="ca-branch" name="branch_id"><option value="">First active branch</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id', $listing->default_branch_id ?? 0) === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
@if(in_array($status, ['pending','published'], true))<input type="hidden" name="slug" value="{{ $listing->slug }}">@endif
<button class="btn" type="submit" style="grid-column:1/-1;justify-self:start;width:auto">{{ $listing ? 'Save listing' : 'Request a listing' }}</button>
</form>
</section>

@if($listing)
<section class="card">
<h2>2. Items to show in the app</h2>
<p class="tiny">Only items already shown on your website can be listed. Stock and prices come from your POS; an app price is used when you have set one.</p>
<form method="post" action="{{ route('ra.customer_app.items') }}">@csrf
<div class="table-wrap"><table><thead><tr><th style="width:60px">Show</th><th>Item</th><th>Website price</th><th>App price</th></tr></thead><tbody>
@forelse($products as $p)<tr><td><input type="checkbox" name="shown[]" value="{{ $p->id }}" aria-label="Show {{ $p->name }} in the app" @checked($p->publish_app === null || (bool) $p->publish_app)></td><td>{{ $p->name }}<div class="table-sub">{{ $p->sku }}</div></td><td>£{{ number_format($p->price_pence / 100, 2) }}</td><td>{{ $p->app_price_pence !== null ? '£'.number_format($p->app_price_pence / 100, 2) : '—' }}</td></tr>
@empty<tr><td colspan="4" class="empty">No items are shown on your website yet.</td></tr>@endforelse
</tbody></table></div>
@if(count($products))<button class="btn" type="submit" style="margin-top:12px">Save items</button>@endif
</form>
</section>

<section class="card">
<h2>3. Preview</h2>
@if($preview)
<p class="tiny">This is what customers will see for {{ $preview['seller']['name'] }}: {{ count($preview['items']) }} {{ count($preview['items']) === 1 ? 'item' : 'items' }}, collection from {{ collect($preview['seller']['branches'])->pluck('name')->join(', ') }}{{ $preview['delivery']['ukDelivery'] ? ', and UK delivery' : '' }}.</p>
<div class="table-wrap"><table><thead><tr><th>Item</th><th>Price</th><th>Available</th></tr></thead><tbody>
@foreach(array_slice($preview['items'], 0, 25) as $i)<tr><td>{{ $i['name'] ?? '' }}<div class="table-sub">{{ $i['brand'] ?? '' }}</div></td><td>{{ isset($i['price']) ? '£'.number_format($i['price'], 2) : '' }}</td><td>{{ collect($i['availability'] ?? [])->map(fn($a) => $a['branch'].': '.$a['qty'])->join(', ') ?: '—' }}</td></tr>@endforeach
@if(!count($preview['items']))<tr><td colspan="3" class="empty">Nothing to show yet.</td></tr>@endif
</tbody></table></div>
@else
<p class="tiny">The preview is not available: your shop needs an active branch, and its website must not be offline.</p>
@endif
@if(in_array($status, ['draft','rejected','paused'], true))
<form method="post" action="{{ route('ra.customer_app.submit') }}" style="margin-top:12px">@csrf<button class="btn" type="submit">Send for approval</button></form>
@elseif($status === 'pending')<p class="tiny">Waiting for Soft Access to approve your listing.</p>@endif
</section>

<section class="card">
<h2>4. QR code and link</h2>
@if($status === 'published')
<div style="display:flex;gap:24px;align-items:center;flex-wrap:wrap"><div id="ca-qr" aria-label="QR code for your app link" style="width:180px"></div>
<div><p><strong>{{ $link }}</strong></p><p class="tiny">Customers who scan this open your shop first in the app. If the app is not installed yet, the link page shows your shop and where to get the app.</p></div></div>
<script src="{{ asset('js/qrcode.js') }}"></script>
<script>(()=>{try{const q=qrcode(0,'M');q.addData(@json($link));q.make();document.getElementById('ca-qr').innerHTML=q.createSvgTag({cellSize:5,margin:2});}catch(e){}})();</script>
@else
<p class="tiny">Your QR code and link appear here once the listing is live.</p>
@endif
</section>
@endif
@endsection
