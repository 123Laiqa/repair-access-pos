@php
    $map = [
        'repair' => ['Manage Repair Prices', 'ra.catalog2.repairs', []],
        'sale' => ['Manage Sale Prices', 'ra.retail.index', []],
        'products' => ['Manage Sale Prices', 'ra.products', []],
        'buyback' => ['Manage Buyback Prices', 'ra.sell.index', []],
        'trade' => ['Manage Trade Repair Prices', 'ra.trade.mine', []],
        'accessories' => ['Manage Accessory Prices', 'ra.accessory.manage', []],
    ];
    // Owner, 18 Dec 2026: the spreadsheet-style repair price grid (RA_REPAIR_PRICE_GRID_ENABLED).
    if (config('ra_pos_tools.repair_price_grid')) $map['repair'][1] = 'ra.repair-grid';
    [$label, $route, $params] = $map[$context] ?? [null, null, []];
@endphp
{{-- POS-04: one context-specific price shortcut. Opens in a new tab so the current branch, basket or booking is kept. --}}
@if($label && \Illuminate\Support\Facades\Route::has($route) && in_array(auth()->user()->ra_role, ['owner','manager'], true))
<a class="btn soft small ra-manage-prices" href="{{ route($route, $params) }}" target="_blank" rel="noopener" title="Opens in a new tab — your current {{ $context === 'repair' ? 'booking' : 'sale' }} stays here">{{ $label }} ↗</a>
@endif
