@extends('ra.layout')
@section('title','Inventory')
@section('topbar','Inventory & stock movement')
@section('content')
@php $simpler = \App\Support\RaSimpler::on(); @endphp
@if($simpler)
<div class="pagehead"><div><div class="eyebrow">Store operations</div><h1>Inventory</h1></div><div class="actions">@if(\App\Services\Phones\PhoneTrade::for(auth()->user()))<a class="btn" href="{{ route('ra.phones') }}">Phones by IMEI</a> @endif @if(\App\Http\Controllers\RaPriceStockController::on(auth()->user()))<a class="btn" href="{{ route('ra.price-stock') }}">Add phones and accessories</a> @endif<a class="btn" href="{{ config('ra_pos_tools.stock_wizard') ? route('ra.stock-wizard') : '#adjust-stock' }}">Receive stock</a><a class="btn soft" href="#adjust-stock">Adjust quantity</a><a class="btn soft" href="{{ route('ra.stock.index') }}#branch-transfer">Transfer stock</a>
<details class="sx-more"><summary class="btn light">Advanced</summary><div><a  href="{{ route('ra.inventory.grid') }}" data-inventory-grid>Grid view and bulk edit</a> <a  href="{{ route('ra.products') }}">Manage products</a>@if(\App\Services\RaStocktake::available() && in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true)) <a  href="{{ route('ra.stocktake.index') }}">Stocktake</a>@endif @if(\App\Services\RaRefurb::available() && in_array(auth()->user()->ra_role, ['owner','manager','technician'], true)) <a  href="{{ route('ra.refurb.index') }}">Refurbishment</a>@endif @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && Route::has('ra.stock.bulk-add')) <a  href="{{ route('ra.stock.bulk-add') }}">Bulk stock add</a>@endif @if(\Illuminate\Support\Facades\Route::has('ra.stock-files.index'))<a  href="{{ route('ra.stock-files.index') }}">Import or export stock</a>@endif</div></details></div></div>
@else
<div class="pagehead"><div><div class="eyebrow">Store operations</div><h1>Inventory</h1><p class="sub">Stock is stored per branch. Every manual adjustment is logged.</p></div><div>@if(\App\Services\Phones\PhoneTrade::for(auth()->user()))<a class="btn" href="{{ route('ra.phones') }}">Phones by IMEI</a> @endif @if(\App\Http\Controllers\RaPriceStockController::on(auth()->user()))<a class="btn" href="{{ route('ra.price-stock') }}">Add phones and accessories</a> @endif<a class="btn" href="{{ route('ra.inventory.grid') }}" data-inventory-grid>▦ Grid view / Bulk edit</a> <a class="btn soft" href="{{ route('ra.products') }}">Manage products</a>@if(\App\Services\RaStocktake::available() && in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true)) <a class="btn soft" href="{{ route('ra.stocktake.index') }}">Stocktake</a>@endif @if(\App\Services\RaRefurb::available() && in_array(auth()->user()->ra_role, ['owner','manager','technician'], true)) <a class="btn soft" href="{{ route('ra.refurb.index') }}">Refurbishment</a>@endif @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && Route::has('ra.stock.bulk-add')) <a class="btn soft" href="{{ route('ra.stock.bulk-add') }}">Bulk stock add</a>@endif @if(\Illuminate\Support\Facades\Route::has('ra.stock-files.index'))<a class="btn" href="{{ route('ra.stock-files.index') }}">Import or export stock</a>@endif</div></div>
@include('ra.operations.partials.inventory_adjust')
@endif
@includeWhen(\App\Services\Stock\RaStockTools::enabled((int) auth()->user()->ra_shop_id), 'ra.stock-tools._tabs')
@includeWhen(\App\Services\Stock\RaStockTools::enabled((int) auth()->user()->ra_shop_id), 'ra.stock-tools._cards')
<div class="card"><h2>Stock by branch</h2>
<form method="get" class="form-grid" style="margin-bottom:10px"><div class="field"><label for="inv-q">Find product</label><input id="inv-q" name="q" value="{{ request('q') }}" placeholder="Name, SKU or barcode"></div>@if($simpler && $branches->count() > 1)<div class="field"><label for="inv-b">Branch</label><select id="inv-b" name="branch" onchange="this.form.submit()"><option value="">All your branches</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((string) request('branch') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif<div class="field"><label>Brand, device type and model</label>@include('ra.partials.device_filter')</div></form>
<div class="table-wrap"><table {!! $simpler ? 'class="iv"' : '' !!}><thead><tr><th>Product</th><th>SKU</th><th>Branch</th><th>On hand</th><th>{{ $simpler ? 'Reserved' : 'Held for online payment' }}</th><th>Available</th><th>Tracking</th><th>Box / Row</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row->name }}</td><td>{{ $row->sku }}</td><td>{{ $row->branch ?: ($simpler ? 'Not stocked'.($branches->firstWhere('id', (int) request('branch')) ? ' here' : ' in your branches') : 'No stock yet') }}</td><td data-l="On hand">{{ $simpler && $row->quantity === null ? '–' : ($row->quantity ?? 0) }}</td><td data-l="Reserved">{{ $row->held_quantity }}</td><td data-l="Available">{{ max(0, (int) $row->quantity - (int) $row->held_quantity) }}</td><td>{{ $row->serialized ? 'IMEI / device serial' : 'Quantity' }}</td>
<td>@if($row->stock_id)<form method="POST" action="{{ route('ra.lookup.location') }}" style="display:flex;gap:4px;min-width:170px">@csrf<input type="hidden" name="kind" value="stock"><input type="hidden" name="id" value="{{ $row->stock_id }}"><input name="box_number" value="{{ $row->box_number }}" placeholder="Box" aria-label="Box number for {{ $row->name }} at {{ $row->branch }}" maxlength="40" style="width:60px"><input name="row_number" value="{{ $row->row_number }}" placeholder="Row" aria-label="Row number for {{ $row->name }} at {{ $row->branch }}" maxlength="40" style="width:60px"><button class="btn light small">Save</button></form>@else — @endif</td></tr>
@empty <tr><td colspan="8" class="empty">No inventory items found.@if(\App\Support\RaSimpler::on() && request()->hasAny(['q','brand','type','model','branch'])) <a href="{{ route('ra.inventory') }}">Clear filters</a>@endif</td></tr>@endforelse</tbody></table></div>{{ $rows->links() }}</div>
@if($simpler)@include('ra.operations.partials.inventory_adjust')@endif
<div class="card"><h2>Recent stock movements</h2><div class="table-wrap"><table><thead><tr><th>Date</th><th>Product</th><th>Branch</th><th>Change</th><th>Reason</th></tr></thead><tbody>
@forelse($movements as $m)<tr><td>{{ $m->created_at }}</td><td>{{ $m->product }}</td><td>{{ $m->branch }}</td><td>{{ $m->quantity_change > 0 ? '+' : '' }}{{ $m->quantity_change }}</td><td>{{ str_replace('_',' ',ucfirst($m->reason)) }}<div class="tiny">{{ $m->serial }}</div></td></tr>
@empty <tr><td colspan="5" class="empty">No movements recorded.</td></tr>@endforelse</tbody></table></div></div>
@if($simpler)
<style>@media(max-width:610px){.iv{min-width:0}.iv thead{display:none}.iv tr{display:grid;grid-template-columns:repeat(3,1fr);gap:2px 10px;padding:12px 0;border-top:1px solid var(--stroke)}.iv td{border:0;padding:0;font-weight:700}.iv td:nth-child(-n+3){grid-column:1/-1;font-weight:500}.iv td:first-child{font-weight:800}.iv td:nth-child(7){display:none}.iv td:nth-child(8){grid-column:1/-1;margin-top:6px}.iv td[data-l]::before{content:attr(data-l);display:block;font-size:12px;font-weight:600;color:#4f657b}}</style>
@include('ra.simpler.inventory')
@endif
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
