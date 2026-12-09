@if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))
@php $rFlags = \App\Support\RaShopFeatures::states((int)auth()->user()->ra_shop_id); @endphp
@unless($sidebar ?? false)
<nav class="counter-actions" aria-label="Shop counter actions">
@endunless
    @if($rFlags['retail-repairs']['enabled'])<a class="{{ ($sidebar ?? false) ? 'nav-link counter-action' : '' }}" href="{{ route('ra.fast_repair') }}">Book Repair</a>@endif
    @if($rFlags['retail-checkout']['enabled'])<a class="{{ ($sidebar ?? false) ? 'nav-link counter-action' : '' }}" href="{{ route('ra.checkout') }}">Checkout</a>@endif
    @if($rFlags['retail-checkout']['enabled'] && $rFlags['retail-accessories']['enabled'])<a class="{{ ($sidebar ?? false) ? 'nav-link counter-action' : '' }}" href="{{ route('ra.checkout',['channel'=>'accessories']) }}">Buy Accessories</a>@endif
    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && $rFlags['retail-buyback']['enabled'])
    <a class="{{ ($sidebar ?? false) ? 'nav-link counter-action' : '' }}" href="{{ route('ra.catalog.index',['tab'=>'intakes']) }}">Sell to Us – Device Trade-in</a>
    @endif
@unless($sidebar ?? false)
</nav>
@endunless
@endif
