{{-- One set of names for the price screens. --}}
@php $prTabs = array_filter([
    Route::has('ra.price-grid') && \App\Http\Controllers\RaPriceGridController::allowed(auth()->user()) ? ['Parts prices', route('ra.price-grid'), 'ra.price-grid'] : null,
    \App\Services\Prices\RaPriceGrades::on((int) auth()->user()->ra_shop_id) && \App\Http\Controllers\RaDevicePriceGridController::allowed(auth()->user()) ? ['Prices', route('ra.prices'), 'ra.prices'] : null,
    !\App\Services\Prices\RaPriceGrades::on((int) auth()->user()->ra_shop_id) && Route::has('ra.grid.repairs') && \App\Http\Controllers\RaDevicePriceGridController::allowed(auth()->user()) ? ['Repair prices', route('ra.grid.repairs'), 'ra.grid.repairs'] : null,
    ['Channel prices', route('ra.products'), 'ra.products']]); @endphp
@if(count($prTabs) > 1)<nav class="actions" aria-label="Prices" style="gap:8px;margin:0 0 14px;flex-wrap:wrap">@foreach($prTabs as [$t, $u, $r])<a class="btn {{ request()->routeIs($r) ? '' : 'light' }}" href="{{ $u }}" @if(request()->routeIs($r)) aria-current="page" @endif>{{ $t }}</a>@endforeach</nav>@endif
