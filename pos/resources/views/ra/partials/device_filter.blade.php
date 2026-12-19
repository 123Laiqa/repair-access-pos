{{-- Owner, 19 Dec call: Brand, Device type and Model filters (brand first, as on SPT). Include inside a GET form.
     Needs $deviceFilter = RaProductDeviceFilter::options($shop) and the current request. --}}
@php $df = $deviceFilter ?? ['brands' => [], 'types' => [], 'models' => []]; $dc = \App\Support\RaProductDeviceFilter::chosen(request()); @endphp
@if($df['brands'])
<span class="ra-devfilter" data-device-filter style="display:inline-flex;gap:8px;flex-wrap:wrap;align-items:center">
<select name="brand" aria-label="Brand" data-df="brand"><option value="">All brands</option>@foreach($df['brands'] as $b)<option value="{{ $b }}" @selected($dc['brand'] === $b)>{{ $b }}</option>@endforeach</select>
<select name="type" aria-label="Device type" data-df="type"><option value="">All device types</option>@foreach($df['types'] as $id => $n)<option value="{{ $id }}" @selected($dc['type'] === (int) $id)>{{ $n }}</option>@endforeach</select>
<select name="model" aria-label="Model" data-df="model"><option value="">All models</option></select>
@if(\App\Support\RaProductDeviceFilter::active(request()))<a href="{{ request()->fullUrlWithQuery(['brand' => null, 'type' => null, 'model' => null, 'page' => null]) }}" data-df-clear>Clear</a>@endif
</span>
<script>(function(){var w=document.currentScript.previousElementSibling,ms={{ \Illuminate\Support\Js::from($df['models']) }},cur={{ (int) $dc['model'] }};
var b=w.querySelector('[data-df=brand]'),t=w.querySelector('[data-df=type]'),m=w.querySelector('[data-df=model]');
function types(){var ok={};ms.forEach(function(x){if(!b.value||x.brand===b.value)ok[x.type]=1;});[].forEach.call(t.options,function(o){o.hidden=!!o.value&&!ok[o.value];});if(t.selectedOptions[0]&&t.selectedOptions[0].hidden)t.value='';}
function models(){m.length=1;ms.forEach(function(x){if((!b.value||x.brand===b.value)&&(!t.value||String(x.type)===t.value)){var o=new Option(x.name,x.id);if(x.id===cur)o.selected=true;m.add(o);}});}
types();models();
[b,t,m].forEach(function(s){s.addEventListener('change',function(){if(s!==m)m.value='';if(s===b){types();}var f=s.form;if(f.page)f.page.value='';f.submit();});});})();</script>
@endif
