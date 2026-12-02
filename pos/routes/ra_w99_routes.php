<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->group(function(){
 Route::get('/pos/repairs/{id}/quote-decision', [\App\Http\Controllers\RaW99RepairQuoteDecisionController::class,'show'])->whereNumber('id')->name('ra.w99.quote_decision.show');
 Route::post('/pos/repairs/{id}/quote-decision', [\App\Http\Controllers\RaW99RepairQuoteDecisionController::class,'record'])->whereNumber('id')->name('ra.w99.quote_decision.record');
 Route::post('/pos/repairs/{id}/quote-decision/{entry}/review', [\App\Http\Controllers\RaW99RepairQuoteDecisionController::class,'review'])->whereNumber('id')->whereNumber('entry')->name('ra.w99.quote_decision.review');
});
