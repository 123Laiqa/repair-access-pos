<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RaW116ComplaintInboxController;
Route::middleware(['auth'])->prefix('pos/customer-complaint-notifications')->name('ra.w116.notifications.')->group(function () {
    Route::get('/',[RaW116ComplaintInboxController::class,'index'])->name('index');
    Route::post('/read',[RaW116ComplaintInboxController::class,'markRead'])->name('read');
});
