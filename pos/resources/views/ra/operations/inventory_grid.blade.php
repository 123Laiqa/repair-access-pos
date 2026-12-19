@extends('ra.layout')
@section('title', 'Inventory: grid')
@section('topbar', 'Inventory: grid and bulk edit')
@section('content')
@include('ra.grids._style')
<style>.pg td.v{padding:7px 8px;text-align:left}.pg td.n{text-align:right}.pg .pe{min-width:60px}</style>
<div class="pg">
<div class="pg-head"><div><h1>Inventory: grid and bulk edit</h1><p>Sale price, then quantity, box and row for each branch. Click a cell to change it, tick rows to fill a column in bulk, then Save. Quantity changes are recorded as stock corrections in the movement history.</p></div>
<a class="btn soft small" href="{{ route('ra.inventory') }}">← Inventory</a></div>
<form method="GET" class="pg-bar" action="{{ route('ra.inventory.grid') }}">
<label>Find<input name="q" value="{{ $q }}" placeholder="SKU, name or barcode"></label>
@include('ra.partials.device_filter')
<button>Show</button>
<span class="pg-note" style="margin:0 0 0 auto">{{ number_format($products->total()) }} products</span>
</form>
@if($branches->isEmpty())
<p class="pg-note">Create an active branch and assign your staff before adding stock.</p>
@elseif(!$products->total())
<p class="pg-note">No products match.</p>
@else
@include('ra.grids._edit', ['saveUrl' => route('ra.inventory.grid.save')])
<div class="pg-wrap"><table>
<thead><tr><th>Product</th><th class="pk"><input type="checkbox" data-pe-all aria-label="Select all rows"></th><th>SKU</th><th>Brand</th><th>Model</th><th>Sale price</th>
@foreach($branches as $b)<th>Qty: {{ $b->name }}</th><th>Box: {{ $b->name }}</th><th>Row: {{ $b->name }}</th>@endforeach</tr></thead>
<tbody>
@foreach($products->items() as $p)
@php $st = $stock[$p->id] ?? collect(); $m = $models[$p->id] ?? null; $price = \App\Http\Controllers\RaProductsBulkController::show('price_pence', $p->price_pence); @endphp
<tr><th>{{ $p->name }}</th><td class="pk"><input type="checkbox" class="pe-pick" aria-label="Select {{ $p->sku }}"></td>
<td class="v">{{ $p->sku }}</td><td class="v">{{ $m->brand ?? '' }}</td><td class="v">{{ $m->model ?? '' }}</td>
<td><input class="pg-cell pe" data-row="{{ $p->id }}" data-col="price_pence" data-orig="{{ $price }}" value="{{ $price }}" inputmode="decimal" aria-label="Sale price for {{ $p->sku }}"></td>
@foreach($branches as $b)
@php $s = $st[$b->id] ?? null; $qty = (string) (int) ($s->quantity ?? 0); @endphp
<td><input class="pg-cell pe" data-row="{{ $p->id }}" data-col="q:{{ $b->id }}" data-orig="{{ $qty }}" value="{{ $qty }}" inputmode="numeric" aria-label="Quantity at {{ $b->name }} for {{ $p->sku }}" @if($p->serialized) readonly title="Tracks IMEI/serial: change it one unit at a time on the Inventory page" @endif></td>
<td><input class="pg-cell pe" data-row="{{ $p->id }}" data-col="box:{{ $b->id }}" data-orig="{{ $s->box_number ?? '' }}" value="{{ $s->box_number ?? '' }}" maxlength="40" style="text-align:left" aria-label="Box at {{ $b->name }} for {{ $p->sku }}"></td>
<td><input class="pg-cell pe" data-row="{{ $p->id }}" data-col="row:{{ $b->id }}" data-orig="{{ $s->row_number ?? '' }}" value="{{ $s->row_number ?? '' }}" maxlength="40" style="text-align:left" aria-label="Row at {{ $b->name }} for {{ $p->sku }}"></td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
@include('ra.grids._columns', ['gridKey' => 'inventory'])
<div style="margin-top:10px">{{ $products->links() }}</div>
@endif
</div>
@endsection
