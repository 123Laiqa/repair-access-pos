@extends('ra.layout')
@section('title', 'Products: bulk edit')
@section('topbar', 'Products: bulk edit')
@section('content')
@include('ra.grids._style')
<style>.pg-wrap{max-height:calc(100vh - 260px)}.pg td.v{padding:7px 8px;text-align:left}.pg td.n{text-align:right}</style>
<div class="pg">
<div class="pg-head"><div><h1>Products: bulk edit</h1><p>Every product column on one page. Click a white cell to change it, tick rows to fill a column in bulk, then Save. Drag a column edge to resize.</p></div>
<a class="btn soft small" href="{{ route('ra.products') }}">← Products</a></div>
<form method="GET" class="pg-bar" action="{{ route('ra.products.bulk') }}">
<label>Find<input name="q" value="{{ $q }}" placeholder="SKU, name or barcode"></label>
@include('ra.partials.device_filter')
<label>Category<select name="category"><option value="">All</option>@foreach($categories as $c)<option @selected($c === $category)>{{ $c }}</option>@endforeach</select></label>
<button>Show</button>
<span class="pg-note" style="margin:0 0 0 auto">{{ number_format($products->total()) }} products</span>
</form>
@if(!$products->total())
<p class="pg-note">No products match.</p>
@else
@include('ra.grids._edit', ['saveUrl' => route('ra.products.bulk.save')])
<div class="pg-wrap"><table>
<thead><tr><th>Product</th><th class="pk"><input type="checkbox" data-pe-all aria-label="Select all rows"></th>@foreach($cols as $c)<th>{{ $label($c) }}</th>@endforeach<th>Device type</th><th>Brand</th><th>Model</th><th>Stock (all)</th>@foreach($branches as $b)<th>Stock: {{ $b->name }}</th>@endforeach</tr></thead>
<tbody>
@foreach($products->items() as $p)
@php $st = collect($stock[$p->id] ?? [])->keyBy('ra_branch_id'); $m = $models[$p->id] ?? null; @endphp
<tr><th>{{ $p->name }}</th><td class="pk"><input type="checkbox" class="pe-pick" aria-label="Select {{ $p->sku }}"></td>
@foreach($cols as $c)
@php $v = $p->$c; @endphp
@if(in_array($c, $editable, true))<td><input class="pg-cell pe" data-row="{{ $p->id }}" data-col="{{ $c }}" data-orig="{{ $cell($c, $v) }}" value="{{ $cell($c, $v) }}" aria-label="{{ $label($c) }} for {{ $p->sku }}" @if(!str_ends_with($c, '_pence')) style="text-align:left" @endif></td>
@elseif(str_ends_with($c, '_pence'))<td class="v n">{{ $v === null ? '' : number_format($v / 100, 2) }}</td>
@elseif($c === 'vat_bps')<td class="v n">{{ $v === null ? '' : rtrim(rtrim(number_format($v / 100, 2), '0'), '.') }}</td>
@elseif(in_array($c, ['is_active', 'serialized'], true) || is_bool($v))<td class="v">{{ $v ? 'Yes' : 'No' }}</td>
@else<td class="v" title="{{ is_scalar($v) ? mb_substr((string) $v, 0, 300) : '' }}">{{ is_scalar($v) ? mb_substr((string) $v, 0, 120) : '' }}</td>@endif
@endforeach
<td class="v">{{ $m->device_type ?? '' }}</td><td class="v">{{ $m->brand ?? '' }}</td><td class="v">{{ $m->model ?? '' }}</td>
<td class="v n">{{ $st->sum('quantity') }}</td>
@foreach($branches as $b)<td class="v n">{{ (int) ($st[$b->id]->quantity ?? 0) }}</td>@endforeach
</tr>
@endforeach
</tbody></table></div>
@include('ra.grids._columns', ['gridKey' => 'products-bulk'])
<div style="margin-top:10px">{{ $products->links() }}</div>
@endif
</div>
@endsection
