<?php

use App\Http\Controllers\RaHostingPublishController as P;
use Illuminate\Support\Facades\Route;

// Shop owner: website addresses and "Go live to main domain" (controller rechecks the role; publishing is off unless RA_HOSTING_PUBLISH_ENABLED).
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/website/main-domain', [P::class, 'show'])->name('ra.website.main_domain');
    Route::post('/pos/website/main-domain', [P::class, 'publish'])->middleware('throttle:3,10')->name('ra.website.main_domain.publish');
});
