<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RaW108CollectionIdentityController;
Route::middleware(['web','auth'])->group(function(){
 Route::get('/pos/repairs/{id}/collection-identity',[RaW108CollectionIdentityController::class,'show'])->whereNumber('id')->name('ra.w108.identity.show');
 Route::post('/pos/repairs/{id}/collection-identity',[RaW108CollectionIdentityController::class,'record'])->whereNumber('id')->name('ra.w108.identity.record');
 Route::post('/pos/repairs/{id}/collection-identity/{entry}/review',[RaW108CollectionIdentityController::class,'review'])->whereNumber(['id','entry'])->name('ra.w108.identity.review');
});
