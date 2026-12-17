<?php

use App\Http\Controllers\RaHubController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/delivery-methods', [RaHubController::class, 'delivery'])->name('ra.hub.delivery');
    Route::get('/pos/delivery-methods/guide/{slug}', [RaHubController::class, 'deliveryGuide'])
        ->where('slug', '[a-z-]+')->name('ra.hub.delivery.guide');
});
