@extends('ra.layout')
@section('title','Accessories Management')
@section('topbar','Accessories')
@section('content')
<div class="pagehead"><div><div class="eyebrow">CATALOGUE MANAGEMENT</div><h1>Accessories Management</h1><p class="sub">Categories, product details, images and compatible models in one place.</p></div><div class="actions"><a class="btn light" href="{{ route('ra.category.manager') }}">Manage categories</a><a class="btn light" href="{{ route('ra.accessory-junk.index') }}">Manage Junk</a></div></div>
@include('ra.catalog-files.link',['fileKind'=>'accessories','fileLabel'=>'accessory'])
@if($canEdit)
<div class="card"><h2>Add accessory</h2>
@if($categories->isEmpty())<p class="muted">First create a shared category using Manage categories above.</p>@else
<form action="{{ route('ra.accessory.store') }}" method="POST" enctype="multipart/form-data">@csrf
<div class="form-grid">
<div class="field"><label>Shared category / subcategory</label><select name="category_id" required><option value="">Choose category</option>
@foreach($categories as $c)
<option value="{{ $c->id }}">{{ $c->parent_id ? '↳ ' : '' }}{{ $c->name }}</option>
@endforeach
</select></div>
<div class="field"><label>Accessory name</label><input name="name" required maxlength="180" value="{{ old('name') }}" placeholder="20W USB-C Charger"></div>
<div class="field"><label>SKU</label><input name="sku" required maxlength="100" value="{{ old('sku') }}" placeholder="CHARGER-USBC-20W"></div>
<div class="field"><label>Brand (optional)</label><input name="brand" maxlength="100" value="{{ old('brand') }}"></div>
<div class="field"><label>Type (optional)</label><input name="accessory_type" maxlength="80" placeholder="Charger, Cable, Case"></div>
<div class="field"><label>Barcode (optional)</label><input data-camera-scan name="barcode" maxlength="120"></div>
<div class="field"><label>Connector (optional)</label><input name="connector" maxlength="80" placeholder="USB-C"></div>
<div class="field"><label>Wattage (optional)</label><input name="wattage" maxlength="40" placeholder="20W"></div>
<div class="field"><label>Cost (£)</label><input name="cost" type="number" min="0" step="0.01" required></div>
<div class="field"><label>Selling price (£)</label><input name="price" type="number" min="0" step="0.01" required></div>
<div class="field"><label>VAT</label><select name="vat_bps"><option value="2000">20%</option><option value="0">0%</option><option value="500">5%</option></select></div>
<div class="field"><label>Image (optional; JPG, PNG, WebP; max 3 MB)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></div>
<div class="field full"><label>General compatibility notes (optional)</label><input name="compatibility" maxlength="180" placeholder="Fits most USB-C devices"></div>
<div class="field full"><label>Additional specifications — JSON object (optional)</label><textarea name="extra_specs" placeholder='{"Cable length":"1m"}'></textarea></div>
<div class="field full"><label>Compatible models (optional — leave unselected for general accessories)</label><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));max-height:170px;overflow:auto;gap:6px">
@foreach($models as $m)
<label style="display:flex;align-items:center;gap:5px"><input type="checkbox" name="device_ids[]" value="{{ $m->id }}" style="width:auto;min-height:0">{{ $m->brand }} {{ $m->model }}</label>
@endforeach
</div></div>
</div><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_active" value="1" checked style="width:auto;min-height:0">Active in POS</label>
<button class="btn" type="submit">Save accessory</button></form>@endif</div>
@endif
<div class="card"><div class="pagehead"><h2>Manage accessories</h2><form method="GET"><input name="q" value="{{ request('q') }}" placeholder="Search name or SKU"><button class="btn small">Search</button></form></div><div class="scroll"><table><thead><tr><th>Product</th><th>Price</th><th>Status</th><th>Manage</th></tr></thead><tbody>
@forelse($products as $p)
<tr><td><b>{{ $p->name }}</b><div class="tiny">{{ $p->sku }}</div>@if($images->has($p->id))<img src="{{ route('ra.accessory.image',$p->id) }}" alt="Accessory" style="width:75px;height:75px;object-fit:contain">@endif</td><td>£{{ number_format($p->price_pence/100,2) }}</td><td>{{ in_array($p->id,$junkIds) ? 'Junk' : ($p->is_active ? 'Active':'Archived') }}</td><td>
@if($canEdit && !in_array($p->id,$junkIds))<details class="details"><summary>Edit / Update</summary><form method="POST" enctype="multipart/form-data" action="{{ route('ra.accessory.update',$p->id) }}">@csrf @method('PATCH')<div class="form-grid"><div class="field"><label>Category</label><select name="category_id">
@foreach($categories as $c)
<option value="{{ $c->id }}" @selected($c->id==$p->category_id)>{{ $c->name }}</option>
@endforeach
</select></div><div class="field"><label>Name</label><input name="name" value="{{ $p->name }}" required></div><div class="field"><label>SKU</label><input name="sku" value="{{ $p->sku }}" required></div><div class="field"><label>Brand</label><input name="brand" value="{{ $p->detail_brand }}"></div><div class="field"><label>Type</label><input name="accessory_type" value="{{ $p->accessory_type }}"></div><div class="field"><label>Barcode</label><input data-camera-scan name="barcode" value="{{ $p->barcode }}"></div><div class="field"><label>Connector</label><input name="connector" value="{{ $p->connector }}"></div><div class="field"><label>Wattage</label><input name="wattage" value="{{ $p->wattage }}"></div><div class="field"><label>Cost (£)</label><input type="number" name="cost" step="0.01" min="0" value="{{ number_format($p->cost_pence/100,2,'.','') }}" required></div><div class="field"><label>Price (£)</label><input type="number" name="price" step="0.01" min="0" value="{{ number_format($p->price_pence/100,2,'.','') }}" required></div><div class="field"><label>VAT</label><select name="vat_bps"><option value="2000" @selected($p->vat_bps == 2000)>20%</option>
<option value="0" @selected($p->vat_bps == 0)>0%</option>
<option value="500" @selected($p->vat_bps == 500)>5%</option></select></div><div class="field"><label>Replace image</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></div><div class="field full"><label>Compatibility notes</label><input name="compatibility" value="{{ $p->compatibility }}"></div><div class="field full"><label>Extra specifications (JSON)</label><textarea name="extra_specs">{{ $p->extra_specs }}</textarea></div><div class="field full"><label>Compatible models</label><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));max-height:160px;overflow:auto">
@foreach($models as $m)
<label style="display:flex;align-items:center;gap:5px"><input type="checkbox" name="device_ids[]" value="{{ $m->id }}" @checked(($links->get($p->id)??collect())->contains('device_id',$m->id)) style="width:auto;min-height:0">{{ $m->brand }} {{ $m->model }}</label>
@endforeach
</div></div></div><label style="display:flex;align-items:center;gap:5px"><input type="checkbox" name="is_active" value="1" @checked($p->is_active) style="width:auto;min-height:0">Active</label><button class="btn">Update accessory</button></form></details>@elseif(in_array($p->id,$junkIds))<span class="tiny">Restore from Junk before editing</span>@else — @endif
</td></tr>@empty<tr><td colspan="4">No accessories yet.</td></tr>@endforelse
</tbody></table></div>{{ $products->links() }}</div>
@endsection
