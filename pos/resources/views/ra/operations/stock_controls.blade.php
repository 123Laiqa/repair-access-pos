@extends('ra.layout')
@section('title','Stock Controls')
@section('topbar','Stock count, transfers & low stock')
@section('content')
@php $simpler = \App\Support\RaSimpler::on(); @endphp
<div class="pagehead"><div><div class="eyebrow">Inventory</div><h1>Stock Controls</h1><p class="sub">Shop-scoped counts, branch transfers and low-stock thresholds.</p></div><a class="btn soft" href="{{ route('ra.inventory') }}">Inventory</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card" id="low-stock-alerts">
<h2>Low stock alerts</h2>
<p>Alerts appear here when the recorded branch stock balance is at or below your minimum. Website collection holds are already deducted; online payment reservations can reduce sellable stock further.</p>
<form method="POST" action="{{ route('ra.stock.threshold') }}">@csrf
<div class="form-grid">
<div class="field"><label for="low-stock-branch">Branch</label><select id="low-stock-branch" name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="low-stock-product">Product</label><select id="low-stock-product" name="product_id" required>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select></div>
<div class="field"><label for="low-stock-minimum">Minimum quantity</label><input id="low-stock-minimum" type="number" name="minimum_quantity" min="0" max="1000000" value="{{ old('minimum_quantity',2) }}" aria-describedby="low-stock-help" required><span id="low-stock-help" class="field-help">Set 0 to turn off this alert.</span></div>
</div><button class="btn">Save alert</button></form>
<h3>Low stock</h3>
<p class="tiny">{{ $low->total() }} {{ $low->total()===1 ? 'alert' : 'alerts' }}@if($low->count()) · Showing {{ $low->firstItem() }}–{{ $low->lastItem() }}@endif</p>
<div class="table-wrap"><table><thead><tr><th>Product</th><th>Branch</th><th>Recorded stock balance</th><th>Alert at</th></tr></thead><tbody>
@forelse($low as $l)<tr><td>{{ $l->product }}</td><td>{{ $l->branch_name }}</td><td>{{ $l->quantity }}</td><td>{{ $l->minimum_quantity }}</td></tr>
@empty<tr><td colspan="4">{{ $low->total() ? 'No alerts on this page.' : 'No low-stock alerts.' }}</td></tr>@endforelse
</tbody></table></div>
@if($low->hasPages() || $low->currentPage()>1)<nav class="actions" aria-label="Low stock alert pages">
@if($low->currentPage()>1)<a class="btn soft" href="{{ $low->url(1) }}">First alerts page</a>@endif
@if($low->previousPageUrl())<a class="btn soft" href="{{ $low->previousPageUrl() }}">Previous alerts</a>@endif
@if($low->nextPageUrl())<a class="btn soft" href="{{ $low->nextPageUrl() }}">Next alerts</a>@endif
</nav>@endif
</div>
<div class="card"><h2>Cycle count (non-serialized products)</h2><p>Draft saves expected stock; posting is blocked if stock changed meanwhile. Exclude items already held for website collection orders from your count; those quantities are already deducted from expected stock. Serialized products cannot be manually counted here.</p><form method="POST" action="{{ route('ra.stock.count.create') }}">@csrf<div class="form-grid"><div class="field"><label>Branch</label><select name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div><div class="field"><label>Product</label><select name="product_id" required>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->serialized ? ' — serial (not supported)' : '' }}</option>@endforeach</select></div><div class="field"><label>Counted quantity (excluding collection holds)</label><input type="number" min="0" max="1000000" name="counted_quantity" required></div><div class="field"><label>Reason</label><input name="reason" maxlength="250" placeholder="Count reference"></div></div><button class="btn">Save count draft</button></form>
<h3 id="stock-count-history">Count history</h3>
<p class="tiny">Count history: {{ $counts->total() }} records · 35 per page @if($counts->count()) · Showing {{ $counts->firstItem() }}–{{ $counts->lastItem() }}@endif</p>
<div class="table-wrap"><table><thead><tr><th>ID</th><th>Product</th><th>Branch</th><th>Expected</th><th>Counted</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($counts as $c)<tr><td>{{ $c->id }}</td><td>{{ $c->product }}</td><td>{{ $branchNames[$c->ra_branch_id] ?? 'Branch #'.$c->ra_branch_id }}</td><td>{{ $c->expected_quantity }}</td><td>{{ $c->counted_quantity }}</td><td>{{ $c->status }}</td><td>@if($c->status==='draft')<form method="POST" action="{{ route('ra.stock.count.post',$c->id) }}" onsubmit="return confirm('Post count and adjust stock?')">@csrf<button class="btn soft">Post count</button></form>@endif</td></tr>@empty<tr><td colspan="7">{{ $counts->total() ? 'No counts on this page.' : 'No counts recorded.' }}</td></tr>@endforelse</tbody></table></div>
@if($counts->hasPages() || $counts->currentPage()>1)<nav class="actions" aria-label="Stock count pages">
@if($counts->currentPage()>1)<a class="btn soft" href="{{ $counts->url(1) }}">First counts page</a>@endif
@if($counts->previousPageUrl())<a class="btn soft" href="{{ $counts->previousPageUrl() }}">Previous counts</a>@endif
@if($counts->nextPageUrl())<a class="btn soft" href="{{ $counts->nextPageUrl() }}">Next counts</a>@endif
</nav>@endif
</div>
<div class="card" id="branch-transfer" tabindex="-1"><h2>{{ $simpler ? 'Transfer stock' : 'Branch transfer' }}</h2><p>{{ $simpler ? 'Create a draft, then dispatch it. Stock leaves the first branch when you dispatch and reaches the second when they confirm it.' : 'Dispatch deducts source stock; destination receives it only after confirmation. Serialized items: enter one IMEI/serial per line.' }}</p>
@if($simpler && $branches->count() < 2)<div class="notice">You need two branches to move stock, and you can work in {{ $branches->count() === 1 ? 'one' : 'none' }}.</div>@else
<form method="POST" action="{{ route('ra.stock.transfer.create') }}">@csrf<div class="form-grid"><div class="field"><label for="tr-from">From branch</label><select id="tr-from" name="source_branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div><div class="field"><label for="tr-to">To branch</label><select id="tr-to" name="destination_branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($simpler && $loop->index === 1)>{{ $b->name }}</option>@endforeach</select></div><div class="field"><label for="tr-item">Product</label><select id="tr-item" name="product_id" required>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->serialized ? ' — IMEI' : '' }}</option>@endforeach</select></div><div class="field"><label for="tr-n">Quantity</label><input id="tr-n" type="number" min="1" max="100000" name="quantity" required>@if($simpler)<small class="field-help" id="tr-free" role="status"></small>@endif</div><div class="field" id="tr-serials"><label for="tr-s">{{ $simpler ? 'IMEI or serial numbers, one per line' : 'Serials (if applicable)' }}</label><textarea id="tr-s" name="serials" rows="3" placeholder="One per line"></textarea></div></div>@if($simpler)<p id="tr-preview" role="status"></p>@endif<button class="btn" id="tr-go">{{ $simpler ? 'Create draft' : 'Create transfer draft' }}</button></form>
@if($simpler)@include('ra.simpler.transfer')@endif
@endif
<h3 id="stock-transfer-history">Transfer history</h3>
<p class="tiny">Transfer history: {{ $transfers->total() }} records · 35 per page @if($transfers->count()) · Showing {{ $transfers->firstItem() }}–{{ $transfers->lastItem() }}@endif</p>
<div class="table-wrap"><table><thead><tr><th>ID</th><th>Product</th><th>From → To</th><th>Qty</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($transfers as $t)<tr><td><a href="{{ route('ra.stock.transfer.show', $t->id) }}">#{{ $t->id }}</a></td><td>{{ $t->product }}</td><td>{{ $branchNames[$t->source_branch_id] ?? 'Branch #'.$t->source_branch_id }} → {{ $branchNames[$t->destination_branch_id] ?? 'Branch #'.$t->destination_branch_id }}</td><td>{{ $t->quantity }}</td><td>{{ $t->status }}</td><td>@if($t->status==='draft' && $branches->contains('id',$t->source_branch_id))<form method="POST" action="{{ route('ra.stock.transfer.dispatch',$t->id) }}" onsubmit="return confirm('Dispatch and deduct source stock?')">@csrf<button class="btn soft">Dispatch</button></form>@elseif($t->status==='in_transit' && $branches->contains('id',$t->destination_branch_id))<form method="POST" action="{{ route('ra.stock.transfer.receive',$t->id) }}" onsubmit="return confirm('Confirm physical arrival at destination?')">@csrf<button class="btn soft">Confirm receipt</button></form>@elseif($t->status==='draft')<span class="tiny">Awaiting source branch dispatch.</span>@elseif($t->status==='in_transit')<span class="tiny">Awaiting destination branch receipt.</span>@endif</td></tr>@empty<tr><td colspan="6">{{ $transfers->total() ? 'No transfers on this page.' : 'No transfers recorded.' }}</td></tr>@endforelse</tbody></table></div>
@if($transfers->hasPages() || $transfers->currentPage()>1)<nav class="actions" aria-label="Stock transfer pages">
@if($transfers->currentPage()>1)<a class="btn soft" href="{{ $transfers->url(1) }}">First transfers page</a>@endif
@if($transfers->previousPageUrl())<a class="btn soft" href="{{ $transfers->previousPageUrl() }}">Previous transfers</a>@endif
@if($transfers->nextPageUrl())<a class="btn soft" href="{{ $transfers->nextPageUrl() }}">Next transfers</a>@endif
</nav>@endif
</div>
@endsection
