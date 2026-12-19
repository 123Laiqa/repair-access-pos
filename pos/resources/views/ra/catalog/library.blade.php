@extends('ra.layout')
@section('title','Device Library')
@section('topbar','Device Types, Brands & Models')
@section('content')
<style>.ra-libel{display:block;font-weight:700;font-size:13px;margin:12px 0 5px}.ra-liinput{display:block;width:100%;padding:11px;border:1px solid #d5e1ee;border-radius:9px}.ra-liform{display:flex;flex-direction:column;gap:4px}.ra-liactions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.ra-liactions details{min-width:90px}.ra-liactions summary{cursor:pointer;color:#267de4;font-weight:700}.ra-lirow{margin-bottom:10px}.ra-litable{overflow-x:auto}.ra-litable table{width:100%}.ra-litable td{vertical-align:top}.ra-lidanger{color:#a22}.ra-lino{max-width:1050px}.ra-linote{padding:13px;border:1px solid #d7e4f3;background:#f4f8fc;border-radius:10px;margin-bottom:15px}</style>
<div class="pagehead"><div><div class="eyebrow">SHARED DEVICE LIBRARY</div><h1>Device Types → Brands → Models</h1><p class="sub">Create each model once. The same model is available for repairs, retail products, trade-ins and accessory compatibility.</p></div><a class="btn light" href="{{ route('ra.catalog2.home') }}">← Catalogue</a></div>
<style>
.catalog-tabs,.catalog-path{display:flex;flex-wrap:wrap;gap:10px;margin:16px 0}.catalog-tabs button[aria-selected=true]{background:#184d42;color:white}.catalog-path label{flex:1;min-width:150px;font-weight:650}.catalog-modal{width:min(420px,94vw);border:0;border-radius:14px;padding:24px;max-height:90vh;overflow:auto}.catalog-modal::backdrop{background:#17273588}.catalog-modal label{display:block;margin-top:12px}.catalog-modal [hidden],[data-panel][hidden]{display:none!important}.catalog-modal input,.catalog-modal select{margin-top:4px}.catalog-modal img{max-height:90px;max-width:110px}.catalog-actions{display:flex;gap:10px;margin-top:18px}.catalog-path select{width:100%}
</style>
@if(auth()->user()->ra_role === 'owner')
{{-- Owner, 19 Dec call: the Series step is optional and hidden unless the shop turns it on. Existing series are kept. --}}
<form method="POST" action="{{ route('ra.catalog2.series.setting') }}" class="card" data-series-setting style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;padding:12px 16px">@csrf
<input type="hidden" name="enabled" value="{{ $useSeries ? 0 : 1 }}">
<span><strong>Series step:</strong> {{ $useSeries ? 'On' : 'Off' }}. <span class="muted">Optional level between Brand and Model (e.g. Galaxy S Series). {{ $useSeries ? 'Turn it off to hide it; saved series are kept.' : 'Turn it on only if you want to group models by series.' }}</span></span>
<button class="btn light" type="submit">{{ $useSeries ? 'Turn Series off' : 'Turn Series on' }}</button></form>
@endif
<nav class="catalog-tabs" aria-label="Catalogue sections">
@foreach(['types'=>'Device types','brands'=>'Manage brands','models'=>'Manage models'] as $key=>$label)
<button class="btn light" type="button" data-section="{{ $key }}">{{ $label }}</button>
@endforeach
</nav>
<div class="catalog-path card">
<label>Device type<select class="ra-liinput" id="catalogType">@foreach($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
<label>Brand<select class="ra-liinput" id="catalogBrand"></select></label>
<label id="seriesFilterLabel" hidden>Series<select class="ra-liinput" id="seriesFilter"></select></label>
<label>Model<select class="ra-liinput" id="catalogModel"></select></label>
</div>
@foreach(['types'=>'device type','brands'=>'brand','models'=>'model'] as $key=>$noun)
<dialog class="catalog-modal" id="modal-{{ $key }}" aria-labelledby="title-{{ $key }}">
<div data-crumb></div><h2 id="title-{{ $key }}">Add {{ $noun }}</h2>
<form method="POST" enctype="multipart/form-data" action="{{ route('ra.catalog2.'.(['types'=>'type','brands'=>'brand','models'=>'model'][$key]).'.save') }}">
@csrf
<input type="hidden" name="catalog_form" value="{{ $key }}">
@if($key!=='types')<label>Device type<select class="ra-liinput" required name="device_type_id"></select></label>@endif
@if($key==='models')<label>Brand<select class="ra-liinput" required name="device_brand_id"></select></label>@endif
@if($key==='models' && $useSeries)<label hidden data-series-field>Series<select class="ra-liinput" name="series_id" data-current=""></select></label>@endif
<label>Name<input class="ra-liinput" required name="{{ $key==='models'?'model':'name' }}" maxlength="{{ $key==='models'?150:100 }}"></label>
<div><label>Image (optional)<input class="ra-liinput" type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview-image></label><img alt="Selected image" hidden data-image-preview></div>
<small>JPG, PNG or WebP, up to 3 MB</small>
@if(old('catalog_form')===$key && $errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
<div class="catalog-actions"><button class="btn">Save {{ $noun }}</button><button class="btn light" type="button" data-cancel>Cancel</button></div>
</form></dialog>
@endforeach
<section class="card ra-lino" data-panel="types"><h2>Device types</h2>@if(in_array(auth()->user()->ra_role,['manager','owner'],true))<p><a href="{{ route('ra.master.available', ['pick' => 'type']) }}">Choose from master catalogue</a></p><button class="btn" type="button" data-add="types">+ Add device type</button>@endif<div class="ra-litable"><table><thead><tr><th>Type</th><th>Manage</th></tr></thead><tbody>@forelse($types as $type)<tr><td>{{ $type->name }} @include('ra.catalog.media_control',['kind'=>'type','entity'=>$type,'media'=>$media])</td><td><div class="ra-liactions"><details><summary>Edit</summary><form method="POST" enctype="multipart/form-data" action="{{ route('ra.catalog2.type.save') }}">@csrf<input type="hidden" name="id" value="{{ $type->id }}"><input class="ra-liinput" name="name" value="{{ $type->name }}" required><div class="ra-image-pick"><label class="ra-libel">Image (optional — JPG, PNG, WebP up to 3MB)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview-image><img alt="Selected image preview" data-image-preview hidden style="max-width:95px;max-height:95px;object-fit:contain;margin-top:8px;border-radius:8px"></div><button class="btn">Update</button></form></details><form method="POST" action="{{ route('ra.catalog2.remove',['types',$type->id]) }}" onsubmit="return confirm('Delete unused type?')">@csrf @method('DELETE')<button class="btn light">Delete unused</button></form></div></td></tr>@empty<tr><td colspan="2">No device types yet.</td></tr>@endforelse</tbody></table></div></section>
<section class="card ra-lino" data-panel="brands"><h2>Brands</h2>@if(in_array(auth()->user()->ra_role,['manager','owner'],true))<p><a href="{{ route('ra.master.available', ['pick' => 'brand']) }}">Choose from master catalogue</a></p><button class="btn" type="button" data-add="brands">+ Add brand</button>@endif<div class="ra-litable"><table><thead><tr><th>Device type</th><th>Brand</th><th>Manage</th></tr></thead><tbody>@forelse($brands as $brand)<tr data-type="{{ $brand->device_type_id }}"><td>{{ $brand->type_name }}</td><td>{{ $brand->name }} @include('ra.catalog.media_control',['kind'=>'brand','entity'=>$brand,'media'=>$media])</td><td><div class="ra-liactions">@if($useSeries && in_array(auth()->user()->ra_role,['manager','owner'],true))
<details><summary>Create series</summary>
<form action="{{ route('ra.catalog2.series.save') }}" method="POST">@csrf
<input type="hidden" name="device_brand_id" value="{{ $brand->id }}">
<label>Series name for {{ $brand->name }}<input class="ra-liinput" name="name" maxlength="100" required placeholder="Galaxy S Series"></label>
<button class="btn">Save series</button></form></details>@endif<details><summary>Edit</summary><form method="POST" enctype="multipart/form-data" action="{{ route('ra.catalog2.brand.save') }}">@csrf<input type="hidden" name="id" value="{{ $brand->id }}"><select class="ra-liinput" name="device_type_id">@foreach($types as $type)<option value="{{ $type->id }}" @selected($type->id==$brand->device_type_id)>{{ $type->name }}</option>@endforeach</select><input class="ra-liinput" name="name" value="{{ $brand->name }}" required><div class="ra-image-pick"><label class="ra-libel">Image (optional — JPG, PNG, WebP up to 3MB)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview-image><img alt="Selected image preview" data-image-preview hidden style="max-width:95px;max-height:95px;object-fit:contain;margin-top:8px;border-radius:8px"></div><button class="btn">Update</button></form></details><form method="POST" action="{{ route('ra.catalog2.remove',['brands',$brand->id]) }}" onsubmit="return confirm('Delete unused brand?')">@csrf @method('DELETE')<button class="btn light">Delete unused</button></form></div></td></tr>@empty<tr><td colspan="3">No brands yet.</td></tr>@endforelse</tbody></table></div></section>
<section class="card ra-lino" data-panel="models"><h2>Models</h2>@if(in_array(auth()->user()->ra_role,['manager','owner'],true))<p><a href="{{ route('ra.master.available', ['pick' => 'model']) }}">Choose from master catalogue</a></p><button class="btn" type="button" data-add="models">+ Add model</button>@endif<div class="ra-litable"><table><thead><tr><th>Type</th><th>Brand</th><th>Model</th><th>Manage</th></tr></thead><tbody>@forelse($models as $m)<tr data-type="{{ $m->device_type_id }}" data-brand="{{ $m->device_brand_id }}" data-series="{{ $m->series_id }}"><td>{{ $m->type_name ?? $m->device_type }}</td><td>{{ $m->brand_name ?? $m->brand }}</td><td>{{ $m->model }} @include('ra.catalog.media_control',['kind'=>'model','entity'=>$m,'media'=>$media])</td><td><div class="ra-liactions"><details><summary>Edit</summary><form method="POST" enctype="multipart/form-data" action="{{ route('ra.catalog2.model.save') }}">@csrf<input type="hidden" name="id" value="{{ $m->id }}"><select class="ra-liinput" name="device_type_id" required>@foreach($types as $type)<option value="{{ $type->id }}" @selected($m->device_type_id==$type->id)>{{ $type->name }}</option>@endforeach</select><select class="ra-liinput" name="device_brand_id" required>@foreach($brands as $brand)<option value="{{ $brand->id }}" @selected($m->device_brand_id==$brand->id)>{{ $brand->type_name }} → {{ $brand->name }}</option>@endforeach</select>@if($useSeries)<label hidden data-series-field>Series<select class="ra-liinput" name="series_id" data-current="{{ $m->series_id }}"></select></label>@endif<input class="ra-liinput" name="model" value="{{ $m->model }}" required><div class="ra-image-pick"><label class="ra-libel">Image (optional — JPG, PNG, WebP up to 3MB)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview-image><img alt="Selected image preview" data-image-preview hidden style="max-width:95px;max-height:95px;object-fit:contain;margin-top:8px;border-radius:8px"></div><button class="btn">Update</button></form></details><form method="POST" action="{{ route('ra.catalog2.remove',['models',$m->id]) }}" onsubmit="return confirm('Delete unused model?')">@csrf @method('DELETE')<button class="btn light">Delete unused</button></form></div></td></tr>@empty<tr><td colspan="4">No models yet.</td></tr>@endforelse</tbody></table></div></section>
<script>
(() => {
 const byId=id=>document.getElementById(id);
 const type=byId('catalogType'),brand=byId('catalogBrand'),model=byId('catalogModel');
 const brands={{ Illuminate\Support\Js::from($brands->map(fn($b)=>['id'=>$b->id,'name'=>$b->name,'type'=>$b->device_type_id])->values()) }}, models={{ Illuminate\Support\Js::from($models->map(fn($m)=>['id'=>$m->id,'name'=>$m->model,'type'=>$m->device_type_id,'brand'=>$m->device_brand_id,'series'=>$m->series_id])->values()) }};
 const seriesRows = {{ Illuminate\Support\Js::from($series) }};
 const seriesFilter = byId('seriesFilter');
 function seriesOptions(select, brandId, selected, placeholder) {
   const rows = seriesRows.filter(row => String(row.device_brand_id) === String(brandId));
   select.closest('label').hidden = !rows.length;
   select.replaceChildren(new Option(placeholder, ''), ...rows.map(row => new Option(row.name, row.id)));
   if ([...select.options].some(option => option.value === String(selected))) select.value = String(selected);
 }
 function formSeries(form, selected) {
   if (form.elements.series_id) seriesOptions(form.elements.series_id, form.elements.device_brand_id.value, selected, 'No series');
 }
 for (const select of document.querySelectorAll('[data-panel="models"] [name="series_id"]')) {
   formSeries(select.form, select.dataset.current);
   select.form.elements.device_brand_id.addEventListener('change', () => formSeries(select.form, ''));
 }
 const params=new URLSearchParams(location.search);
 const oldForm={{ Illuminate\Support\Js::from(old('catalog_form')) }};
 const oldType={{ Illuminate\Support\Js::from(old('device_type_id')) }};
 const oldBrand={{ Illuminate\Support\Js::from(old('device_brand_id')) }};
 const oldName={{ Illuminate\Support\Js::from(old('model',old('name'))) }};
 let section=params.get('section')||'types';
 function fill(el,rows,preferred,empty){
   el.replaceChildren(...rows.map(x=>new Option(x.name,String(x.id))));
   if(rows.some(x=>String(x.id)===String(preferred)))el.value=String(preferred);
   if(!rows.length)el.add(new Option(empty,''));
 }
 function labelled(el){return el?.value?el.selectedOptions[0].text:''}
 function show(){
   document.querySelectorAll('[data-section]').forEach(el=>el.setAttribute('aria-selected',String(el.dataset.section===section)));
   document.querySelectorAll('[data-panel]').forEach(el=>{
     el.hidden=el.dataset.panel!==section;
     for(const row of el.querySelectorAll('tr[data-type]'))row.hidden=!!row.dataset.type&&(row.dataset.type!==type.value||('brand' in row.dataset&&(row.dataset.brand!==brand.value || (seriesFilter.value && row.dataset.series!==seriesFilter.value))));
   });
 }
 function sync(b,m){
   fill(brand,brands.filter(x=>String(x.type)===type.value),b,'No brands yet');
   syncModels(m);
 }
 function syncModels(m, preferred=''){seriesOptions(seriesFilter,brand.value,preferred,'All models');fill(model,models.filter(x=>String(x.brand)===brand.value && (!seriesFilter.value || String(x.series)===seriesFilter.value)),m,'No models yet');show()}
 if([...type.options].some(o=>o.value===params.get('type')))type.value=params.get('type');
 if(!['types','brands','models'].includes(section))section='types';
 sync(params.get('brand'),params.get('model'));
 seriesFilter.onchange=()=>syncModels(null,seriesFilter.value);
 type.onchange=()=>sync(); brand.onchange=()=>syncModels();
 for(const el of document.querySelectorAll('[data-section]'))el.onclick=()=>{section=el.dataset.section;show()};
 function openForm(key,restore=false){
   const dialog=byId('modal-'+key),form=dialog.querySelector('form');
   const t=form.elements.device_type_id,b=form.elements.device_brand_id;
   form.reset();dialog.querySelector('img').hidden=true;
   if(t)fill(t,[...type.options].map(o=>({id:o.value,name:o.text})),restore?oldType:type.value,'Add a device type first');
   function crumb(){formSeries(form,restore ? {{ Illuminate\Support\Js::from(old('series_id')) }} : seriesFilter.value);dialog.querySelector('[data-crumb]').textContent=['Device library',labelled(t),labelled(b)].filter(Boolean).join(' › ')}
   function refresh(preferred){if(b)fill(b,brands.filter(x=>String(x.type)===t.value),preferred,'Add a brand first');crumb()}
   refresh(restore?oldBrand:brand.value);
   if(t)t.onchange=()=>refresh();if(b)b.onchange=crumb;
   dialog.querySelector('[data-cancel]').onclick=()=>dialog.close();
   const name=form.querySelector('[maxlength]');if(restore)name.value=oldName||'';
   dialog.showModal();name.focus();
 }
 document.querySelectorAll('[data-add]').forEach(el=>el.onclick=()=>openForm(el.dataset.add));
 if(['types','brands','models'].includes(oldForm)){section=oldForm;show();openForm(section,true)}
 else if(params.get('add')===section && document.querySelector('[data-add="'+section+'"]'))openForm(section);
})();
</script>
<script>document.querySelectorAll('[data-preview-image]').forEach(input=>input.addEventListener('change',()=>{const img=input.closest('div').querySelector('[data-image-preview]');const file=input.files?.[0];if(!img)return;if(!file){img.hidden=true;return;}img.src=URL.createObjectURL(file);img.hidden=false;img.onload=()=>URL.revokeObjectURL(img.src); }));</script>
@endsection
