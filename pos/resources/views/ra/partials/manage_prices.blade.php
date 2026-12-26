@php
    $map = [
        'repair' => ['Manage Repair Prices', 'ra.catalog2.repairs', []],
        'sale' => ['Manage Sale Prices', 'ra.retail.index', []],
        'products' => ['Manage Sale Prices', 'ra.products', []],
        'buyback' => ['Manage Buyback Prices', 'ra.sell.index', []],
        'trade' => ['Manage Trade Repair Prices', 'ra.trade.mine', []],
        'accessories' => ['Manage Accessory Prices', 'ra.accessory.manage', []],
    ];
    // Owner, 18 Dec 2026: repair and device prices open in the price grid view.
    if (\App\Http\Controllers\RaDevicePriceGridController::allowed(auth()->user())) {
        $map['repair'] = ['Manage Repair Prices', 'ra.grid.repairs', []];
        if (\App\Services\AccessoryPrices\RaAccessoryPriceSheet::on((int) auth()->user()->ra_shop_id)) $map['accessories'] = ['Manage Accessory Prices', 'ra.grid.accessories', []];
        // The words follow the customer on the buy and sell sheet: they sell to the shop, or buy from it.
        $sheet = \App\Services\DevicePrices\RaDevicePriceSheet::on((int) auth()->user()->ra_shop_id);
        $map['buyback'] = [$sheet ? 'Manage Sell prices' : 'Manage Buyback Prices', 'ra.grid.devices', ['tab' => 'buy']];
        $map['sale'] = [$sheet ? 'Manage Buy prices' : 'Manage Sale Prices', 'ra.grid.devices', ['tab' => 'sell']];
        if (\App\Services\Prices\RaPriceGrades::on((int) auth()->user()->ra_shop_id)) {
            $map['repair'] = ['Manage Repair Prices', 'ra.prices', []];
            $map['sale'] = ['Manage Buy prices', 'ra.prices', ['tab' => 'buy']];
            $map['buyback'] = ['Manage Sell prices', 'ra.prices', ['tab' => 'sell']];
        }
    }
    // The older repair grid (RA_REPAIR_PRICE_GRID_ENABLED) only when the price grids are off (owner, 19 Dec call: use the grid).
    elseif (config('ra_pos_tools.repair_price_grid')) $map['repair'] = ['Manage Repair Prices', 'ra.repair-grid', []];
    [$label, $route, $params] = $map[$context] ?? [null, null, []];
@endphp
{{-- POS-04: one context-specific price shortcut. Opens in a new tab so the current branch, basket or booking is kept. --}}
@if($label && \Illuminate\Support\Facades\Route::has($route) && in_array(auth()->user()->ra_role, ['owner','manager'], true))
<a class="btn soft small ra-manage-prices" href="{{ route($route, $params) }}" target="_blank" rel="noopener" title="Opens in a new tab — your current {{ $context === 'repair' ? 'booking' : 'sale' }} stays here">{{ $label }} ↗</a>
@endif
