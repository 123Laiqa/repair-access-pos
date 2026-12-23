@include('ra.estimates._style')
@include('ra.customer-tools._style')
@php $raBoss = in_array(auth()->user()->ra_role, ['owner', 'manager'], true); $raTabs = $raBoss ? ['ra.inventory' => 'Inventory', 'ra.stock-tools.adjust' => 'Adjust stock', 'ra.stock-tools.changes' => 'Product changes', 'ra.stock-tools.places' => 'Places'] : [];
if (\App\Services\RaStocktake::available() && $raBoss) $raTabs['ra.stocktake.index'] = 'Stocktake';
if (\App\Services\RaRefurb::available()) $raTabs += ['ra.refurb.index' => 'Refurbishment', 'ra.stock-tools.batches' => 'Refurb batches']; @endphp
<nav class="es-tabs" aria-label="Stock" style="overflow-x:auto">@foreach($raTabs as $rt => $n)<a style="white-space:nowrap" href="{{ route($rt) }}" @if(request()->routeIs($rt)) aria-current="page" @endif>{{ $n }}</a>@endforeach</nav>
