<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->group(function(){
 Route::get('/pos/repairs/{id}/invoice-draft', [\App\Http\Controllers\RaW94RepairInvoiceDraftController::class,'show'])->whereNumber('id')->name('ra.w94.repair_invoice_draft.show');
 Route::post('/pos/repairs/{id}/invoice-draft', [\App\Http\Controllers\RaW94RepairInvoiceDraftController::class,'store'])->whereNumber('id')->name('ra.w94.repair_invoice_draft.store');
});
