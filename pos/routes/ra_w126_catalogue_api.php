<?php
\Illuminate\Support\Facades\Route::get('api/v1/catalog/{resource}', [\App\Http\Controllers\RaW126CatalogueApiController::class, 'index'])
    ->where('resource', 'categories|device-types|brands|series|models|repair-types|services')
    ->name('ra.api.v1.catalog.index');
