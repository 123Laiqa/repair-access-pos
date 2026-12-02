@extends('ra.layout')
@section('title','Bulk pricing')
@section('topbar','Bulk pricing')
@section('content')
<style>.form-grid>.btn,.form-grid>button{grid-column:1/-1;justify-self:start;width:auto}.ra-check{display:flex!important;align-items:center;gap:10px;font-weight:600;margin:4px 0}.ra-check input{width:18px!important;height:18px!important;margin:0;flex:none}</style>
@php $labels=['retail'=>'Retail (counter) price','trade'=>'Trade price','web'=>'Website price','app'=>'App price','cost'=>'Cost price']; @endphp
<div class="pagehead"><div><div class="eyebrow">Products</div><h1>Bulk pricing</h1><p class="sub">Change many prices at once by a percentage. For example: trade price = retail price −20%, or app price = website price +5%. Narrow it down by device type, brand, model or category. Check the preview, then apply.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
<div class="card"><h2>1 · Choose products and the change</h2>
<form method="GET" action="{{ route('ra.pricing.bulk') }}" class="form-grid">
<div class="field"><label for="bp-type">Device type</label><select id="bp-type" name="device_type_id"><option value="">All</option>@foreach($filters['types'] as $t)<option value="{{ $t->id }}" @selected(($input['device_type_id']??'')==$t->id)>{{ $t->name }}</option>@endforeach</select></div>
<div class="field"><label for="bp-brand">Brand</label><select id="bp-brand" name="brand_id"><option value="">All</option>@foreach($filters['brands'] as $b)<option value="{{ $b->id }}" @selected(($input['brand_id']??'')==$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="bp-model">Model</label><select id="bp-model" name="model_id"><option value="">All</option>@foreach($filters['models'] as $m)<option value="{{ $m->id }}" @selected(($input['model_id']??'')==$m->id)>{{ $m->model }}</option>@endforeach</select></div>
<div class="field"><label for="bp-cat">Category</label><select id="bp-cat" name="category_id"><option value="">All</option>@foreach($filters['categories'] as $c)<option value="{{ $c->id }}" @selected(($input['category_id']??'')==$c->id)>{{ $c->name }} ({{ $c->channel }})</option>@endforeach</select></div>
<div class="field"><label for="bp-target">Price to change</label><select id="bp-target" name="target" required>@foreach(['retail','trade','web','app'] as $k)<option value="{{ $k }}" @selected(($input['target']??'trade')===$k)>{{ $labels[$k] }}</option>@endforeach</select></div>
<div class="field"><label for="bp-base">Start from</label><select id="bp-base" name="base" required>@foreach(['retail','trade','web','app','cost'] as $k)<option value="{{ $k }}" @selected(($input['base']??'retail')===$k)>{{ $labels[$k] }}</option>@endforeach</select></div>
<div class="field"><label for="bp-pct">Change (%)</label><input id="bp-pct" name="percent" type="number" step="0.01" min="-90" max="500" required value="{{ $input['percent'] ?? '-20' }}"><small>Use a minus for lower, e.g. −20. Use plus for higher, e.g. 5.</small></div>
<div class="field"><label for="bp-round">Rounding</label><select id="bp-round" name="rounding"><option value="none" @selected(($input['rounding']??'none')==='none')>None</option><option value="pound" @selected(($input['rounding']??'')==='pound')>Nearest £1</option><option value="99" @selected(($input['rounding']??'')==='99')>End in .99</option></select></div>
<div class="field"><label class="ra-check"><input type="checkbox" name="active_only" value="1" @checked($input['active_only']??false)> Active products only</label></div>
<button class="btn">Preview</button>
</form></div>
@if($preview!==null)
@php $total=$preview['_total']??count($preview); unset($preview['_total']); @endphp
<div class="card"><h2>2 · Preview ({{ $total }} product{{ $total===1?'':'s' }})</h2>
@if($total===0)<p>No products match, or none have a starting price.</p>@else
<div class="table-wrap"><table><thead><tr><th>Product</th><th>SKU</th><th>Now</th><th>New</th></tr></thead><tbody>
@foreach($preview as $row)<tr><td>{{ $row['name'] }}</td><td>{{ $row['sku'] }}</td><td>{{ $row['current']===null?'—':'£'.number_format($row['current']/100,2) }}</td><td><b>£{{ number_format($row['new']/100,2) }}</b></td></tr>@endforeach
</tbody></table></div>@if($total>25)<p class="tiny">Showing the first 25.</p>@endif
<form method="POST" action="{{ route('ra.pricing.bulk.apply') }}">@csrf
@foreach(['device_type_id','brand_id','model_id','category_id','target','base','percent','rounding','active_only'] as $k)@if(isset($input[$k]))<input type="hidden" name="{{ $k }}" value="{{ $input[$k] }}">@endif @endforeach
<button class="btn primary">Apply to {{ $total }} product{{ $total===1?'':'s' }}</button></form>@endif
</div>
@endif
@endsection
