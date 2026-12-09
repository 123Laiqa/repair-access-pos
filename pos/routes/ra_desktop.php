<?php

use App\Http\Controllers\RaDesktopDownloadController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaDesktopDownloadController::class)->group(function () {
    Route::get('/pos/desktop-app', 'index')->name('ra.desktop.index');
    Route::get('/pos/desktop-app/download/{os}', 'download')->whereIn('os', ['windows', 'macos'])
        ->middleware('throttle:20,1,ra-desktop')->name('ra.desktop.download');
});
