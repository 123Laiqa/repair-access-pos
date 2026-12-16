@extends('ra.layout')
@section('title','Price list preview')
@section('topbar','Supplier catalogue')
@section('content')
<div class="page-head"><div><div class="eyebrow">PRICE LIST PREVIEW</div><h1>{{ $supplier->name }}</h1>
<p class="muted">{{ $count }} parts read. Nothing has changed yet.</p></div><a class="btn light" href="{{ route('ra.supplier-catalogue.index') }}">Back</a></div>
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<div class="card"><h2>What will change</h2>
<p>{{ $diff['added'] }} new · {{ $diff['updated'] }} changed · {{ $diff['removed'] }} no longer listed (hidden, links to your products kept)</p>
@if($diff['price_changes'])<table class="table"><thead><tr><th>SKU</th><th>Was</th><th>Now</th></tr></thead><tbody>
@foreach($diff['price_changes'] as [$sku, $was, $now])<tr><td>{{ $sku }}</td><td>£{{ number_format($was / 100, 2) }}</td><td>£{{ number_format($now / 100, 2) }}</td></tr>@endforeach</tbody></table>@endif
@if($skipped)<p><strong>Rows skipped:</strong></p><ul>@foreach(array_slice($skipped, 0, 20) as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
<h3>First rows</h3><table class="table"><thead><tr><th>SKU</th><th>Name</th><th>Cost</th><th>Stock</th></tr></thead><tbody>
@foreach($sample as $row)<tr><td>{{ $row['supplier_sku'] }}</td><td>{{ $row['name'] }}</td><td>£{{ number_format($row['cost_pence'] / 100, 2) }}</td><td>{{ \App\Services\RaSupplierCatalogue::STOCK[$row['stock_status']] }}</td></tr>@endforeach</tbody></table>
<form method="POST" action="{{ route('ra.supplier-catalogue.apply', $token) }}">@csrf<input type="hidden" name="sha256" value="{{ $diff['sha256'] }}">
<label><input type="checkbox" name="confirm" value="1" required> Update this supplier's price list</label><button class="btn" type="submit">Apply price list</button></form></div>
@endsection
