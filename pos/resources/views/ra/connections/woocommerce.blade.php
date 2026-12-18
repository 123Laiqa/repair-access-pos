@extends('ra.layout')
@section('title','WooCommerce')
@section('topbar','WooCommerce')
@section('content')
<div class="page-head"><div><div class="eyebrow">INTEGRATIONS</div><h1>WooCommerce stock sync</h1>
<p class="muted">Keep stock levels on your WordPress shop in step with the POS. Products are matched by SKU, so use the same SKU in both.{{ $ordersOn ? ' Paid web orders can come into the POS too.' : ' Orders from your WordPress shop aren\'t brought into the POS yet.' }}</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($c)
<div class="card"><h2>{{ parse_url($c->store_url, PHP_URL_HOST) }} · {{ $c->active ? 'Syncing' : 'Not syncing' }}</h2>
@if($c->last_error)<p class="alert warning">{{ $c->last_error }} Syncing was paused.</p>@endif
<p class="muted">Last run: {{ $c->last_run_at ? \Carbon\Carbon::parse($c->last_run_at)->setTimezone('Europe/London')->format('j M H:i') : 'never' }} ·
In step: {{ (int) ($states['synced'] ?? 0) }} · Not in the store: {{ (int) ($states['not_found'] ?? 0) }} · Failed: {{ (int) ($states['failed'] ?? 0) }}</p>
<div class="actions">
@foreach(['test' => 'Test connection', $c->active ? 'pause' : 'start' => $c->active ? 'Pause syncing' : 'Start syncing', 'sync' => 'Sync now'] as $a => $label)
<form method="POST" action="{{ route('ra.woocommerce.action', $a) }}">@csrf<button class="btn {{ $a === 'start' ? 'primary' : 'soft' }}" type="submit" @disabled($a === 'sync' && !$c->active)>{{ $label }}</button></form>@endforeach
<form method="POST" action="{{ route('ra.woocommerce.action', 'disconnect') }}" onsubmit="return confirm('Disconnect your WooCommerce store?')">@csrf<button class="btn soft" type="submit">Disconnect</button></form></div>
@if($problems->isNotEmpty())<h3>Products to look at</h3><table class="table"><thead><tr><th>Product</th><th>SKU</th><th>Problem</th></tr></thead><tbody>
@foreach($problems as $p)<tr><td>{{ $p->name }}</td><td>{{ $p->sku }}</td><td>{{ $p->state === 'not_found' ? 'No simple product with this SKU in the store' : $p->last_error }}</td></tr>@endforeach</tbody></table>@endif
</div>
@if($ordersOn && $c->import_orders)
<div class="card"><h2>Web orders</h2>
<p class="muted">Paid orders placed in your store since you switched this on. Accepting an order takes the items out of POS stock, so the next stock sync keeps your store right.
Completing it marks it completed in your store, which sends WooCommerce's usual "order complete" email to the customer.</p>
@if($orders->isEmpty())<p class="muted">No web orders yet. New ones are checked every few minutes{{ $c->orders_run_at ? ', last at '.\Carbon\Carbon::parse($c->orders_run_at)->setTimezone('Europe/London')->format('j M H:i') : '' }}.</p>
@else<table class="table"><thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
@foreach($orders as $o)
@php($data = json_decode($o->payload, true) ?: ['lines' => [], 'number' => $o->external_order_id])
<tr><td>#{{ $data['number'] ?? $o->external_order_id }}<div class="small muted">{{ $o->ordered_at ? \Carbon\Carbon::parse($o->ordered_at)->setTimezone('Europe/London')->format('j M H:i') : '' }}</div></td>
<td>{{ $o->customer_name ?: '—' }}</td>
<td>@foreach($data['lines'] as $l)<div>{{ $l['quantity'] }} × {{ $l['title'] }} <span class="small muted">{{ $l['sku'] !== '' ? $l['sku'] : 'no SKU' }}</span></div>@endforeach</td>
<td>{{ $o->currency === 'GBP' ? '£' : $o->currency.' ' }}{{ number_format($o->total_pence / 100, 2) }}</td>
<td>{{ ['new' => 'New', 'accepted' => 'Accepted', 'shipped' => 'Completed', 'ignored' => 'Left out'][$o->status] ?? $o->status }}{{ $o->tracking_number ? ' · '.$o->tracking_number : '' }}</td>
<td>@if($o->status === 'new')
<form method="POST" action="{{ route('ra.woocommerce.order', [$o->id, 'accept']) }}">@csrf<button class="btn primary" type="submit">Accept</button></form>
<form method="POST" action="{{ route('ra.woocommerce.order', [$o->id, 'ignore']) }}">@csrf<button class="btn soft" type="submit">Leave out</button></form>
@elseif($o->status === 'accepted')
<form method="POST" action="{{ route('ra.woocommerce.order', [$o->id, 'complete']) }}">@csrf<input name="carrier" placeholder="Carrier (optional)" maxlength="60"><input name="tracking" placeholder="Tracking (optional)" maxlength="64"><button class="btn primary" type="submit">Mark completed</button></form>
@endif</td></tr>
@endforeach</tbody></table>@endif
</div>@endif
@endif
<div class="card"><h2>{{ $c ? 'Settings' : 'Connect your store' }}</h2>
<p class="muted">In WordPress go to WooCommerce, Settings, Advanced, REST API, and add a key with Read/Write permission. Paste the two codes here. They're stored encrypted.</p>
<form method="POST" action="{{ route('ra.woocommerce.save') }}">@csrf
<div class="field"><label>Store address</label><input name="store_url" required placeholder="https://www.yourshop.co.uk" value="{{ old('store_url', $c->store_url ?? '') }}"></div>
<div class="field"><label>Consumer key</label><input name="consumer_key" autocomplete="off" placeholder="{{ $c ? 'Saved. Paste a new one to replace it.' : 'ck_…' }}"></div>
<div class="field"><label>Consumer secret</label><input name="consumer_secret" type="password" autocomplete="new-password" placeholder="{{ $c ? 'Saved' : 'cs_…' }}"></div>
<div class="field"><label>Stock from</label><select name="branch_id"><option value="">All branches added together</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected(($c->ra_branch_id ?? null) == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
<label class="check-row"><input type="hidden" name="push_prices" value="0"><input type="checkbox" name="push_prices" value="1" @checked($c->push_prices ?? false)> Also send prices (website price, or retail price when there's none). This changes the prices customers see in your store.</label>
@if($ordersOn)<label class="check-row"><input type="hidden" name="import_orders" value="0"><input type="checkbox" name="import_orders" value="1" @checked($c->import_orders ?? false)> Bring paid web orders into the POS. Only orders placed after you tick this come in.</label>@endif
<button class="btn primary" type="submit">Save</button></form></div>
@endsection
