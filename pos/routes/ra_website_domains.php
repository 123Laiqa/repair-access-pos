<?php

use App\Http\Controllers\RaWebsiteDomainController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/settings/website-domains', [RaWebsiteDomainController::class, 'index'])->name('ra.website.domains');
    Route::post('/pos/settings/website-domains', [RaWebsiteDomainController::class, 'store'])->middleware('throttle:20,1')->name('ra.website.domains.store');
    Route::post('/pos/settings/website-domains/{id}', [RaWebsiteDomainController::class, 'update'])->whereNumber('id')->name('ra.website.domains.update');
    Route::post('/pos/settings/website-domains/{id}/remove', [RaWebsiteDomainController::class, 'destroy'])->whereNumber('id')->name('ra.website.domains.destroy');
});
