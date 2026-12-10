@extends('ra.layout')
@section('title', 'Stock preview by shop')
@section('topbar', 'Master catalogue · Stock preview')
@section('content')
<style>.sp td,.sp th{padding:6px 8px;text-align:left}</style>
<div class="pagehead"><div><h1>Stock preview by shop</h1><p class="sub">Choose a shop to see its stock by branch, then check a file. Nothing here changes stock: each branch's count is confirmed in that shop's Inventory › Stock spreadsheets.</p></div><a class="btn soft" href="{{ route('ra.price-drafts') }}">Price drafts</a></div>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><form method="GET" action="{{ route('ra.admin.stock-preview') }}" class="form-grid">
<div class="field"><label for="shop">Shop</label><select id="shop" name="shop" required><option value="">Choose a shop</option>@foreach($shops as $s)<option value="{{ $s->id }}" @selected($shop && $shop->id === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div><button class="btn light">Show stock</button></div></form></div>
@if($shop)
<div class="card" id="on-hand"><h2>On hand in {{ $shop->name }}</h2>
@if($branches->count() === 1)<p class="tiny">One location: <strong>{{ $branches->first()->name }}</strong>. Files without a branch column go here.</p>@endif
<table class="sp"><thead><tr><th>SKU</th><th>Item</th>@foreach($branches as $b)<th>{{ $b->name }}</th>@endforeach</tr></thead><tbody>
@forelse($grid as $sku => $g)<tr><td>{{ $sku }}</td><td>{{ $g['name'] }}</td>@foreach($branches as $b)<td data-branch="{{ $b->id }}" data-sku="{{ $sku }}">{{ $g['q'][$b->id] ?? 0 }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ 2 + $branches->count() }}">No stock recorded.</td></tr>@endforelse</tbody></table></div>
<div class="card"><h2>Check a stock file</h2><p class="tiny">Columns: sku, quantity, branch (branch name), imei (optional). Each count is for one branch. A shop total is never split across branches.</p>
<form method="POST" action="{{ route('ra.admin.stock-preview.check') }}" enctype="multipart/form-data">@csrf<input type="hidden" name="shop" value="{{ $shop->id }}">
<div class="field"><label for="stock-file">File</label><input id="stock-file" type="file" name="file" accept=".csv,.xls,.xlsx" required></div><button class="btn">Check file</button></form></div>
@if($preview)
<div class="card" id="stock-file-preview"><h2>{{ $preview['file'] }}: before → after by branch</h2>
@if($preview['rejected'])<div class="notice error" id="stock-rejected">@foreach($preview['rejected'] as $m)<div>{{ $m }}</div>@endforeach</div>@endif
@foreach($preview['groups'] as $bid => $g)<h3 data-branch-group="{{ $bid }}">{{ $g['name'] }}</h3>
<table class="sp"><thead><tr><th>SKU</th><th>IMEI</th><th>Before</th><th>After</th><th>Reserved</th><th></th></tr></thead><tbody>
@foreach($g['lines'] as $l)<tr><td>{{ $l['sku'] }}</td><td>{{ $l['imei'] }}</td><td>{{ $l['before'] ?? '—' }}</td><td>{{ $l['after'] ?? '—' }}</td><td>{{ $l['held'] }}</td><td class="tiny">{{ $l['note'] }}</td></tr>@endforeach</tbody></table>
<p><a class="btn soft" href="{{ route('ra.admin.stock-preview.file', [$token, $bid]) }}">Download {{ $g['name'] }} count file</a> <span class="tiny">The shop confirms it in Inventory › Stock spreadsheets › {{ $g['name'] }}.</span></p>
@endforeach</div>
@endif
@endif
@endsection
