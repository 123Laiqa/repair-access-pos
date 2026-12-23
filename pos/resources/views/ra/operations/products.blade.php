@extends('ra.layout')
@section('title','Products')
@section('topbar','Products & catalogue')
@section('content')
@php $raSt = \App\Services\Stock\RaStockTools::enabled((int) auth()->user()->ra_shop_id); $cols = $raSt ? \App\Services\Stock\RaStockTools::columns(auth()->user()) : ['stock', 'price', 'availability']; $shows = fn ($c) => in_array($c, $cols, true); @endphp
<div class="pagehead"><div><div class="eyebrow">Inventory</div><h1>Products</h1><p class="sub">Manage SKU, barcode, VAT-inclusive GBP pricing and individual device tracking.</p></div>
@if($canEdit)<div class="actions"><a class="btn soft" href="{{ route('ra.products.bulk') }}">Bulk edit</a><a class="btn" href="#new-product">＋ Add product</a></div>@endif</div>
@includeWhen($raSt && $canEdit, 'ra.stock-tools._tabs')
@includeWhen($raSt && $canEdit, 'ra.stock-tools._cards')
@if($canEdit)
@if(\App\Support\RaSimpler::on())@include('ra.simpler.prices')@endif
<div class="card" id="new-product"><h2>Add product</h2><form method="POST" action="{{ route('ra.products.create') }}">@csrf
<div class="form-grid">
<div class="field"><label>Product name *</label><input required name="name" value="{{ old('name') }}"></div>
<div class="field"><label>SKU *</label><input required name="sku" value="{{ old('sku') }}"></div>
<div class="field"><label>Category</label><input name="category" value="{{ old('category') }}"></div>
<div class="field"><label>Barcode</label><input data-camera-scan name="barcode" value="{{ old('barcode') }}"></div>
<div class="field"><label>Retail price (£, VAT-inclusive) *</label><input name="price" required inputmode="decimal" value="{{ old('price','0.00') }}"></div>
<div class="field"><label for="new-website-price">Website price (£, optional)</label><input id="new-website-price" name="website_price" type="number" min="0.01" max="1000000" step="0.01" inputmode="decimal" value="{{ old('website_price') }}"><small>Leave blank to use the retail price online.</small></div>
<div class="field"><label for="new-trade-price">Trade price (£, optional)</label><input id="new-trade-price" name="trade_price" type="number" min="0.01" max="1000000" step="0.01" inputmode="decimal" value="{{ old('trade_price') }}"><small>Price shown to trade customers.</small></div>
<div class="field"><label for="new-app-price">App price (£, optional)</label><input id="new-app-price" name="app_price" type="number" min="0.01" max="1000000" step="0.01" inputmode="decimal" value="{{ old('app_price') }}"><small>Leave blank to use the website price in the app.</small></div>
<div class="field"><label>Cost price (£) *</label><input name="cost" required inputmode="decimal" value="{{ old('cost','0.00') }}"></div>
<div class="field"><label>VAT rate</label><select name="vat_bps"><option value="2000">20%</option><option value="500">5%</option><option value="0">0%</option></select></div>
<div class="field"><label>Tracking</label><label class="check-row"><input type="checkbox" name="serialized" value="1"> Track each unit by IMEI or device serial</label><label class="check-row"><input type="checkbox" name="is_active" value="1" checked> Available for sale</label><label class="check-row"><input type="checkbox" name="publish_website" value="1"> Include in website catalogue when eligible</label></div>
</div><button class="btn">Create product</button></form></div>
@endif
<div class="card"><div class="pagehead"><h2>Product catalogue</h2><form method="GET"><div class="actions"><input name="q" type="search" value="{{ $search }}" placeholder="SKU, product, barcode">@include('ra.partials.device_filter')<button class="btn soft">Find</button></div></form></div>
@if($raSt)<details class="retail-details"><summary>Choose columns</summary><form method="POST" action="{{ route('ra.stock-tools.columns') }}">@csrf<div style="display:flex;flex-wrap:wrap;gap:4px 20px">@foreach(\App\Services\Stock\RaStockTools::COLUMNS as $k => $c)@if(!$c[2] || $canEdit)<label class="check-row"><input type="checkbox" name="columns[]" value="{{ $k }}" @checked($shows($k))> {{ $c[0] }}</label>@endif
@endforeach</div><button class="btn soft small">Save columns</button></form></details>@endif
<div class="table-wrap"><table><thead><tr><th>Product / SKU</th>@if($shows('stock'))<th>Stock</th>@endif
@if($shows('price'))<th>Price / VAT</th>@endif
@if($shows('availability'))<th>Availability</th>@endif
@foreach(array_diff($cols, ['stock', 'price', 'availability']) as $c)<th>{{ \App\Services\Stock\RaStockTools::COLUMNS[$c][0] }}</th>@endforeach<th>Settings</th></tr></thead><tbody>
@forelse($products as $p)
<tr><td><div class="table-title">{{ $p->name }}</div><div class="table-sub">{{ $p->sku }} · {{ $p->category ?: 'Uncategorised' }}</div><div class="tiny">{{ $p->serialized ? 'IMEI tracked' : 'Quantity tracked' }}</div>@if(\App\Services\RaProductImages::available())<a class="tiny" href="{{ route('ra.product-photos', $p->id) }}">Photos</a>@endif</td>
@if($shows('stock'))<td><b>{{ $stocks[$p->id] ?? 0 }}</b></td>@endif
@if($shows('price'))<td>£{{ number_format($p->price_pence/100,2) }}<div class="tiny">VAT {{ $p->vat_bps/100 }}% included</div>@if(\App\Support\RaSimpler::on())<div class="tiny">{{ isset($p->website_price_pence) ? 'Website £'.number_format($p->website_price_pence/100,2) : 'Website: same as retail' }}<br>{{ isset($p->app_price_pence) ? 'App £'.number_format($p->app_price_pence/100,2) : (isset($p->website_price_pence) ? 'App: same as website' : 'App: same as retail') }}</div>@endif</td>@endif
@if($shows('availability'))<td><span class="pill {{ $p->is_active ? 'active' : 'disabled' }}">{{ $p->is_active ? 'Active' : 'Inactive' }}</span><div class="tiny">{{ $p->publish_website ? 'Marked for website' : 'POS only' }}</div></td>@endif
@foreach(array_diff($cols, ['stock', 'price', 'availability']) as $c)<td>@switch($c)@case('barcode'){{ $p->barcode ?: '–' }}@break
@case('trade'){{ isset($p->trade_price_pence) ? '£'.number_format($p->trade_price_pence / 100, 2) : '–' }}@break
@case('cost')£{{ number_format($p->cost_pence / 100, 2) }}@break
@case('margin')@php $raMade = (int) round($p->price_pence / (1 + $p->vat_bps / 10000)) - $p->cost_pence; @endphp {{ $raMade < 0 ? '−' : '' }}£{{ number_format(abs($raMade) / 100, 2) }}@break
@case('value')£{{ number_format(($stocks[$p->id] ?? 0) * $p->cost_pence / 100, 2) }}@break
@case('added'){{ \App\Services\RaStaffHours::local($p->created_at)->format('j M Y') }}@break
@endswitch</td>@endforeach
<td>@if($canEdit)
@if($raSt)<a class="tiny" style="display:block;margin-bottom:6px" href="{{ route('ra.stock-tools.changes', ['product' => $p->id]) }}" aria-label="Changes to {{ $p->name }}">History</a>@endif
<details class="details"><summary>Edit</summary><form method="POST" action="{{ route('ra.products.update',$p->id) }}">@csrf @method('PATCH')
<div class="field"><label>Product name</label><input required name="name" value="{{ $p->name }}"></div>
<div class="field"><label>SKU</label><input required name="sku" value="{{ $p->sku }}"></div>
<div class="field"><label>Category</label><input name="category" value="{{ $p->category }}"></div>
@if(\Illuminate\Support\Facades\Schema::hasColumn('ra_products','product_line'))<div class="field"><label for="line-{{ $p->id }}">Sold as</label><select id="line-{{ $p->id }}" name="product_line"><option value="">Work it out (tracked = device)</option>@foreach(['part' => 'Part', 'accessory' => 'Accessory', 'device' => 'Device'] as $k => $n)<option value="{{ $k }}" @selected(($p->product_line ?? null) === $k)>{{ $n }}</option>@endforeach</select><small>Used by the Parts, Accessories and Device sales switches.</small></div>@endif
<div class="field"><label>Barcode</label><input data-camera-scan name="barcode" value="{{ $p->barcode }}"></div>
<div class="field"><label>Retail price £</label><input name="price" value="{{ number_format($p->price_pence/100,2,'.','') }}" required></div>
<div class="field"><label for="website-price-{{ $p->id }}">Website price (£, optional)</label><input id="website-price-{{ $p->id }}" name="website_price" type="number" min="0.01" max="1000000" step="0.01" inputmode="decimal" value="{{ isset($p->website_price_pence) ? number_format($p->website_price_pence / 100, 2, '.', '') : '' }}"><small>Leave blank to use the retail price online.</small></div>
<input type="hidden" name="previous_website_price_pence" value="{{ $p->website_price_pence ?? '' }}">
<div class="field"><label for="trade-price-{{ $p->id }}">Trade price (£, optional)</label><input id="trade-price-{{ $p->id }}" name="trade_price" type="number" min="0.01" max="1000000" step="0.01" inputmode="decimal" value="{{ isset($p->trade_price_pence) ? number_format($p->trade_price_pence / 100, 2, '.', '') : '' }}"><small>Price shown to trade customers.</small></div>
<div class="field"><label for="app-price-{{ $p->id }}">App price (£, optional)</label><input id="app-price-{{ $p->id }}" name="app_price" type="number" min="0.01" max="1000000" step="0.01" inputmode="decimal" value="{{ isset($p->app_price_pence) ? number_format($p->app_price_pence / 100, 2, '.', '') : '' }}"><small>Leave blank to use the website price in the app.</small></div>
<div class="field"><label>Cost price £</label><input name="cost" value="{{ number_format($p->cost_pence/100,2,'.','') }}" required></div>
<div class="field"><label>VAT</label><select name="vat_bps"><option value="2000" @selected($p->vat_bps==2000)>20%</option><option value="500" @selected($p->vat_bps==500)>5%</option><option value="0" @selected($p->vat_bps==0)>0%</option></select></div>
<div class="field"><label class="check-row"><input type="checkbox" name="serialized" value="1" @checked($p->serialized)> Track each unit by IMEI or device serial</label><label class="check-row"><input type="checkbox" name="is_active" value="1" @checked($p->is_active)> Active</label><label class="check-row"><input type="checkbox" name="publish_website" value="1" @checked($p->publish_website)> Include in website catalogue when eligible</label></div>
<button class="btn small">Save changes</button></form>
<div style="border-top:1px solid #dce5f1;margin-top:16px;padding-top:14px">
<strong>Update stock by branch</strong>
<p class="tiny">Stock is adjusted separately from product details so every change is recorded in Inventory history. Enter + to add or - to remove.</p>
@if($branches->isEmpty())
<div class="notice error">No assigned active branch available. Contact the shop owner to adjust stock.</div>
@else
<form method="POST" action="{{ route($raSt ? 'ra.stock-tools.review' : 'ra.inventory.adjust') }}" onsubmit="return {{ $raSt ? 'true ||' : '' }} confirm('Record this stock adjustment in the audit history? Please verify the branch, quantity and IMEI.');">
@csrf
<input type="hidden" name="product_id" value="{{ $p->id }}">
<div class="field"><label>Branch *</label><select name="branch_id" required>
<option value="">Select branch</option>
@foreach($branches as $b)
<option value="{{ $b->id }}">{{ $b->name }} — current {{ $stockByBranch[$p->id][$b->id] ?? 0 }}</option>
@endforeach
</select></div>
<div class="field"><label>Quantity change *</label><input name="change" type="number" required min="-10000" max="10000" step="1" placeholder="{{ $p->serialized ? '+1 or -1' : '+5 or -2' }}">
<small class="field-help">{{ $p->serialized ? 'IMEI-tracked device: one unit at a time (+1 or -1).' : 'Example: to increase stock from 2 to 5 enter +3. To remove two, enter -2.' }}</small></div>
<div class="field"><label>IMEI {{ $p->serialized ? '*' : '(not required)' }}</label><input data-camera-scan name="serial" maxlength="120" @if($p->serialized) required @endif @disabled(!$p->serialized) placeholder="{{ $p->serialized ? 'IMEI or manufacturer serial' : 'Only for tracked units' }}"></div>
<div class="field"><label>Reason *</label><select name="reason" required>
<option value="correction">Stock correction</option>
<option value="purchase">Goods received</option>
<option value="opening_stock">Opening stock</option>
<option value="damage">Damage / write-off</option>
<option value="return">Return / re-entry</option>
</select></div>
<button class="btn small" type="submit">{{ $raSt ? 'Check before saving' : 'Record stock adjustment' }}</button>
</form>
@endif
<p class="tiny">Important: Sold IMEIs cannot be restored through manual +1 adjustments. Use a proper return or void workflow for a completed sale.</p>
</div></details>@else <span class="tiny">View only</span> @endif</td></tr>
@empty <tr><td colspan="{{ count($cols) + 2 }}" class="empty">@if(\App\Support\RaSimpler::on() && request()->hasAny(['q','brand','type','model']))No products match. <a href="{{ route('ra.products') }}">Clear filters</a>@else No products yet. Add one to start.@endif</td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $products->links() }}</div></div>
@if(\App\Support\RaSimpler::on())@include('ra.simpler.channel_prices')@endif
@endsection
