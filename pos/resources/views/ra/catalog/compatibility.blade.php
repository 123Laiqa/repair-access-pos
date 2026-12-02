@extends('ra.layout')
@section('title','Accessory Compatibility')
@section('topbar','Accessories')
@section('content')
<style>.ra-ac-list{max-height:180px;overflow:auto;border:1px solid #dbe6f2;border-radius:9px;padding:12px;display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:8px}.ra-ac-list label{display:flex;align-items:center;gap:7px;font-size:13px}.ra-ac-item{max-width:1000px}.ra-ac-note{background:#f3f8ff;border:1px solid #dbe8f6;border-radius:10px;padding:12px;margin:15px 0}</style>
<div class="pagehead"><div><div class="eyebrow">ACCESSORY CATALOGUE</div><h1>Accessories & Compatibility</h1><p class="sub">Manage which device models each accessory fits. Model selection is completely optional.</p></div><a class="btn light" href="{{ route('ra.catalog2.home') }}">← Catalogue</a></div>
<div class="ra-ac-note">First create accessory categories or subcategories and accessory products in the existing catalogue. Then return here to choose compatible models. Leave all models unchecked for general accessories, such as headphones or car chargers.</div>
<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px"><a class="btn" href="{{ route('ra.category.manager') }}">Add Category / Subcategory</a><a class="btn light" href="{{ route('ra.accessory.manage') }}">Add Accessory Product</a></div>
@forelse($products as $product)
<div class="card ra-ac-item"><h2>{{ $product->name }}</h2><p class="tiny">SKU: {{ $product->sku }} · {{ $product->is_active ? 'Active' : 'Archived' }}</p><form method="POST" action="{{ route('ra.catalog2.compatibility.save',$product->id) }}">@csrf<div class="ra-ac-list">@foreach($models as $m)<label><input type="checkbox" name="device_ids[]" value="{{ $m->id }}" @checked(($links->get($product->id) ?? collect())->contains('device_id',$m->id))> {{ $m->brand }} {{ $m->model }}</label>@endforeach</div><button class="btn" style="margin-top:12px">Save compatible models</button></form><p class="tiny">No models selected = general accessory.</p></div>
@empty<div class="card"><p>No accessory products yet. Create your first accessory product to manage compatibility.</p></div>@endforelse
@endsection
