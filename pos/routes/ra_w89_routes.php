<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->group(function(){
 Route::get('/pos/repairs/{id}/sale-link-review',[\App\Http\Controllers\RaW89RepairSaleLinkController::class,'show'])->whereNumber('id')->name('ra.w89.repair_sale_link.show');
 Route::post('/pos/repairs/{id}/sale-link-review',[\App\Http\Controllers\RaW89RepairSaleLinkController::class,'store'])->whereNumber('id')->name('ra.w89.repair_sale_link.store');
});
