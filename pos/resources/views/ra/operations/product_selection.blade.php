@extends('ra.layout')
@section('title', 'Products · Bulk edit')
@section('topbar', 'Products · Bulk edit')
@section('content')
@include('ra.grids._style')
<style>
.pg .selection{background:white;border:1px solid var(--line);border-radius:12px;padding:14px;margin-bottom:16px}
.pg .selection table{width:100%;border-collapse:collapse}
.pg .selection :is(th,td){padding:12px;text-align:left;border-bottom:1px solid var(--line)}
.pg .selection tr:has(:checked){background:#fff5ed}
.pg .selection input{width:17px;height:17px;vertical-align:middle;accent-color:#c64c06}
.pg .pg-bar label[hidden]{display:none}
</style>
<div class="pg">
<div class="pg-head"><div><h1>Select products</h1><p>Choose up to 100 active products on this page. Filtering clears the selection.</p></div>
<a class="btn soft small" href="{{ route('ra.products') }}">← Products</a></div>
<form class="pg-bar" method="GET" action="{{ route('ra.products.bulk') }}">
<label>Find<input name="q" value="{{ $q }}" placeholder="SKU, name or barcode"></label>
@include('ra.partials.device_filter')
<label>Category<select name="category"><option value="">All</option>@foreach($categories as $c)<option @selected($category === $c)>{{ $c }}</option>@endforeach</select></label>
<button>Show</button>
</form>
<form method="POST" action="{{ route('ra.products.review.preview') }}" id="product-selection">
@csrf
<div class="selection" style="overflow:auto">
<table><thead><tr><th>Product</th><th>SKU</th><th>Category</th><th>Sale price</th>@foreach($branches as $b)<th>{{ $b->name }} · units</th>@endforeach</tr></thead>
<tbody>
@forelse($products as $p)
@php $units = collect($stock[$p->id] ?? [])->keyBy('ra_branch_id'); @endphp
<tr><td><label><input type="checkbox" name="ids[]" value="{{ $p->id }}" @disabled(!$p->is_active)> {{ $p->name }}</label>
@if(!$p->is_active) (inactive) @elseif($p->serialized) (serialised) @endif</td>
<td>{{ $p->sku }}</td><td>{{ $p->category ?? '—' }}</td><td>£{{ number_format($p->price_pence / 100, 2) }}</td>
@foreach($branches as $b)<td>{{ $units->get($b->id)->quantity ?? '—' }}</td>@endforeach</tr>
@empty
<tr><td colspan="4">No matching products</td></tr>
@endforelse
</tbody></table>
</div>
<div class="pg-bar">
<strong id="picked" aria-live="polite">0 selected</strong>
<label>Change<select name="field" required><option value="">Choose field</option><option value="price_pence">Sale price</option><option value="category">Category</option>
@if($branches->count())<option value="quantity">Stock quantity</option>@endif</select></label>
<label data-for="price_pence">New price (£)<input name="price" inputmode="decimal" placeholder="12.50"></label>
<label data-for="category">New category<select name="category"><option value="">Choose category</option>@foreach($categories as $c)<option>{{ $c }}</option>@endforeach</select></label>
<label data-for="quantity">Branch<select name="branch"><option value="">Choose branch</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
<label data-for="quantity">Set total units<input name="quantity" inputmode="numeric" placeholder="Whole units"></label>
<button style="margin-left:auto;background:#be4808">Preview changes →</button>
</div>
</form>
{{ $products->links() }}
@if($history->count())
<h3>Your recent changes</h3>
@foreach($history as $entry)
<p><a href="{{ route('ra.products.review.receipt', $entry->id) }}">{{ $entry->applied_at }} · {{ ['price_pence'=>'Sale price','quantity'=>'Stock','category'=>'Category'][$entry->field] }} · {{ $entry->undone_at ? 'Undone' : 'Review or undo' }}</a></p>
@endforeach
@endif
</div>
<script>
(() => {
    const form = document.getElementById('product-selection');
    function refresh() {
        const count = form.querySelectorAll('input:checked').length;
        document.getElementById('picked').textContent = count + ' selected';
        form.querySelectorAll('[data-for]').forEach(label => {
            label.hidden = label.dataset.for !== form.elements.field.value;
            const control = label.querySelector('select,input');
            control.disabled = label.hidden;
            control.required = !label.hidden;
        });
        form.querySelector('button').disabled = !count;
    }
    form.addEventListener('change', refresh);
    window.addEventListener('pageshow', refresh);
    refresh();
})();
</script>
@endsection
