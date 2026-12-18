@extends('ra.layout')
@section('title','Repair Service Catalogue')
@section('topbar','Repair Services')
@section('content')
@if(in_array(auth()->user()->ra_role,['owner','manager'],true))
<p><a class="btn light" href="{{ route('ra.shop-quotes.manage') }}">Import repair menu and manage quotations</a></p>
@endif
<div class="pagehead"><div><div class="eyebrow">CATALOGUE MANAGEMENT</div><h1>Repair Services</h1><p class="sub">Choose a device type, brand and model, then manage the repair services offered for that model.</p></div><a class="btn light" href="{{ route('ra.catalog2.home') }}">← Catalogue</a></div>
@if(config('ra_pos_tools.repair_price_grid'))<p><a class="btn" href="{{ route('ra.repair-grid') }}">Open the repair price grid</a></p>@endif
@include('ra.catalog-files.link',['fileKind'=>'repair','fileLabel'=>'repair service'])
@if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($canEdit)
<div class="card"><h2>Repair type names (shared across stores)</h2><p class="tiny">Names only, no default or fixed prices. Each shop enters its own price for each model.</p>
<form method="POST" action="{{ route('ra.repair-type-name.store') }}">@csrf
<div class="form-grid"><div class="field"><label>New repair type name</label><input name="name" required maxlength="160" placeholder="Screen Replacement"></div></div>
<button class="btn" type="submit">Create repair type name</button></form></div>
<div class="card"><h2>Add repair service</h2><form method="POST" action="{{ route('ra.catalog.repair') }}">@csrf
<div class="form-grid"><div class="field"><label>Device type</label><select id="repairDeviceType"><option value="">Select type</option>@foreach($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div><div class="field"><label>Brand</label><select id="repairBrand"><option value="">Select brand</option>@foreach($brands as $b)<option data-type="{{ $b->device_type_id }}" value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div><div class="field"><label>Model</label><select name="device_id" required id="repairModel"><option value="">Select model</option>@foreach($models as $m)<option data-type="{{ $m->device_type_id }}" data-brand="{{ $m->device_brand_id }}" value="{{ $m->id }}">{{ $m->brand }} {{ $m->model }}</option>@endforeach</select></div><div class="field"><label>Shared category (optional)</label><select name="category_id"><option value="">No category</option>@foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->parent_id?'↳ ':'' }}{{ $cat->name }}</option>@endforeach</select></div><div class="field"><label>Repair type</label><select name="name" required><option value="">Choose repair type</option>
@foreach($repairTypeNames as $repairTypeName)
<option value="{{ $repairTypeName->name }}">{{ $repairTypeName->name }}</option>
@endforeach
</select></div><div class="field"><label>Price (£)</label><input name="price" type="number" step="0.01" min="0" required></div></div>
<div class="field"><label class="check-row"><input type="hidden" name="publish_website" value="0"><input type="checkbox" name="publish_website" value="1" checked> Show on website for repair bookings</label></div>
<button class="btn">Add repair service with this price</button> <a class="btn light" href="{{ route('ra.catalog2.library') }}">Managedevice library</a></form></div>
@endif
<div class="card"><h2>Existing repair services</h2><div class="scroll"><table><thead><tr><th>Device</th><th>Service</th><th>Shared category</th><th>Price</th><th>Manage</th></tr></thead><tbody>
@forelse($repairs as $repair)<tr><td>{{ $repair->brand }} {{ $repair->model }}@if(!empty($repair->device_type)) · {{ $repair->device_type }}@endif</td><td>{{ $repair->name }}</td><td>{{ optional($categories->firstWhere('id',$repair->category_id))->name ?: ($repair->category_id ? 'Inactive / Junk category #'.$repair->category_id : '—') }}</td><td>£{{ number_format($repair->price_pence/100,2) }}</td><td>
@if($canEdit)<details><summary>Edit / Update</summary><form method="POST" action="{{ route('ra.catalog.repair.update',$repair->id) }}">@csrf @method('PATCH')<div class="field"><label>Service</label><input name="name" required maxlength="160" value="{{ $repair->name }}"></div><div class="field"><label>Shared category (optional)</label><select name="category_id"><option value="">No category</option>@if($repair->category_id && !$categories->contains('id',$repair->category_id))<option value="{{ $repair->category_id }}" selected>Inactive / Junk category (restore before editing)</option>@endif @foreach($categories as $cat)<option value="{{ $cat->id }}" @selected($cat->id==$repair->category_id)>{{ $cat->name }}</option>@endforeach</select></div><div class="field"><label>Price (£)</label><input name="price" type="number" step="0.01" min="0" required value="{{ number_format($repair->price_pence/100,2,'.','') }}"></div><button class="btn">Save changes</button></form><p class="tiny">Only this repair service is removed; the device model remains.</p></details><form method="POST" action="{{ route('ra.catalog.repair.delete', $repair->id) }}" onsubmit="return confirm('Delete this repair service and price from new bookings? The device model and other services will remain.')" style="margin-top:8px">@csrf @method('DELETE')<button class="btn light" type="submit">Delete repair service</button></form>@else — @endif
</td></tr>@empty<tr><td colspan="5">No repair services recorded.</td></tr>@endforelse
</tbody></table></div><p class="tiny">Creates and updates use the existing tenant-scoped repair catalogue actions,keeping counter-booking service pricing in sync. Existing repair histories are not edited.</p></div>

<div class="card"><h2>Counter repair services</h2><p class="sub">Existing counter services appear here even when they were not created in the catalogue. Moving to Junk disables new bookings; historical tickets remain.</p>
<div class="scroll"><table><thead><tr><th>Device</th><th>Service</th><th>Price</th><th>Status</th><th>Manage</th></tr></thead><tbody>
@forelse($counter as $svc)
@php $inJunk=$junk->get($svc->id); @endphp
<tr><td>{{ $svc->device_brand }} {{ $svc->device_model }} · {{ ($svc->device_type ?? '') ?: 'No model linked' }}</td><td>{{ $svc->repair_name }}</td><td>£{{ number_format($svc->price_pence/100,2) }}</td><td>{{ $inJunk?'Junk':($svc->is_active?'Active':'Inactive') }}<div class="tiny">{{ $svc->publish_website ? 'Enabled for website' : 'POS only' }}</div></td><td>
@if($canEdit)
@if($inJunk)
<form method="POST" action="{{ route('ra.counter-junk.restore',$svc->id) }}" style="display:inline">@csrf<button class="btn light" type="submit">Restore</button></form>
@if($canPurge)
<form method="POST" action="{{ route('ra.counter-junk.permanent',$svc->id) }}" style="display:inline" onsubmit="return confirm('Permanently delete this UNUSED counter repair service? This cannot be undone.')">@csrf @method('DELETE')<button class="btn light" type="submit">Delete permanently</button></form>
@endif
@else
<form method="POST" action="{{ route('ra.catalog.repair.website',$svc->id) }}" style="display:inline">
 @csrf @method('PATCH')
 <input type="hidden" name="publish_website" value="{{ $svc->publish_website ? '0' : '1' }}">
 <button class="btn light" type="submit">{{ $svc->publish_website ? 'Hide on website' : 'Show on website' }}</button>
</form>
<form method="POST" action="{{ route('ra.counter-junk.move',$svc->id) }}" style="display:inline" onsubmit="return confirm('Move this service to Junk and stop offering it for new bookings?')">@csrf<button class="btn light" type="submit">Move to Junk</button></form>
@endif
@else — @endif
</td></tr>
@empty<tr><td colspan="5">No counter services yet.</td></tr>@endforelse
</tbody></table></div></div>

<script>(function(){const t=document.getElementById('repairDeviceType'),b=document.getElementById('repairBrand'),m=document.getElementById('repairModel');if(!t||!b||!m)return;function filter(s,fn){for(const o of s.options){if(!o.value)continue;o.hidden=o.disabled=!fn(o);}if(s.selectedOptions[0]?.disabled)s.value='';}function syncBrands(){filter(b,o=>o.dataset.type===t.value);syncModels();}function syncModels(){filter(m,o=>o.dataset.type===t.value&&o.dataset.brand===b.value);}t.addEventListener('change',syncBrands);b.addEventListener('change',syncModels);syncBrands();})();</script>
@endsection
