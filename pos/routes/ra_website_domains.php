<?php

use App\Http\Controllers\RaWebsiteDomainController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/settings/website-domains', [RaWebsiteDomainController::class, 'index'])->name('ra.website.domains');
    Route::post('/pos/settings/website-domains', [RaWebsiteDomainController::class, 'store'])->middleware('throttle:20,1')->name('ra.website.domains.store');
    Route::post('/pos/settings/website-domains/{id}', [RaWebsiteDomainController::class, 'update'])->whereNumber('id')->name('ra.website.domains.update');
    Route::post('/pos/settings/website-domains/{id}/remove', [RaWebsiteDomainController::class, 'destroy'])->whereNumber('id')->name('ra.website.domains.destroy');
});

Route::middleware(['web','auth'])->prefix('/pos/settings/website/branch-repairs')->group(function () {
    Route::get('/', [\App\Http\Controllers\BranchRepairRulesController::class,'index'])->name('ra.website.branch_repairs');
    Route::post('/', [\App\Http\Controllers\BranchRepairRulesController::class,'store'])->middleware('throttle:30,1')->name('ra.website.branch_repairs.save');
});

Route::middleware(['web','auth'])->prefix('/pos/settings/website/fulfilment')->group(function () {
    Route::get('/', [\App\Http\Controllers\WebsiteFulfilmentController::class,'index'])->name('ra.website.fulfilment');
    Route::post('/', [\App\Http\Controllers\WebsiteFulfilmentController::class,'save'])->middleware('throttle:30,1')->name('ra.website.fulfilment.save');
});
