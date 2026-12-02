<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RaW110RepairInvoiceAllocationController;
Route::middleware(['web','auth'])->group(function(){
 Route::get('/pos/repairs/{id}/invoice-allocations',[RaW110RepairInvoiceAllocationController::class,'show'])->name('ra.w110.allocations.show');
 Route::post('/pos/repairs/{id}/invoice-allocations',[RaW110RepairInvoiceAllocationController::class,'allocate'])->name('ra.w110.allocations.allocate');
 Route::post('/pos/repairs/{id}/invoice-allocations/{entry}/review',[RaW110RepairInvoiceAllocationController::class,'review'])->name('ra.w110.allocations.review');
});
