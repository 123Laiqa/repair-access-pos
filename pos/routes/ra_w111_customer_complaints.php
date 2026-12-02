<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RaW111CustomerComplaintsController;
Route::middleware(['auth'])->prefix('pos/customer-complaints')->name('ra.w111.complaints.')->group(function () {
    Route::get('/',[RaW111CustomerComplaintsController::class,'index'])->name('index');
    Route::post('/',[RaW111CustomerComplaintsController::class,'store'])->name('store');
    Route::get('/{id}',[RaW111CustomerComplaintsController::class,'show'])->whereNumber('id')->name('show');
    Route::post('/{id}/action',[RaW111CustomerComplaintsController::class,'act'])->whereNumber('id')->name('act');
});
