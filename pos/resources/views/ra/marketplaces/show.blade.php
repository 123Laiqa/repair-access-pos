@extends('ra.layout')
@section('title',$label)
@section('topbar',$label)
@section('content')
<style>.form-grid>.btn,.form-grid>button{grid-column:1/-1;justify-self:start;width:auto}.ra-check{display:flex!important;align-items:center;gap:10px;font-weight:600;margin:4px 0}.ra-check input{width:18px!important;height:18px!important;margin:0;flex:none}</style>
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route('ra.marketplaces') }}">Marketplaces</a></div><h1>{{ $label }}</h1></div>
@if($connection && $connection->enabled)<form method="POST" action="{{ route('ra.marketplaces.sync',$platform) }}">@csrf<button class="btn primary">Sync now</button></form>@endif</div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
@if(!$available)<div class="card"><p>{{ $label }} is coming soon.</p></div>@else
<details class="card" @if(!$connection || !$connection->enabled) open @endif><summary><b>Connection settings</b>@if($connection && $connection->last_error) · Problem: {{ $connection->last_error }}@endif</summary>
<form method="POST" action="{{ route('ra.marketplaces.connect',$platform) }}" class="form-grid">@csrf
@if($kind === 'oauth')
<div class="field"><label>{{ $label }} account</label>@if($keysReady)<a class="btn {{ $connection ? '' : 'primary' }}" href="{{ route('ra.marketplaces.authorize',$platform) }}">{{ $connection ? 'Connect again' : 'Connect with '.$label }}</a>@else<small>{{ $label }} needs Repair Access's developer keys before shops can connect.</small>@endif
<small>{{ $platform === 'amazon' ? 'Stock and orders only. Buyer names and addresses are not read.' : 'You sign in on '.$label.'\'s own page; Repair Access never sees your password.' }}</small></div>
@else
@if($kind === 'store_token')<div class="field"><label>Shopify address</label><input name="store" maxlength="120" placeholder="yourshop.myshopify.com"><small>Needed with a new token.</small></div>@endif
<div class="field"><label>{{ $kind === 'store_token' ? 'Admin API access token' : 'API token' }} {{ $connection ? '(leave blank to keep the saved token)' : '' }}</label><input name="token" type="password" autocomplete="off" maxlength="500"><small>{{ $kind === 'store_token' ? 'Shopify admin → Settings → Apps → Develop apps → create an app with products, inventory, orders and fulfillment access.' : $label.' seller Back Office → Options → Integrations → create API token.' }}</small></div>
@if($kind === 'token')<div class="field"><label>Marketplace</label><select name="region">@foreach($regions as $r)<option value="{{ $r }}" @selected(($connection->region??'uk')===$r)>{{ strtoupper($r) }}</option>@endforeach</select></div>@endif
@endif
<div class="field"><label>Stock from branch</label><select name="stock_branch_id"><option value="">All active branches</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int)($connection->stock_branch_id??0)===(int)$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label>Price to send</label><select name="price_source">@foreach(['web'=>'Website price','retail'=>'Retail price','app'=>'App price','trade'=>'Trade price'] as $k=>$v)<option value="{{ $k }}" @selected(($connection->price_source??'web')===$k)>{{ $v }}</option>@endforeach</select></div>
<label class="ra-check"><input type="checkbox" name="sync_orders" value="1" @checked($connection->sync_orders ?? true)> Import orders</label>
<label class="ra-check"><input type="checkbox" name="sync_stock" value="1" @checked($connection->sync_stock ?? true)> Send POS stock</label>
<label class="ra-check"><input type="checkbox" name="sync_prices" value="1" @checked($connection->sync_prices ?? false)> Send POS prices</label>
<label class="ra-check"><input type="checkbox" name="sync_messages" value="1" @checked($connection->sync_messages ?? true)> Import customer messages</label>
@if($kind !== 'oauth' || $connection)<button class="btn primary">{{ $connection && $connection->enabled ? 'Save' : 'Connect' }}</button>@endif</form>
@if($connection && $connection->enabled)<form method="POST" action="{{ route('ra.marketplaces.disconnect',$platform) }}" style="margin-top:8px">@csrf<button class="btn">Switch off</button></form>@endif
</details>
@if($connection && $connection->enabled)
<div class="card"><h2>Orders</h2><div class="table-wrap"><table class="stack"><thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($orders as $o)@php $d=json_decode($o->payload,true); @endphp
<tr><td>{{ $o->external_order_id }}<br><span class="tiny">{{ $o->ordered_at }}</span></td><td>{{ $o->customer_name }}</td>
<td>@foreach($d['lines']??[] as $l){{ $l['quantity'] }} × {{ $l['sku'] }}<br>@endforeach</td><td>{{ $o->currency }} {{ number_format($o->total_pence/100,2) }}</td><td>{{ ucfirst($o->status) }}@if($o->tracking_number)<br><span class="tiny">{{ $o->carrier }} {{ $o->tracking_number }}</span>@endif</td>
<td>@if($o->status==='new')<form method="POST" action="{{ route('ra.marketplaces.accept',[$platform,$o->id]) }}">@csrf<button class="btn primary">Accept</button></form>
@elseif($o->status==='accepted')<form method="POST" action="{{ route('ra.marketplaces.ship',[$platform,$o->id]) }}" style="display:flex;gap:6px;flex-wrap:wrap">@csrf<input name="carrier" placeholder="Carrier, e.g. Royal Mail" required maxlength="60"><input name="tracking_number" placeholder="Tracking number" required maxlength="64"><button class="btn">Mark shipped</button></form>@endif</td></tr>
@empty<tr><td colspan="6">No orders yet. Press "Sync now".</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Listings</h2><p class="sub">Listings are linked to POS products with the same SKU automatically. Link the rest by hand.</p><div class="table-wrap"><table class="stack"><thead><tr><th>SKU</th><th>Listing</th><th>On {{ $label }}</th><th>Sent from POS</th><th>POS product</th></tr></thead><tbody>
@forelse($listings as $l)<tr><td>{{ $l->external_sku }}</td><td>{{ $l->title }}</td><td>{{ $l->remote_quantity ?? '—' }} @ {{ $l->remote_price_pence!==null?number_format($l->remote_price_pence/100,2):'—' }}</td><td>{{ $l->pushed_quantity ?? '—' }}@if($l->pushed_price_pence!==null) @ {{ number_format($l->pushed_price_pence/100,2) }}@endif</td>
<td><form method="POST" action="{{ route('ra.marketplaces.link',[$platform,$l->id]) }}" style="display:flex;gap:6px">@csrf<select name="ra_product_id"><option value="">Not linked</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected((int)$l->ra_product_id===(int)$p->id)>{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select><button class="btn">Save</button></form></td></tr>
@empty<tr><td colspan="5">No listings loaded yet.</td></tr>@endforelse</tbody></table></div>
@if($kind === 'token')<h3>Create a new listing</h3><form method="POST" action="{{ route('ra.marketplaces.listings.create',$platform) }}" class="form-grid">@csrf
<div class="field"><label>POS product</label><select name="ra_product_id" required>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select></div>
<div class="field"><label>{{ $label }} product ID</label><input name="marketplace_product_id" required maxlength="64"><small>The marketplace's catalogue ID for this exact model.</small></div>
<div class="field"><label>Grade</label><select name="grade">@foreach([10=>'Excellent',11=>'Good',12=>'Fair'] as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
<button class="btn">Create listing</button></form>@endif</div>
<div class="card"><h2>Customer messages</h2>
@forelse($threads as $thread=>$msgs)<details><summary><b>Case {{ $thread }}</b>@if($msgs->first()->external_order_id) · order {{ $msgs->first()->external_order_id }}@endif · {{ $msgs->count() }} message(s)@if($msgs->where('direction','in')->whereNull('read_at')->count()) · <span class="badge">New</span>@endif</summary>
@foreach($msgs as $msg)<p style="margin:8px 0;padding:8px;background:{{ $msg->direction==='in'?'#f2f6fb':'#eef8ef' }}"><b>{{ $msg->direction==='in' ? ($msg->author ?: 'Customer') : 'You' }}</b> <span class="tiny">{{ $msg->sent_at }}</span><br>{{ $msg->body }}</p>@endforeach
<form method="POST" action="{{ route('ra.marketplaces.reply',$platform) }}">@csrf<input type="hidden" name="thread_id" value="{{ $thread }}"><textarea name="body" required minlength="2" maxlength="5000" placeholder="Write a reply"></textarea><button class="btn">Send reply</button></form></details>
@empty<p>No customer messages.</p>@endforelse</div>
@endif
@endif
@endsection
