<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RaRepairStorageController;
Route::middleware(['web','auth'])->group(function () {
    Route::get('/pos/repair-storage', [RaRepairStorageController::class,'index'])->name('ra.w106.storage.index');
    Route::post('/pos/repair-storage/locations', [RaRepairStorageController::class,'createLocation'])->name('ra.w106.storage.locations.create');
    Route::post('/pos/repair-storage/locations/{location}/status', [RaRepairStorageController::class,'setLocationStatus'])->whereNumber('location')->name('ra.w106.storage.locations.status');
    Route::get('/pos/repairs/{id}/storage', [RaRepairStorageController::class,'repair'])->whereNumber('id')->name('ra.w106.storage.repair');
    Route::post('/pos/repairs/{id}/storage', [RaRepairStorageController::class,'place'])->whereNumber('id')->name('ra.w106.storage.place');
});
