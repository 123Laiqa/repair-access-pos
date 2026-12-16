@extends('ra.layout')
@section('title','Supplier catalogue')
@section('topbar','Supplier catalogue')
@section('content')
<div class="page-head"><div><div class="eyebrow">PURCHASING</div><h1>Supplier catalogue</h1>
<p class="muted">Search your suppliers' price lists in one place and turn the parts you pick into draft purchase orders.</p></div>
<a class="btn light" href="{{ route('ra.po.index') }}">Purchase orders</a></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

<div class="card"><h2>Find a part</h2><form method="GET" action="{{ route('ra.supplier-catalogue.index') }}">
<label>Part, model or supplier SKU<input name="q" value="{{ $q }}" minlength="2" maxlength="100" placeholder="For example: iPhone 13 screen" data-camera-scan="submit"></label>
<button class="btn" type="submit">Search</button></form>
@if(mb_strlen(trim($q)) >= 2)
@if($results->isEmpty())<p class="muted">No parts match "{{ $q }}".</p>@else
<form method="POST" action="{{ route('ra.supplier-catalogue.order') }}">@csrf
<table class="table"><thead><tr><th>Part</th><th>Supplier</th><th>Cost</th><th>Supplier stock</th><th>Your product</th><th>Order</th></tr></thead><tbody>
@foreach($results as $i)<tr><td>{{ $i->name }}<div class="muted">{{ $i->supplier_sku }}@if($i->compatible) · {{ $i->compatible }}@endif</div></td>
<td>{{ $i->supplier_name }}</td><td>£{{ number_format($i->cost_pence / 100, 2) }}</td><td>{{ \App\Services\RaSupplierCatalogue::STOCK[$i->stock_status] ?? 'Unknown' }}</td>
<td>{{ $i->product_name ? $i->product_name.' ('.$i->product_sku.')' : 'Added when ordered' }}</td>
<td><input type="number" name="qty[{{ $i->id }}]" min="0" max="100000" value="0" style="width:80px" aria-label="Quantity of {{ $i->name }}"></td></tr>@endforeach
</tbody></table>
<label>Deliver to<select name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
<button class="btn" type="submit">Create draft orders</button>
<p class="muted">One draft per supplier. Nothing is sent to the supplier until you send the order from Purchase orders.</p></form>
@endif
@endif</div>

<div class="card"><h2>Price lists</h2>
@if($suppliers->isEmpty())<p class="muted">Add a supplier in Purchase orders first.</p>@else
<table class="table"><thead><tr><th>Supplier</th><th>Parts listed</th><th>Last updated</th>@if($feedOn)<th></th>@endif</tr></thead><tbody>
@foreach($suppliers as $s)<tr><td>{{ $s->name }}</td><td>{{ $s->items }}</td><td>{{ $s->updated ? \Carbon\Carbon::parse($s->updated)->format('d M Y H:i') : 'Never' }}</td>
@if($feedOn)<td><form method="POST" action="{{ route('ra.supplier-catalogue.feed', $s->id) }}">@csrf<button class="btn light small" type="submit">Update from test feed</button></form></td>@endif</tr>@endforeach
</tbody></table>
<form method="POST" action="{{ route('ra.supplier-catalogue.upload') }}" enctype="multipart/form-data">@csrf
<label>Supplier<select name="supplier_id" required>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
<label>Price list (CSV with columns sku, name, cost; optional stock and compatible)<input type="file" name="file" accept=".csv,text/csv" required></label>
<button class="btn" type="submit">Preview price list</button></form>@endif</div>
@endsection
