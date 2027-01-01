@extends('ra.layout')
@section('title','Product Catalogue')
@section('topbar','Catalogue management')
@section('content')
<style>
.ra-catalog-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:20px 0 22px}
.ra-tab{border:1px solid var(--stroke);background:#fff;color:var(--ink);border-radius:10px;padding:10px 14px;font-weight:750;cursor:pointer}
.ra-tab.active{background:var(--brand);border-color:var(--brand);color:#fff}
.ra-panel[hidden], #intake-new-customer[hidden], [data-kind][hidden]{display:none!important}
.ra-panel .card{max-width:950px}.ra-panel .card h2{margin-bottom:7px}
.ra-guide{background:var(--sky2);border:1px solid var(--stroke);padding:12px 15px;border-radius:12px;margin:0 0 16px;color:var(--ink)}
.ra-extra{grid-column:1/-1;padding:12px;border:1px solid var(--stroke);border-radius:10px}
.ra-extra summary{cursor:pointer;font-weight:700;color:var(--brand)}
.ra-extra .field{margin-top:12px}
.ra-panel .form-grid{max-width:950px}
.ra-manage-search{width:100%;max-width:460px;padding:11px 13px;border:1px solid var(--stroke);border-radius:9px;margin:10px 0 15px;background:#fff}
.ra-manage-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.ra-manage-actions details{min-width:145px}
.ra-manage-actions details[open]{min-width:min(300px,75vw)}
.ra-manage-actions details form{margin-top:10px;display:grid;gap:7px}
.ra-manage-actions details label{display:block;font-size:12px;font-weight:700}
.ra-manage-actions details input,.ra-manage-actions details select{width:100%;max-width:300px;padding:9px;border:1px solid var(--stroke);border-radius:8px}
.ra-manage-actions .btn{white-space:nowrap}
.ra-manage-actions summary{cursor:pointer;color:var(--brand);font-weight:700}
.ra-manage-actions .ra-danger{color:#a12b2b;border-color:#e9caca;background:#fff}
.ra-feedback{margin:12px 0;padding:12px 15px;background:#fff4f3;border:1px solid #df9993;border-radius:9px;color:#7a2020}
.ra-result-count{font-size:12px;color:var(--muted);margin-bottom:10px}
.ra-panel[data-panel=manage] .card{max-width:1100px}
@media(max-width:610px){.ra-tab{flex:1 1 45%;text-align:center}}
</style>
@if($errors->any())<div class="ra-feedback" role="alert"><strong>Unable to save changes:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="pagehead"><div><div class="eyebrow">STORE CATALOGUE</div><h1>Product Catalogue</h1><p class="sub">Choose one task. Add categories, models, repairs and products without a long form.</p></div><div class="actions">@if(request('tab') === 'intakes')@include('ra.partials.manage_prices', ['context' => 'buyback'])@endif<a class="btn light" href="{{ route('ra.products') }}">Products & Stock</a></div></div>
<div class="ra-guide"><strong>Quick setup:</strong> Choose category → device/model → repair service or product. Successful saves take you to the next step. Use <strong>Manage Catalogue</strong> to edit, update or remove records.</div>
@php
    $raCatalogFlags = \App\Support\RaShopFeatures::states((int)auth()->user()->ra_shop_id);
    $raShowCatalogue = $raCatalogFlags['retail-catalogue']['enabled'] ?? false;
    $raShowBuyback = $raCatalogFlags['retail-buyback']['enabled'] ?? false;
@endphp
<style>
@if(!$raShowCatalogue)
.ra-panel:not([data-panel="intakes"]), .ra-tab:not([data-tab="intakes"]) { display: none!important; }
@endif
@if(!$raShowBuyback)
.ra-panel[data-panel="intakes"], .ra-tab[data-tab="intakes"] { display: none!important; }
@endif
</style>
<div class="ra-catalog-tabs" role="tablist" aria-label="Catalogue sections">
@if($raShowCatalogue)<button type="button" class="ra-tab" data-tab="categories">Categories</button>@endif
@if($raShowCatalogue)<button type="button" class="ra-tab" data-tab="devices">Devices & Models</button>@endif
@if($raShowCatalogue)<button type="button" class="ra-tab" data-tab="repairs">Repair Types</button>@endif
@if($raShowCatalogue)<button type="button" class="ra-tab" data-tab="buy">Buy Products</button>@endif
@if($raShowCatalogue)<button type="button" class="ra-tab" data-tab="accessories">Accessories</button>@endif
@if($raShowBuyback)<button type="button" class="ra-tab" data-tab="intakes">Customer Buyback</button>@endif
@if($raShowCatalogue)<button type="button" class="ra-tab" data-tab="manage">Manage Catalogue</button>@endif
</div>
@if($canEdit)
<section class="ra-panel" data-panel="categories" hidden><div class="ra-guide">Select Repairs, Buy or Accessories. Leave Parent Category empty for a main category; choose a main category to create a subcategory.</div><div class="card" id="categories"><h2>Categories & subcategories</h2><p class="tiny">Examples: Buy → Phones → Smartphones, Accessories → Audio → Earbuds, Repairs → Phones → Screen.</p><form method="POST" enctype="multipart/form-data" action="{{ route('ra.catalog.category') }}">@csrf
<div class="field"><label>Section</label><select name="channel" id="raNewCategorySection" required><option value="repair">Repairs</option><option value="buy">Buy (devices to purchase or resell)</option><option value="accessories">Accessories</option></select></div>
<div class="field"><label>Category or subcategory name</label><input name="name" required maxlength="120" placeholder="e.g. Chargers"></div>
<div class="field"><label>Parent category (optional; same section only)</label><select name="parent_id" id="raCategoryParent"><option value="">Top-level category</option>@foreach($categories->whereNull('parent_id') as $c)<option data-section="{{ $c->channel }}" value="{{ $c->id }}">{{ ucfirst($c->channel) }} → {{ $c->name }}</option>@endforeach</select></div><div class="field"><label>Category image (optional, JPG/PNG/WebP, max 3MB)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></div><button class="btn">Add category</button></form></div>
<div class="card"><h2>Category tree</h2><div class="grid two">@forelse($categories as $cat)<div class="pill">@if($categoryImages->has($cat->id))<img src="{{ route('ra.catalog2.image.show',['category',$cat->id]) }}" alt="" style="width:30px;height:30px;object-fit:contain;vertical-align:middle;margin-right:8px">@endif{{ ucfirst($cat->channel) }} · {{ $cat->parent_id ? '↳ ' : '' }}{{ $cat->name }}</div>@empty<p class="muted">No categories yet.</p>@endforelse</div></div>
</section>
<section class="ra-panel" data-panel="devices" hidden><div class="card" id="devices"><h2>Shared device library</h2>
@foreach(['types'=>'device type','brands'=>'brand','models'=>'model'] as $section=>$label)
<a class="btn light" href="{{ route('ra.catalog2.library',['section'=>$section,'add'=>$section]) }}">Quick add {{ $label }}</a>
@endforeach</div>
</section>
<section class="ra-panel" data-panel="repairs" hidden><div class="ra-guide">Choose a saved device model, enter the repair name and price.</div><div class="card" id="repairs"><h2>Repair types and pricing</h2><form method="POST" action="{{ route('ra.catalog.repair') }}">@csrf
<div class="field"><label>Device model *</label><select name="device_id" required><option value="">Select model</option>@foreach($devices as $device)<option value="{{ $device->id }}">{{ $device->brand }} {{ $device->model }}</option>@endforeach</select></div>
<div class="field"><label>Repair type *</label><input name="name" required placeholder="Screen Replacement, Battery, Charging Port"></div>
<div class="field"><label>Repair price (£) *</label><input type="number" step="0.01" min="0" name="price" required></div><button class="btn">Add repair type</button></form><p class="tiny">New repair types are also added to the existing counter-booking repair search.</p></div>
</section>
<section class="ra-panel" data-panel="products" hidden><div class="ra-guide" id="raProductGuide">Create a product SKU and add optional specifications.</div><div class="card" id="products"><h2>Add Buy device or Accessory</h2><p class="sub">Create a SKU that works with existing POS stock and checkout. Use a separate SKU for each specification/grade combination.</p><form method="POST" id="raProductForm" action="{{ route('ra.catalog.product') }}">@csrf
<input type="hidden" name="_method" id="raProductMethod" value="POST">
<div class="form-grid">
<div class="field"><label>Product section *</label><select name="channel" id="catalogChannel" required><option value="buy">Buy / Resale device</option><option value="accessories">Accessories</option></select></div>
<div class="field"><label>Category / Subcategory *</label><select name="category_id" id="catalogCategory" required><option value="">Choose category</option>@foreach($categories->where('channel','!=','repair') as $c)<option data-channel="{{ $c->channel }}" value="{{ $c->id }}">{{ ucfirst($c->channel) }} → {{ $c->name }}</option>@endforeach</select></div>
<div class="field" id="modelField"><label>Device / model (Buy)</label><select name="device_id"><option value="">No model selected</option>@foreach($devices as $device)<option value="{{ $device->id }}">{{ $device->brand }} {{ $device->model }}</option>@endforeach</select></div>
<div class="field"><label>Brand</label><input name="brand" placeholder="Apple, Samsung, Anker"></div>
<div class="field"><label>Product name *</label><input name="name" required placeholder="iPhone 16 Pro 256GB Grade A"></div>
<div class="field"><label>SKU *</label><input name="sku" required placeholder="IP16P-256-BLK-A"></div>
<div class="field"><label>Barcode</label><input data-camera-scan name="barcode"></div>
<div class="field" data-kind="buy"><label>Grade</label><select name="grade"><option value="">Not applicable</option>@foreach(['New','A','B','C','D','Refurbished'] as $g)<option>{{ $g }}</option>@endforeach</select></div>
<div class="field" data-kind="buy"><label>Condition</label><input name="condition" placeholder="Excellent, Good, Open box"></div>
<div class="field"><label>Colour</label><input name="colour" placeholder="Black"></div>
<div class="field" data-kind="buy"><label>Storage (GB)</label><input type="number" name="storage_gb" min="0" max="65535" placeholder="256"></div>
<div class="field" data-kind="buy"><label>Memory / RAM (GB)</label><input type="number" name="memory_gb" min="0" max="65535" placeholder="8"></div>
<div class="field" data-kind="accessories"><label>Accessory type</label><input name="accessory_type" placeholder="Earbuds, Charger, Cable, Case"></div>
<div class="field" data-kind="accessories"><label>Connector</label><input name="connector" placeholder="USB-C, Lightning"></div>
<div class="field" data-kind="accessories"><label>Compatibility</label><input name="compatibility" placeholder="iPhone 15/16, Android USB-C"></div>
<div class="field" data-kind="accessories"><label>Power / Wattage</label><input name="wattage" placeholder="20W, 65W"></div>
<div class="field"><label>Selling price (£) *</label><input name="price" type="number" min="0" step="0.01" required></div>
<div class="field"><label>Cost / acquisition estimate (£) *</label><input name="cost" type="number" min="0" step="0.01" required></div>
<div class="field"><label>VAT rate</label><select name="vat_bps"><option value="2000">20%</option><option value="500">5%</option><option value="0">0%</option></select></div>
<details class="ra-extra"><summary>Additional specifications (optional)</summary><div class="field"><label>Extra specifications (optional JSON)</label><textarea name="extra_specs" rows="2" placeholder='{"Bluetooth":"5.3","Battery life":"6 hours"}'></textarea></div></details>
<div class="field"><label class="check-row"><input name="serialized" value="1" type="checkbox"> IMEI / serial tracked (Buy devices always tracked)</label><label class="check-row"><input name="is_active" value="1" type="checkbox" checked> Active for POS</label></div>
</div><button class="btn" id="raProductSave">Create catalogue product</button> <button type="button" class="btn light" id="raCancelProductEdit" hidden>Cancel editing</button></form></div>
</section>
<section class="ra-panel" data-panel="intakes" hidden>
<div class="card" id="intakes">
@if($sellerIds !== null && session('seller_id_for'))<div class="ra-guide" id="seller-next"><strong>Add the seller's ID and photo?</strong> It is optional. <a class="btn" href="{{ route('ra.seller-id', session('seller_id_for')) }}">Add them</a></div>@endif
<h2>Customer sells a device to our shop</h2>
<p class="sub">Select a customer or add their details here. Recording this buyback adds one device to branch stock. Pay the customer separately.</p>
@php
 $buybackValue = static function ($key, $default = '') {
     $value = old('buyback_form') ? old($key, $default) : $default;
     return is_scalar($value) ? (string) $value : '';
 };
 $matches = session('buyback_match_ids', []);
 // Sent here by the IMEI scanner: the phone and its IMEI are filled in.
 $scanOn = \App\Services\RaScanStock::on((int) auth()->user()->ra_shop_id);
 $scanned = fn ($key) => $scanOn && !old('buyback_form') && is_string(request()->query($key)) ? (string) \App\Services\RaScanStock::imei(request()->query($key)) : '';
 $scannedProduct = $scanOn && !old('buyback_form') ? (string) (int) (is_string(request()->query('product')) ? request()->query('product') : 0) : '';
 $selectedCustomer = $matches ? '' : $buybackValue('customer_id', $customers->isEmpty() && $canCreateCustomer ? 'new' : '');
@endphp
<form method="POST" action="{{ route('ra.catalog.intake') }}">
@csrf
<input type="hidden" name="buyback_form" value="1">
<input type="hidden" name="customer_request_key" value="{{ $buybackValue('customer_request_key', (string) Illuminate\Support\Str::uuid()) }}">
<div class="form-grid">
<div class="field"><label for="intake-product">Buy product *</label><select id="intake-product" name="product_id" required><option value="">Select product</option>@foreach($products->where('channel','buy') as $p)<option value="{{ $p->id }}" data-offers-url="{{ route('ra.catalog.intake.offers',$p->id) }}" @selected(($buybackValue('product_id') ?: $scannedProduct) === (string)$p->id)>{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select></div>
<div class="field"><label for="intake-customer">Customer *</label>
<select id="intake-customer" name="customer_id" required><option value="">Select customer</option>
@if($canCreateCustomer)<option value="new" @selected($selectedCustomer === 'new')>Add new customer</option>@endif
@foreach($customers->sortByDesc(fn ($customer) => in_array($customer->id, $matches)) as $customer)
<option value="{{ $customer->id }}" @selected($selectedCustomer === (string)$customer->id)>{{ $customer->name }} (#{{ $customer->id }}){{ in_array($customer->id, $matches) ? ' — matching contact' : '' }}</option>
@endforeach
</select></div>
<fieldset class="field full" id="intake-new-customer" @disabled($selectedCustomer !== 'new') @if($selectedCustomer !== 'new') hidden @endif>
<legend>New customer</legend>
<div class="field"><label for="intake-name">Customer name *</label><input id="intake-name" name="new_name" required maxlength="160" value="{{ $buybackValue('new_name') }}"></div>
<div class="field"><label for="intake-phone">Phone (optional)</label><input id="intake-phone" name="new_phone" type="tel" maxlength="40" value="{{ $buybackValue('new_phone') }}"></div>
<div class="field"><label for="intake-email">Email (optional)</label><input id="intake-email" name="new_email" type="email" maxlength="255" value="{{ $buybackValue('new_email') }}"></div>
</fieldset>
<div class="field"><label for="intake-branch">Receiving branch *</label><select id="intake-branch" name="branch_id" required><option value="">Select branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(($buybackValue('branch_id') ?: ($branches->contains('id',(int)request('branch')) ? (string)(int)request('branch') : '')) === (string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
<div class="field"><label for="intake-serial">IMEI / serial *</label><input data-camera-scan id="intake-serial" name="serial" required maxlength="120" value="{{ $buybackValue('serial') ?: $scanned('imei') }}"></div>
@if($scanOn)<div class="field"><label for="intake-imei2">Second IMEI (if it has two)</label><input id="intake-imei2" name="imei2" inputmode="numeric" maxlength="60" value="{{ $buybackValue('imei2') ?: $scanned('imei2') }}"></div>@endif
<div class="field"><label for="intake-valuation">Trade-in condition</label>
<select id="intake-valuation" name="trade_valuation_id" data-previous="{{ $buybackValue('trade_valuation_id') }}" aria-describedby="intake-offer-help"><option value="">Enter an agreed price</option></select>
<small id="intake-offer-help" aria-live="polite">Choose a device to see its priced conditions.</small></div>
<div class="field"><label for="intake-price">Agreed purchase price (£) *</label><input id="intake-price" name="acquisition_price" type="number" min="0" step="0.01" required value="{{ $buybackValue('acquisition_price') }}"></div>
<div class="field"><label for="intake-method">Payment method recorded *</label><select id="intake-method" name="payment_method">
@foreach(['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'other' => 'Other'] as $value => $label)
<option value="{{ $value }}" @selected($buybackValue('payment_method', 'cash') === $value)>{{ $label }}</option>
@endforeach
</select></div>
@if(config('ra_buyback.hold_until_verified',false))
<div class="field full"><label>Signed seller declaration reference * <input name="seller_declaration_reference" required minlength="5" maxlength="160" value="{{ $buybackValue('seller_declaration_reference') }}"></label></div>
<div class="field full"><label><input type="checkbox" name="seller_ownership_declared" value="1" required> Seller declared ownership and consent to sell (retain signed evidence)</label></div>
@endif
<div class="field full"><label for="intake-notes">Inspection / provenance notes</label><textarea id="intake-notes" name="notes" maxlength="2000">{{ $buybackValue('notes') }}</textarea></div>
</div><button class="btn">Record buyback{{ config('ra_buyback.hold_until_verified',false) ? ' for verification' : ' & add serialised stock' }}</button></form></div>
<div class="card"><h2>Recent customer buybacks</h2><div class="scroll"><table><thead><tr><th>ID</th><th>Product</th><th>Trade-in condition</th><th>Acquisition</th><th>Method</th>@if($sellerIds !== null)<th>Seller ID</th>@endif</tr></thead><tbody>@forelse($intakes as $b)<tr><td>#{{ $b->id }}</td><td>{{ $b->product_name }}</td><td>{{ $b->trade_condition_name ?? '—' }}</td><td>£{{ number_format($b->acquisition_pence/100,2) }}</td><td>{{ str_replace('_',' ',$b->payment_method) }}</td>@if($sellerIds !== null)<td><a href="{{ route('ra.seller-id', $b->id) }}">{{ isset($sellerIds[$b->id]) ? 'Added' : 'Add' }}</a></td>@endif</tr>@empty<tr><td colspan="6">No customer buybacks recorded.</td></tr>@endforelse</tbody></table></div></div>
</section>
<section class="ra-panel" data-panel="manage" hidden>
<div class="ra-guide"><strong>Find and manage records:</strong> Search by name, brand, model, SKU or service. Use Edit to change a record; Delete is permitted only for unused categories/models. Product removal means Archive.</div>
<input class="ra-manage-search" id="raManageSearch" type="search" placeholder="Search catalogue tables…" aria-label="Search catalogue records">
<div class="ra-result-count" id="raResultCount" aria-live="polite"></div>
<div class="ra-guide">All saved records appear in tables below. Edit a record to update it. Deletion is blocked for categories/models still in use. Products are archived to preserve inventory and sales history.</div>
<div class="card"><h2>Categories & subcategories</h2><div class="scroll"><table><thead><tr><th>Section</th><th>Category</th><th>Parent</th><th>Manage</th></tr></thead><tbody>
@forelse($categories as $cat)<tr><td>{{ ucfirst($cat->channel) }}</td><td>{{ $cat->name }}</td><td>{{ optional($categories->firstWhere('id',$cat->parent_id))->name ?? 'Main category' }}</td><td>
<div class="ra-manage-actions"><details><summary>Edit / Update</summary><form method="POST" enctype="multipart/form-data" action="{{ route('ra.catalog.category.update',$cat->id) }}">@csrf @method('PATCH')<label>Name</label><input name="name" value="{{ $cat->name }}" maxlength="120" required><label>Parent</label><select name="parent_id"><option value="">Main category</option>@foreach($categories->where('channel',$cat->channel)->whereNull('parent_id')->where('id','!=',$cat->id) as $parent)<option value="{{ $parent->id }}" @selected($cat->parent_id==$parent->id)>{{ $parent->name }}</option>@endforeach</select><label>Replace image (optional)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp"><button class="btn">Save changes</button></form><form method="POST" action="{{ route('ra.catalog.category.delete',$cat->id) }}" onsubmit="return confirm('Delete this unused category?')">@csrf @method('DELETE')<button class="btn light ra-danger" type="submit">Delete unused</button></form></details></div>
</td></tr>@empty<tr><td colspan="4">No categories yet.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Devices & models</h2><div class="scroll"><table><thead><tr><th>Brand</th><th>Model</th><th>Device type</th><th>Manage</th></tr></thead><tbody>
@forelse($devices as $device)<tr><td>{{ $device->brand }}</td><td>{{ $device->model }}</td><td>{{ $device->device_type }}</td><td><a class="btn light" href="{{ route('ra.catalog2.library',['section'=>'models','type'=>$device->device_type_id,'brand'=>$device->device_brand_id,'model'=>$device->id]) }}">Manage in device library</a></td></tr>@empty<tr><td colspan="4">No models.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Repair types & services</h2><div class="scroll"><table><thead><tr><th>Device</th><th>Service</th><th>Price</th><th>Manage</th></tr></thead><tbody>
@forelse($repairs as $repair)<tr><td>{{ $repair->brand }} {{ $repair->model }}</td><td>{{ $repair->name }}</td><td>£{{ number_format($repair->price_pence/100,2) }}</td><td><div class="ra-manage-actions"><details><summary>Edit / Update</summary><form method="POST" action="{{ route('ra.catalog.repair.update',$repair->id) }}">@csrf @method('PATCH')<label>Repair name</label><input name="name" value="{{ $repair->name }}" required><label>Price (£)</label><input type="number" step="0.01" min="0" name="price" value="{{ number_format($repair->price_pence/100,2,'.','') }}" required><button class="btn">Update repair</button></form><form method="POST" action="{{ route('ra.catalog.repair.delete',$repair->id) }}" onsubmit="return confirm('Deactivate this repair from future bookings? Existing history stays.')">@csrf @method('DELETE')<button class="btn light ra-danger" type="submit">Remove service</button></form></details></div></td></tr>@empty<tr><td colspan="4">No repair services.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Buy products & accessories</h2><p class="tiny">Edit opens the product form with saved values. Archive removes a product from active POS sales; stock and transaction records remain.</p><div class="scroll"><table><thead><tr><th>SKU</th><th>Product</th><th>Section</th><th>Specifications</th><th>Price</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($products as $p)<tr><td>{{ $p->sku }}</td><td>{{ $p->name }}</td><td>{{ ucfirst($p->channel??'Legacy') }}</td><td>{{ implode(' · ',array_filter([$p->detail_brand,$p->grade,$p->colour,$p->storage_gb===null?null:$p->storage_gb.'GB',$p->accessory_type])) }}</td><td>£{{ number_format($p->price_pence/100,2) }}</td><td>{{ $p->is_active?'Active':'Archived' }}</td><td><button class="btn light" type="button" data-edit-product="{{ $p->id }}">Edit</button><form method="POST" action="{{ route('ra.catalog.product.delete',$p->id) }}" onsubmit="return confirm('Archive product from active POS use? Stock/history are preserved.')">@csrf @method('DELETE')<button class="btn light ra-danger" type="submit">Archive</button></form></td></tr>@empty<tr><td colspan="7">No catalogue products.</td></tr>@endforelse</tbody></table></div></div>
</section>
@endif
<script>
(function(){
 const buttons=[...document.querySelectorAll('[data-tab]')];
 const panels=[...document.querySelectorAll('[data-panel]')];
 const productChannel=document.getElementById('catalogChannel');
 const productCategory=document.getElementById('catalogCategory');
 const modelField=document.getElementById('modelField');
 function syncProduct(){
  if(!productChannel||!productCategory)return;
  for(const option of productCategory.options){if(!option.value)continue;option.hidden=option.dataset.channel!==productChannel.value;option.disabled=option.hidden;}
  if(productCategory.selectedOptions[0]?.disabled)productCategory.value='';
  if(modelField)modelField.hidden=productChannel.value!=='buy';
  document.querySelectorAll('[data-kind]').forEach(el=>{el.hidden=el.dataset.kind!==productChannel.value;});
  const guide=document.getElementById('raProductGuide');
  if(guide)guide.textContent=productChannel.value==='buy'?'Create a device SKU with grade, condition, colour, storage and memory.':'Create an accessory SKU with product type, connector, compatibility and wattage.';
 }
 function show(name){
  const panelName=['buy','accessories'].includes(name)?'products':name;
  panels.forEach(p=>{p.hidden=p.dataset.panel!==panelName;});
  buttons.forEach(b=>{const active=b.dataset.tab===name;b.classList.toggle('active',active);b.setAttribute('aria-selected',String(active));});
  if(['buy','accessories'].includes(name)&&productChannel){productChannel.value=name;syncProduct();}
  history.replaceState(null,'','#'+name);
 }
 const categorySection=document.getElementById('raNewCategorySection');
 const parent=document.getElementById('raCategoryParent');
 function syncParents(){if(!categorySection||!parent)return;for(const opt of parent.options){if(!opt.value)continue;opt.disabled=opt.dataset.section!==categorySection.value;opt.hidden=opt.disabled;}if(parent.selectedOptions[0]?.disabled)parent.value='';}
 categorySection?.addEventListener('change',syncParents);syncParents();
 productChannel?.addEventListener('change',()=>{syncProduct();const tab=productChannel.value;buttons.forEach(b=>b.classList.toggle('active',b.dataset.tab===tab));});
 buttons.forEach(b=>b.addEventListener('click',()=>show(b.dataset.tab)));
 syncProduct();
 const productRows={{ Illuminate\Support\Js::from($products) }};
 const form=document.getElementById('raProductForm');
 const createUrl=@json(route('ra.catalog.product'));
 document.querySelectorAll('[data-edit-product]').forEach(btn=>btn.addEventListener('click',()=>{
  const p=productRows.find(row=>Number(row.id)===Number(btn.dataset.editProduct));if(!p||!form)return;
  const channel=p.channel==='accessories'?'accessories':'buy';show(channel);
  form.action=createUrl.replace(/\/products$/, '/products/'+p.id);
  document.getElementById('raProductMethod').value='PATCH';
  productChannel.value=channel;syncProduct();
  const fields={channel,category_id:p.category_id,device_id:p.device_id,brand:p.detail_brand||'',name:p.name,sku:p.sku,barcode:p.barcode,grade:p.grade,condition:p.condition,colour:p.colour,storage_gb:p.storage_gb,memory_gb:p.memory_gb,accessory_type:p.accessory_type,connector:p.connector,compatibility:p.compatibility,wattage:p.wattage,price:(p.price_pence/100).toFixed(2),cost:(p.cost_pence/100).toFixed(2),vat_bps:p.vat_bps,extra_specs:p.extra_specs};
  Object.entries(fields).forEach(([key,value])=>{const el=form.elements.namedItem(key);if(el && value!==null && value!==undefined)el.value=String(value);});
  for(const check of ['is_active','serialized']){const el=form.elements.namedItem(check);if(el)el.checked=!!p[check];}
  document.getElementById('raProductSave').textContent='Update product';document.getElementById('raCancelProductEdit').hidden=false;
  form.scrollIntoView({behavior:'smooth',block:'start'});
 }));
 document.getElementById('raCancelProductEdit')?.addEventListener('click',()=>{form.reset();form.action=createUrl;document.getElementById('raProductMethod').value='POST';document.getElementById('raProductSave').textContent='Create catalogue product';document.getElementById('raCancelProductEdit').hidden=true;syncProduct();});
 const search=document.getElementById('raManageSearch');
 function filterCatalogue(){
  const q=(search?.value||'').trim().toLocaleLowerCase();let total=0,visible=0;
  document.querySelectorAll('[data-panel="manage"] tbody tr').forEach(row=>{
   if(row.querySelector('[colspan]'))return;
   total++;const match=row.textContent.toLocaleLowerCase().includes(q);
   row.hidden=!match;if(match)visible++;
  });
  const status=document.getElementById('raResultCount');
  if(status)status.textContent=`Showing ${visible} of ${total} records`;
 }
 search?.addEventListener('input',filterCatalogue);filterCatalogue();
 const valid=Array.from(document.querySelectorAll('.ra-catalog-tabs [data-tab]')).map(b=>b.dataset.tab);
 const intakeCustomer=document.getElementById('intake-customer');
 const intakeFields=document.getElementById('intake-new-customer');
 intakeCustomer?.addEventListener('change',()=>{
  const existing=intakeCustomer.value!=='new';
  intakeFields.disabled=existing;
  intakeFields.hidden=existing;
 });
 const sku=document.getElementById('intake-product');
 const valuation=document.getElementById('intake-valuation');
 const amount=document.getElementById('intake-price');
 const status=document.getElementById('intake-offer-help');
 let offerRequest=0;
 let restoringOffer=false;
 function useCondition() {
  const selected=valuation.selectedOptions[0];
  amount.readOnly=Boolean(selected?.value);
  if (amount.readOnly) amount.value=(Number(selected.dataset.pence)/100).toFixed(2);
 }
 async function loadConditions(previous='') {
  const request=++offerRequest;
  restoringOffer=Boolean(previous);
  const url=sku.selectedOptions[0]?.dataset.offersUrl;
  valuation.replaceChildren(new Option('Enter an agreed price',''));
  amount.readOnly=false;
  valuation.disabled=!url;
  if (!url) {restoringOffer=false;status.textContent='Choose a device to see its priced conditions.';return;}
  status.textContent='Loading conditions…';
  try {
   const res=await fetch(url,{headers:{Accept:'application/json'},credentials:'same-origin'});
   if (!res.ok) throw new Error('unavailable');
   const {offers}=await res.json();
   if (request!==offerRequest) return;
   for (const offer of offers) {
    const opt=new Option(offer.condition+' — £'+(offer.pence/100).toFixed(2),String(offer.id));
    opt.dataset.pence=String(offer.pence);
    valuation.add(opt);
   }
   const restored=Array.from(valuation.options).find(opt=>opt.value===previous);
   if (previous && !restored) amount.value='';
   if (restored) valuation.value=previous;
   useCondition();
   status.textContent=offers.length ? 'Choose a condition to use its price, or enter an agreed price.' : 'There are no priced conditions for this specification. Enter an agreed price.';
  } catch {
   if (request!==offerRequest) return;
   if (previous) amount.value='';
   status.textContent='Conditions could not be loaded. Select the device again to retry, or enter an agreed price.';
  } finally {if (request===offerRequest) restoringOffer=false;}
 }
 if (sku && valuation && amount && status) {
  sku.addEventListener('change',()=>{amount.value='';loadConditions();});
  valuation.addEventListener('change',()=>{if (!valuation.value) amount.value='';useCondition();});
  valuation.form.addEventListener('submit',event=>{if (restoringOffer) event.preventDefault();});
  loadConditions(valuation.dataset.previous);
 }
 const initialTab=@json(old('buyback_form') ? 'intakes' : null)||new URLSearchParams(location.search).get('tab')||location.hash.substring(1);show(valid.includes(initialTab)?initialTab:(valid[0]||'categories'));
})();
</script>
@endsection
