<?php
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/wholesale/parts',
    [\App\Http\Controllers\RaWholesalePartsFiltersController::class, 'index'])
    ->name('ra.wholesale.parts.filters');
