<?php
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/wholesale/accessories',
    [\App\Http\Controllers\RaWholesaleAccessoriesFiltersController::class, 'index'])
    ->name('ra.wholesale.accessories.filters');
