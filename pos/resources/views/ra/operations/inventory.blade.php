@extends('ra.layout')
@section('title','Inventory')
@section('topbar','Inventory & stock movement')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Store operations</div><h1>Inventory</h1><p class="sub">Stock is stored per branch. Every manual adjustment is logged.</p></div><div><a class="btn" href="{{ route('ra.inventory.grid') }}" data-inventory-grid>▦ Grid view / Bulk edit</a> <a class="btn soft" href="{{ route('ra.products') }}">Manage products</a>@if(\App\Services\RaStocktake::available() && in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true)) <a class="btn soft" href="{{ route('ra.stocktake.index') }}">Stocktake</a>@endif @if(\App\Services\RaRefurb::available() && in_array(auth()->user()->ra_role, ['owner','manager','technician'], true)) <a class="btn soft" href="{{ route('ra.refurb.index') }}">Refurbishment</a>@endif @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && Route::has('ra.stock.bulk-add')) <a class="btn soft" href="{{ route('ra.stock.bulk-add') }}">Bulk stock add</a>@endif @if(\Illuminate\Support\Facades\Route::has('ra.stock-files.index'))<a class="btn" href="{{ route('ra.stock-files.index') }}">Import or export stock</a>@endif</div></div>
<div class="card" id="adjust-stock" tabindex="-1"><h2>Receive or adjust stock</h2>
@if($branches->isEmpty())<div class="notice error">Create an active branch and assign your staff before adding stock.</div>@endif
<form method="POST" action="{{ route('ra.inventory.adjust') }}">@csrf
<div class="form-grid">
<div class="field"><label>Branch *</label><select required name="branch_id"><option value="">Select branch</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="stock-product">Product *</label><select id="stock-product" required name="product_id"><option value="">Select product</option>@foreach($products as $p)<option value="{{ $p->id }}" data-unit-tracked="{{ $p->serialized ? '1' : '0' }}" data-price="{{ number_format(((int) $p->price_pence) / 100, 2, '.', '') }}">{{ $p->name }} ({{ $p->sku }}){{ $p->serialized ? ' — IMEI' : '' }}</option>@endforeach</select></div>
<div class="field"><label>Quantity change *</label><input required name="change" type="number" min="-10000" max="10000" placeholder="+10 or -1"><small class="field-help">Add positive quantity, remove negative. For IMEI items use +1 or -1.</small></div>
<div class="field"><label for="stock-imei">IMEI</label><input data-camera-scan id="stock-imei" name="serial" type="text" maxlength="120" aria-describedby="stock-imei-help"><small class="field-help" id="stock-imei-help">For a tracked device without an IMEI, enter its manufacturer serial. Leave blank for quantity-tracked stock.</small></div>
<div class="field" id="stock-price-field" hidden><label for="stock-price">Sale price £</label><input id="stock-price" name="price" inputmode="decimal" maxlength="12"><small class="field-help">Already filled in from your prices. Keep it, or change it for this product.</small></div>
<div class="field"><label for="stock-box">Box number</label><input id="stock-box" name="box_number" maxlength="40" inputmode="text" placeholder="Optional, e.g. 007"></div>
<div class="field"><label for="stock-row">Row number</label><input id="stock-row" name="row_number" maxlength="40" inputmode="text" placeholder="Optional"></div>
<div class="field"><label>Reason *</label><select name="reason"><option value="opening_stock">Opening stock</option><option value="purchase">Goods received</option><option value="correction">Stock correction</option><option value="damage">Damage / write-off</option><option value="return">Return / re-entry</option></select></div>
</div><button class="btn" @disabled($branches->isEmpty() || $products->isEmpty())>Record stock movement</button></form></div>
<div class="card"><h2>Stock by branch</h2>
<form method="get" class="form-grid" style="margin-bottom:10px"><div class="field"><label for="inv-q">Find product</label><input id="inv-q" name="q" value="{{ request('q') }}" placeholder="Name, SKU or barcode"></div><div class="field"><label>Brand, device type and model</label>@include('ra.partials.device_filter')</div></form>
<div class="table-wrap"><table><thead><tr><th>Product</th><th>SKU</th><th>Branch</th><th>On hand</th><th>Held for online payment</th><th>Available</th><th>Tracking</th><th>Box / Row</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row->name }}</td><td>{{ $row->sku }}</td><td>{{ $row->branch ?: 'No stock yet' }}</td><td>{{ $row->quantity ?? 0 }}</td><td>{{ $row->held_quantity }}</td><td>{{ max(0, (int) $row->quantity - (int) $row->held_quantity) }}</td><td>{{ $row->serialized ? 'IMEI / device serial' : 'Quantity' }}</td>
<td>@if($row->stock_id)<form method="POST" action="{{ route('ra.lookup.location') }}" style="display:flex;gap:4px;min-width:170px">@csrf<input type="hidden" name="kind" value="stock"><input type="hidden" name="id" value="{{ $row->stock_id }}"><input name="box_number" value="{{ $row->box_number }}" placeholder="Box" aria-label="Box number for {{ $row->name }} at {{ $row->branch }}" maxlength="40" style="width:60px"><input name="row_number" value="{{ $row->row_number }}" placeholder="Row" aria-label="Row number for {{ $row->name }} at {{ $row->branch }}" maxlength="40" style="width:60px"><button class="btn light small">Save</button></form>@else — @endif</td></tr>
@empty <tr><td colspan="8" class="empty">No inventory items found.@if(\App\Support\RaSimpler::on() && request()->hasAny(['q','brand','type','model'])) <a href="{{ route('ra.inventory') }}">Clear filters</a>@endif</td></tr>@endforelse</tbody></table></div>{{ $rows->links() }}</div>
<div class="card"><h2>Recent stock movements</h2><div class="table-wrap"><table><thead><tr><th>Date</th><th>Product</th><th>Branch</th><th>Change</th><th>Reason</th></tr></thead><tbody>
@forelse($movements as $m)<tr><td>{{ $m->created_at }}</td><td>{{ $m->product }}</td><td>{{ $m->branch }}</td><td>{{ $m->quantity_change > 0 ? '+' : '' }}{{ $m->quantity_change }}</td><td>{{ str_replace('_',' ',ucfirst($m->reason)) }}<div class="tiny">{{ $m->serial }}</div></td></tr>
@empty <tr><td colspan="5" class="empty">No movements recorded.</td></tr>@endforelse</tbody></table></div></div>
<script>
(() => {
    const product = document.getElementById('stock-product');
    const imei = document.getElementById('stock-imei');
    if (!product || !imei) return;
    function syncIdentifier() {
        const tracked = product.selectedOptions[0]?.dataset.unitTracked === '1';
        imei.required = tracked;
        imei.disabled = !tracked;
        if (!tracked) imei.value = '';
    }
    product.addEventListener('change', () => { imei.value = ''; syncIdentifier(); syncPrice(); });
    const priceField = document.getElementById('stock-price-field'), price = document.getElementById('stock-price');
    function syncPrice() {
        const opt = product.options[product.selectedIndex];
        const has = !!(opt && opt.value);
        priceField.hidden = !has; price.value = has ? (opt.dataset.price || '') : ''; price.dataset.was = price.value;
    }
    syncPrice();
    syncIdentifier();
})();
</script>
@endsection
