<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RaW109IssuedRepairInvoiceController;
Route::middleware(['web','auth'])->group(function(){
 Route::get('/pos/repairs/{id}/issued-invoice',[RaW109IssuedRepairInvoiceController::class,'show'])->whereNumber('id')->name('ra.w109.invoice.show');
 Route::post('/pos/repairs/{id}/issued-invoice',[RaW109IssuedRepairInvoiceController::class,'issue'])->whereNumber('id')->name('ra.w109.invoice.issue');
});
