{{-- Till extras: buttons above the products. Each opens a short form and puts one line in the basket. --}}
<div class="tx-bar" role="group" aria-label="More to sell">
<button type="button" data-tx="quick">Quick item</button><button type="button" data-tx="bill">Pay a bill</button><button type="button" data-tx="unlock">Unlock a phone</button><button type="button" data-tx="order">Special order</button>
@if(\App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-repairs'))<button type="button" data-tx="repair">Repair ticket</button>@endif
@if(\App\Services\RaEstimates::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.estimates.new') }}">Estimate</a>@endif
<a href="{{ route('ra.till.jobs') }}">Till jobs</a></div>
