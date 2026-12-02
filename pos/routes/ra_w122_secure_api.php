<?php
// Stateless Bearer-token GET; this is not a public registration or booking-write endpoint.
\Illuminate\Support\Facades\Route::get('api/v1/branches', [\App\Http\Controllers\RaW122ShopApiController::class, 'branches'])->name('ra.api.v1.branches');
