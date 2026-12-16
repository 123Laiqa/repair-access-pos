<?php

use App\Http\Controllers\RaWebsiteSectionsController;
use Illuminate\Support\Facades\Route;

// Trade website batch 1: storefront section switches. The controller 404s while
// RA_TRADE_WEBSITE_ENABLED is off, so the routes exist but do nothing until the flag is on.
Route::middleware('auth')->controller(RaWebsiteSectionsController::class)->group(function () {
    Route::get('/pos/website/sections', 'index')->name('ra.website.sections');
    Route::post('/pos/website/sections/{section}', 'update')->name('ra.website.sections.update');
});
