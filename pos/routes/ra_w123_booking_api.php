<?php
\Illuminate\Support\Facades\Route::post('api/v1/bookings', [\App\Http\Controllers\RaW123BookingApiController::class, 'store'])->name('ra.api.v1.bookings.store');
