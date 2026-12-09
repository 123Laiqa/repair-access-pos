<?php

use App\Http\Controllers\RaStorefrontPageCopyController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaStorefrontPageCopyController::class)->group(function () {
    Route::get('/pos/website/page-copy', 'edit')->name('ra.website.page-copy');
    Route::put('/pos/website/page-copy', 'update')->name('ra.website.page-copy.update');
});
