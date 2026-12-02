<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RaW118StaffModuleAccessController;
Route::middleware(['auth'])->prefix('pos/customer-service-access')->name('ra.w118.access.')->group(function() {
    Route::get('/', [RaW118StaffModuleAccessController::class,'index'])->name('index');
    Route::post('/{userId}', [RaW118StaffModuleAccessController::class,'update'])->whereNumber('userId')->name('update');
});
