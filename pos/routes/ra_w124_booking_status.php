<?php
\Illuminate\Support\Facades\Route::get('api/v1/bookings/{reference}/status', [\App\Http\Controllers\RaW124BookingStatusController::class, 'show'])->name('ra.api.v1.bookings.status');
