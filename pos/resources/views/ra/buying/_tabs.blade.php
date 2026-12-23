@include('ra.estimates._style')
<nav class="es-tabs" aria-label="Buying" style="overflow-x:auto">@foreach(['ra.po.index' => 'Orders', 'ra.buying.low' => 'Low stock', 'ra.buying.suppliers' => 'Suppliers', 'ra.buying.returns' => 'Supplier returns'] as $rt => $n)<a style="white-space:nowrap" href="{{ route($rt) }}" @if(request()->routeIs($rt)) aria-current="page" @endif>{{ $n }}</a>@endforeach</nav>
