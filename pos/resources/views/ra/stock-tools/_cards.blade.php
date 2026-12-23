@php $raV = \App\Services\Stock\RaStockTools::value((int) auth()->user()->ra_shop_id, $branches->pluck('id')->all()); $gbp = fn ($p) => '£'.number_format($p / 100, 2);
$raLow = \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'buying-tools') ? route('ra.buying.low') : route('ra.stock.index'); @endphp
@include('ra.customer-tools._style')
<div class="ct-cards" aria-label="Stock at a glance"><div><span>Stock at cost</span><b>{{ $gbp($raV->cost) }}</b><small>{{ number_format($raV->units) }} items</small></div><div><span>Stock at retail price</span><b>{{ $gbp($raV->retail) }}</b><small>Including VAT</small></div>
<a href="{{ $raLow }}"><span>Running low</span><b>{{ number_format($raV->low) }}</b><small>At or below your minimum</small></a><div><span>Out of stock</span><b>{{ number_format($raV->none) }}</b><small>Products for sale with none left</small></div></div>
