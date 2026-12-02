@if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))
@unless($sidebar ?? false)
<nav class="counter-actions" aria-label="Shop counter actions">
@endunless
    <a class="{{ ($sidebar ?? false) ? 'nav-link counter-action' : '' }}" href="{{ route('ra.fast_repair') }}">Book Repair</a>
    <a class="{{ ($sidebar ?? false) ? 'nav-link counter-action' : '' }}" href="{{ route('ra.checkout') }}">Checkout</a>
    <a class="{{ ($sidebar ?? false) ? 'nav-link counter-action' : '' }}" href="{{ route('ra.checkout',['channel'=>'accessories']) }}">Buy Accessories</a>
    @if(in_array(auth()->user()->ra_role,['owner','manager'],true))
    <a class="{{ ($sidebar ?? false) ? 'nav-link counter-action' : '' }}" href="{{ route('ra.catalog.index',['tab'=>'intakes']) }}">Sell to Us – Device Trade-in</a>
    @endif
@unless($sidebar ?? false)
</nav>
@endunless
@endif
